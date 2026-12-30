<?php

use App\Enums\CommentPlatform;
use App\Enums\CommentThreadStatus;
use App\Enums\InstagramRunStatus;
use App\Models\CommentMedia;
use App\Models\CommentThread;
use App\Models\InstagramAutomation;
use App\Models\InstagramAutomationRun;
use App\Models\SavedReply;
use App\Services\CommentInboxService;
use App\Support\PraiseDetector;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->freezeSecond();

    config([
        'services.instagram.account_id' => '17841445433652556',
        'services.instagram.access_token' => 'token-de-teste',
        'services.youtube.client_id' => 'client-id',
        'services.youtube.client_secret' => 'client-secret',
        'services.youtube.refresh_token' => 'refresh-token',
    ]);
});

function inboxInstagramComment(string $id, string $username, string $text, $at, array $replies = []): array
{
    return [
        'id' => $id,
        'text' => $text,
        'timestamp' => $at->copy()->utc()->format('Y-m-d\TH:i:sO'),
        'from' => ['id' => 'igsid-'.$username, 'username' => $username],
        'replies' => ['data' => $replies],
    ];
}

function fakeInstagramInbox(array $comments, int $count): void
{
    Http::fake([
        'graph.facebook.com/*/17841445433652556/media*' => Http::response(['data' => [[
            'id' => '17900000001',
            'caption' => 'Sapata sem concreto magro',
            'media_url' => 'https://cdn.example/thumb.jpg',
            'permalink' => 'https://www.instagram.com/reel/abc/',
            'comments_count' => $count,
        ]]]),
        'graph.facebook.com/*/17900000001/comments*' => Http::response(['data' => $comments]),
        'graph.facebook.com/*/17841445433652556*' => Http::response(['username' => 'ronaldoaireseng']),
        'graph.facebook.com/*/replies' => Http::response(['id' => '18000000099']),
    ]);
}

function inboxYoutubeComment(string $id, string $channelId, string $text, $at): array
{
    return ['id' => $id, 'snippet' => [
        'authorDisplayName' => '@'.$channelId,
        'authorChannelId' => ['value' => $channelId],
        'textDisplay' => $text,
        'publishedAt' => $at->copy()->utc()->toIso8601ZuluString(),
    ]];
}

function fakeYoutubeInbox(array $threads, array $allReplies = []): void
{
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token', 'expires_in' => 3599]),
        '*/youtube/v3/channels*' => Http::response(['items' => [['id' => 'UCdono', 'snippet' => ['title' => 'Ronaldo Aires']]]]),
        '*/youtube/v3/videos*' => Http::response(['items' => [['id' => 'video000001', 'snippet' => ['title' => 'Vídeo antigo']]]]),
        '*/youtube/v3/commentThreads*' => Http::response(['items' => $threads]),
        '*/youtube/v3/comments?part=snippet&parentId*' => Http::response(['items' => $allReplies]),
        '*/youtube/v3/comments*' => Http::response(['id' => 'resposta-nova']),
    ]);
}

function inboxYoutubeThread(array $comment, array $replies = [], ?int $total = null): array
{
    return [
        'id' => $comment['id'],
        'snippet' => ['videoId' => 'video000001', 'topLevelComment' => $comment, 'totalReplyCount' => $total ?? count($replies)],
        'replies' => ['comments' => $replies],
    ];
}

