<?php

use App\Enums\YoutubeRunStatus;
use App\Models\YoutubeAutomation;
use App\Models\YoutubeAutomationRun;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

const YT_OWN_CHANNEL = 'UCdonoDoCanal000000000';

beforeEach(function () {
    config([
        'services.youtube.client_id' => 'client-id',
        'services.youtube.client_secret' => 'client-secret',
        'services.youtube.refresh_token' => 'refresh-token',
        'services.youtube.max_replies_per_check' => 20,
    ]);

    Carbon::setTestNow('2026-11-29 12:00:00');
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function youtubeThread(array $overrides = []): array
{
    $comment = array_replace([
        'id' => 'UgComentario1',
        'text' => 'Me manda o LINK!',
        'author' => '@maria.obra',
        'channel' => 'UCmaria0000000000000000',
        'at' => '2026-11-29T11:50:00-03:00',
    ], $overrides);

    return [
        'id' => $comment['id'],
        'snippet' => ['topLevelComment' => [
            'id' => $comment['id'],
            'snippet' => [
                'textOriginal' => $comment['text'],
                'authorDisplayName' => $comment['author'],
                'authorChannelId' => ['value' => $comment['channel']],
                'publishedAt' => $comment['at'],
            ],
        ]],
    ];
}

/**
 * @param  array<int, array<string, mixed>>  $threads
 */
function fakeYoutubeApi(array $threads, int $replyStatus = 200): void
{
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token', 'expires_in' => 3599]),
        'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [[
            'id' => YT_OWN_CHANNEL,
            'snippet' => ['title' => 'Ronaldo Aires'],
            'contentDetails' => ['relatedPlaylists' => ['uploads' => 'UUdono']],
        ]]]),
        'www.googleapis.com/youtube/v3/commentThreads*' => Http::response(['items' => $threads]),
        'www.googleapis.com/youtube/v3/comments*' => $replyStatus === 200
            ? Http::response(['id' => 'UgComentario1.resposta'])
            : Http::response(['error' => ['message' => 'Quota exceeded', 'errors' => [['reason' => 'quotaExceeded']]]], $replyStatus),
    ]);
}

function youtubeAutomation(array $attributes = []): YoutubeAutomation
{
    Carbon::setTestNow('2026-11-29 11:00:00');
    $automation = YoutubeAutomation::factory()->create(array_merge([
        'video_id' => 'video000001',
        'replies' => ['{usuario}, aqui está: {link}'],
    ], $attributes));
    Carbon::setTestNow('2026-11-29 12:00:00');

    return $automation;
}

it('replies to a new matching comment with the tracked link', function () {
    $automation = youtubeAutomation();
    fakeYoutubeApi([youtubeThread()]);

    $this->artisan('youtube:check-comments')->assertSuccessful();

    $run = YoutubeAutomationRun::sole();

    expect($run)
        ->status->toBe(YoutubeRunStatus::Sent)
        ->youtube_automation_id->toBe($automation->id)
        ->reply_id->toBe('UgComentario1.resposta')
        ->reply_text->toBe('@maria.obra, aqui está: '.route('youtube.link', $run->link_token));

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/youtube/v3/comments?part=snippet')
        && $request['snippet']['parentId'] === 'UgComentario1'
        && $request['snippet']['textOriginal'] === $run->reply_text);
});

it('posts the short link without a per-person token when the automation has a slug', function () {
    youtubeAutomation(['link_slug' => 'sapata', 'link_hint' => '(copie e cole no navegador)']);
    fakeYoutubeApi([youtubeThread()]);

    $this->artisan('youtube:check-comments')->assertSuccessful();

    expect(YoutubeAutomationRun::sole())
        ->link_token->toBeNull()
        ->reply_text->toBe('@maria.obra, aqui está: localhost/y/sapata (copie e cole no navegador)');
});

it('ignores old, non matching, own and already answered comments', function () {
    youtubeAutomation();
    YoutubeAutomationRun::factory()->create([
        'video_id' => 'video000001',
        'author_channel_id' => 'UCjoao00000000000000000',
    ]);

    fakeYoutubeApi([
        youtubeThread(['id' => 'UgOutroTexto', 'text' => 'Ótimo vídeo']),
        youtubeThread(['id' => 'UgDoDono', 'channel' => YT_OWN_CHANNEL]),
        youtubeThread(['id' => 'UgJoaoDeNovo', 'channel' => 'UCjoao00000000000000000']),
        youtubeThread(['id' => 'UgAntigo', 'at' => '2026-11-29T10:00:00-03:00']),
    ]);

    $this->artisan('youtube:check-comments')->assertSuccessful();

    expect(YoutubeAutomationRun::count())->toBe(1);
    Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), '/youtube/v3/comments'));
});

it('answers each comment only once across checks', function () {
    youtubeAutomation();
    fakeYoutubeApi([youtubeThread()]);

    $this->artisan('youtube:check-comments');
    $this->artisan('youtube:check-comments');

    expect(YoutubeAutomationRun::count())->toBe(1);
});

it('keeps the error in the history when the reply fails', function () {
    youtubeAutomation();
    fakeYoutubeApi([youtubeThread()], replyStatus: 403);

    $this->artisan('youtube:check-comments')->assertSuccessful();

    expect(YoutubeAutomationRun::sole())
        ->status->toBe(YoutubeRunStatus::Failed)
        ->error->toBe('quotaExceeded: Quota exceeded');
});

it('stops replying when the per-check cap is reached', function () {
    config(['services.youtube.max_replies_per_check' => 1]);
    youtubeAutomation();
    fakeYoutubeApi([
        youtubeThread(['id' => 'UgSegundo', 'channel' => 'UCsegundo00000000000000', 'at' => '2026-11-29T11:55:00-03:00']),
        youtubeThread(['id' => 'UgPrimeiro', 'channel' => 'UCprimeiro0000000000000', 'at' => '2026-11-29T11:51:00-03:00']),
    ]);

    $this->artisan('youtube:check-comments');

    // Whoever asked first is answered first.
    expect(YoutubeAutomationRun::sole()->comment_id)->toBe('UgPrimeiro');
});

it('does nothing without the YouTube keys', function () {
    config(['services.youtube.refresh_token' => null]);
    youtubeAutomation();
    Http::fake();

    $this->artisan('youtube:check-comments')->assertSuccessful();

    Http::assertNothingSent();
});