it('sorts Instagram conversations by whose turn it is', function () {
    fakeInstagramInbox([
        inboxInstagramComment('1', 'maria.obra', 'Precisa de lona?', now()->subHours(3)),
        inboxInstagramComment('2', 'joao', 'Qual o traço?', now()->subHours(3), [
            inboxInstagramComment('21', 'ronaldoaireseng', '1:4:8', now()->subHours(2)),
        ]),
        inboxInstagramComment('3', 'ana', 'E no inverno?', now()->subHours(3), [
            inboxInstagramComment('32', 'ana', 'E se chover?', now()->subHour()),
            inboxInstagramComment('31', 'ronaldoaireseng', 'Mesma coisa', now()->subHours(2)),
        ]),
        inboxInstagramComment('4', 'pedro', 'Pergunta de meses atrás?', now()->subDays(60)),
    ], count: 7);

    $summary = app(CommentInboxService::class)->sync(CommentPlatform::Instagram);

    expect($summary)->toBe(['updated' => 4, 'waiting' => 0, 'errors' => []])
        ->and(CommentThread::orderBy('external_id')->get()->map(fn ($thread) => $thread->status)->all())->toBe([
            CommentThreadStatus::Pending,
            CommentThreadStatus::Answered,
            CommentThreadStatus::Pending,
            CommentThreadStatus::Closed,
        ])
        ->and(CommentThread::firstWhere('external_id', '3')->last_message_text)->toBe('E se chover?')
        ->and(CommentThread::firstWhere('external_id', '1')->last_message_at->equalTo(now()->subHours(3)))->toBeTrue();
});

it('opens an Instagram post again only when its comment total changes', function () {
    fakeInstagramInbox([inboxInstagramComment('1', 'maria.obra', 'Oi?', now()->subHour())], count: 1);
    $inbox = app(CommentInboxService::class);

    $inbox->sync(CommentPlatform::Instagram);
    $inbox->sync(CommentPlatform::Instagram);

    expect(Http::recorded(fn (Request $request) => str_contains($request->url(), '/comments'))->count())->toBe(1);
});

it('renews the expired thumbnails of the automations, even when one post is gone', function () {
    Http::fake([
        'graph.facebook.com/*/17800000002*' => Http::response(['id' => '17800000002', 'thumbnail_url' => 'https://cdn.example/old-post.jpg']),
        'graph.facebook.com/*/17800000003*' => Http::response(['error' => ['code' => 100, 'message' => 'Post apagado']], 400),
    ]);
    fakeInstagramInbox([], count: 0);
    $expired = ['media_thumbnail_url' => 'https://cdn.example/expired.jpg'];
    $gone = InstagramAutomation::factory()->create(['media_id' => '17800000003', ...$expired]);
    $old = InstagramAutomation::factory()->create(['media_id' => '17800000002', ...$expired]);
    $recent = InstagramAutomation::factory()->create(['media_id' => '17900000001', ...$expired]);

    $summary = app(CommentInboxService::class)->sync(CommentPlatform::Instagram);

    expect($summary['errors'])->toBe([])
        ->and($recent->fresh()->media_thumbnail_url)->toBe('https://cdn.example/thumb.jpg')
        ->and($old->fresh()->media_thumbnail_url)->toBe('https://cdn.example/old-post.jpg')
        ->and($gone->fresh()->media_thumbnail_url)->toBe('https://cdn.example/expired.jpg');
});

it('drops conversations deleted on Instagram', function () {
    $media = CommentMedia::factory()->create(['external_id' => '17900000001', 'comments_count' => 2]);
    CommentThread::factory()->for($media, 'media')->withMessages([['spam', 'Ganhe dinheiro']])->create(['created_at' => now()->subDay()]);
    fakeInstagramInbox([inboxInstagramComment('1', 'maria.obra', 'Oi?', now()->subHour())], count: 1);

    app(CommentInboxService::class)->sync(CommentPlatform::Instagram);

    expect(CommentThread::sole()->external_id)->toBe('1');
});

it('reads every reply of a long YouTube conversation', function () {
    $question = inboxYoutubeComment('t1', 'UCmaria', 'Precisa de lona?', now()->subHours(9));
    $first = inboxYoutubeComment('t1.1', 'UCdono', 'Precisa', now()->subHours(8));
    $newest = inboxYoutubeComment('t1.2', 'UCmaria', 'De quantas micras?', now()->subHour());
    fakeYoutubeInbox([inboxYoutubeThread($question, [$first], total: 2)], [$newest, $first]);

    $summary = app(CommentInboxService::class)->sync(CommentPlatform::Youtube);

    expect($summary['errors'])->toBe([])
        ->and(CommentThread::sole())
        ->status->toBe(CommentThreadStatus::Pending)
        ->last_message_text->toBe('De quantas micras?')
        ->and(CommentThread::sole()->messages->pluck('is_own')->all())->toBe([false, true, false])
        ->and(CommentThread::sole()->media->title)->toBe('Vídeo antigo');
});

it('brings an answered or closed conversation back when the person writes again', function (CommentThreadStatus $status) {
    $thread = CommentThread::factory()->youtube()
        ->withMessages($status === CommentThreadStatus::Answered ? [['@maria', 'Oi?'], [null, 'Oi!']] : [['@maria', 'Oi?']])
        ->create(['external_id' => 't1']);

    if ($status === CommentThreadStatus::Closed) {
        $thread->close();
    }

    $thread->refreshStatus();
    expect($thread->status)->toBe($status);

    fakeYoutubeInbox([inboxYoutubeThread(
        inboxYoutubeComment('t1', 'UCmaria', 'Oi?', now()->subDay()),
        [inboxYoutubeComment('t1.9', 'UCmaria', 'E a viga?', now())],
    )]);
    app(CommentInboxService::class)->sync(CommentPlatform::Youtube);

    expect($thread->fresh()->status)->toBe(CommentThreadStatus::Pending);
})->with([CommentThreadStatus::Answered, CommentThreadStatus::Closed]);

it('reports a platform failure instead of breaking', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 190, 'message' => 'Token expirado']], 400)]);

    expect(app(CommentInboxService::class)->sync(CommentPlatform::Instagram)['errors'])->toBe(['190 Token expirado']);
});

it('adds comments and replies received by the Instagram webhook', function () {
    $media = CommentMedia::factory()->create(['external_id' => '17900000001']);
    fakeInstagramInbox([], count: 0);
    $inbox = app(CommentInboxService::class);
    $value = fn (array $data) => ['media' => ['id' => $media->external_id], ...$data];

    $inbox->recordInstagramComment($value(['id' => '1', 'text' => 'Oi?', 'from' => ['id' => 'x', 'username' => 'maria']]));
    expect(CommentThread::sole()->status)->toBe(CommentThreadStatus::Pending);

    $this->travel(1)->minutes();
    $reply = $value(['id' => '2', 'parent_id' => '1', 'text' => 'Oi!', 'from' => ['id' => '17841445433652556', 'username' => 'ronaldoaireseng']]);
    $inbox->recordInstagramComment($reply);
    $inbox->recordInstagramComment($reply);

    expect(CommentThread::sole()->status)->toBe(CommentThreadStatus::Answered)
        ->and(CommentThread::sole()->messages)->toHaveCount(2);
});

it('counts a Direct sent by an automation as an answer', function () {
    $thread = CommentThread::factory()->withMessages([['maria', 'link']])->create();
    InstagramAutomationRun::factory()->create(['comment_id' => $thread->external_id, 'status' => InstagramRunStatus::Sent]);

    $thread->refreshStatus();

    expect($thread->status)->toBe(CommentThreadStatus::Answered);
});

it('stops thanking at the first refusal and keeps what was sent', function () {
    $threads = CommentThread::factory()->count(3)->withMessages([['maria', 'Top!']])->create();
    Http::fakeSequence()
        ->push(['id' => 'r1'])
        ->push(['error' => ['code' => 32, 'message' => 'Limite atingido']], 400);

    $result = app(CommentInboxService::class)->thank($threads, SavedReply::factory()->thanks()->count(1)->create());

    expect($result)->toBe(['sent' => 1, 'error' => '32 Limite atingido'])
        ->and(CommentThread::where('status', CommentThreadStatus::Answered)->count())->toBe(1);

    Http::assertSent(fn (Request $request) => $request['message'] === 'Valeu, @maria!');
});

it('tells praise from comments that need a real answer', function (string $text, bool $isPraise) {
    expect(PraiseDetector::matches($text))->toBe($isPraise);
})->with([
    ['Top demais 👏👏', true],
    ['Parabéns pelo conteúdo!', true],
    ['👏🔥', true],
    ['Valeu @joao', true],
    ['@joao', false],
    ['Muito bom, mas qual o traço', false],
    ['Show! Precisa de lona?', false],
    ['Não gostei', false],
    ['🤡', false],
    ['Boa tarde, me manda o link', false],
    ['Aqui a sapata foi feita direto na terra', false],
]);
