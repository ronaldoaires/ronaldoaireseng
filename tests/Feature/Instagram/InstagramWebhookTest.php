<?php

use App\Enums\InstagramRunStatus;
use App\Models\InstagramAutomation;
use App\Models\InstagramAutomationRun;
use App\Services\CommentInboxService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

const IG_ACCOUNT_ID = '17841445433652556';
const IG_APP_SECRET = 'segredo-do-app';

beforeEach(function () {
    // The inbox makes its own API calls; these tests are about the automations.
    $this->inbox = $this->mock(CommentInboxService::class)->shouldIgnoreMissing();

    config([
        'services.instagram.account_id' => IG_ACCOUNT_ID,
        'services.instagram.access_token' => 'token-de-teste',
        'services.instagram.app_secret' => IG_APP_SECRET,
        'services.instagram.webhook_verify_token' => 'verificar-123',
    ]);

    // The webhook defers the API calls until after the response.
    $this->withoutDefer();
});

/**
 * Posts a signed "comments" webhook, the way Meta sends it.
 *
 * @param  array<string, mixed>  $overrides
 */
function postInstagramComment(array $overrides = []): TestResponse
{
    $value = array_replace_recursive([
        'id' => '18000000001',
        'text' => 'Quero o LINK!',
        'media' => ['id' => '17900000001', 'media_product_type' => 'REELS'],
        'from' => ['id' => '2600000001', 'username' => 'maria.obra'],
    ], $overrides);

    $body = json_encode([
        'object' => 'instagram',
        'entry' => [['id' => IG_ACCOUNT_ID, 'time' => time(), 'changes' => [['field' => 'comments', 'value' => $value]]]],
    ]);

    return test()->call('POST', '/webhooks/instagram', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, IG_APP_SECRET),
    ], $body);
}

function fakeInstagramApi(): void
{
    Http::fake([
        'graph.facebook.com/*/messages' => Http::response(['recipient_id' => '2600000001', 'message_id' => 'm_1']),
        'graph.facebook.com/*/replies' => Http::response(['id' => '18000000999']),
    ]);
}

it('answers the verification handshake with the challenge', function () {
    $this->get('/webhooks/instagram?hub.mode=subscribe&hub.verify_token=verificar-123&hub.challenge=987654')
        ->assertOk()
        ->assertSeeText('987654');
});

it('refuses the handshake with a wrong verify token with 403', function () {
    $this->get('/webhooks/instagram?hub.mode=subscribe&hub.verify_token=errado&hub.challenge=987654')
        ->assertForbidden();
});

it('rejects a webhook without a valid signature with 401', function () {
    $this->postJson('/webhooks/instagram', ['object' => 'instagram', 'entry' => []])
        ->assertUnauthorized();
});

it('sends the direct message with the tracked link in a button when a comment matches', function () {
    fakeInstagramApi();
    $automation = InstagramAutomation::factory()->create([
        'media_id' => '17900000001',
        'keywords' => ['link'],
        'link_button_label' => 'Baixar o ebook',
    ]);

    postInstagramComment()->assertOk();

    $run = InstagramAutomationRun::sole();

    expect($run)
        ->status->toBe(InstagramRunStatus::Sent)
        ->instagram_automation_id->toBe($automation->id)
        ->commenter_username->toBe('maria.obra')
        ->dm_sent_at->not->toBeNull();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.facebook.com/v23.0/'.IG_ACCOUNT_ID.'/messages'
        && $request['recipient'] === ['comment_id' => '18000000001']
        && $request['message']['attachment']['payload'] === [
            'template_type' => 'button',
            'text' => 'Oi @maria.obra! Aqui está o link que você pediu:',
            'buttons' => [[
                'type' => 'web_url',
                'url' => route('instagram.link', $run->link_token),
                'title' => 'Baixar o ebook',
            ]],
        ]);
    Http::assertSentCount(1);
});

it('falls back to the link in the text when Instagram refuses the button', function () {
    Http::fake([
        'graph.facebook.com/*/messages' => Http::sequence()
            ->push(['error' => ['code' => 100, 'message' => 'Invalid parameter']], 400)
            ->push(['recipient_id' => '2600000001', 'message_id' => 'm_1']),
    ]);
    InstagramAutomation::factory()->create(['media_id' => '17900000001']);

    postInstagramComment()->assertOk();

    $run = InstagramAutomationRun::sole();

    expect($run)
        ->status->toBe(InstagramRunStatus::Sent)
        ->error->toBe('Botão recusado pelo Instagram (100 Invalid parameter). Enviado com o link no texto.');
    Http::assertSent(fn (Request $request) => ($request['message']['text'] ?? null)
        === "Oi @maria.obra! Aqui está o link que você pediu:\n\n".route('instagram.link', $run->link_token));
    Http::assertSentCount(2);
});

it('sends a plain text message when the automation has no link', function () {
    fakeInstagramApi();
    InstagramAutomation::factory()->create(['media_id' => '17900000001', 'link_url' => null, 'dm_message' => 'Valeu, {usuario}!']);

    postInstagramComment()->assertOk();

    Http::assertSent(fn (Request $request) => $request['message'] === ['text' => 'Valeu, @maria.obra!']);
    expect(InstagramAutomationRun::sole()->link_token)->toBeNull();
});

it('also replies publicly when the automation asks for it', function () {
    fakeInstagramApi();
    InstagramAutomation::factory()->withPublicReply(['Te mandei no Direct, {usuario}!'])->create(['media_id' => '17900000001']);

    postInstagramComment()->assertOk();

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/18000000001/replies')
        && $request['message'] === 'Te mandei no Direct, @maria.obra!');
    expect(InstagramAutomationRun::sole()->public_reply_sent_at)->not->toBeNull();
});

it('ignores comments that do not trigger a message', function (array $comment, ?Closure $arrange) {
    Http::fake();
    InstagramAutomation::factory()->create(['media_id' => '17900000001', 'keywords' => ['link']]);
    $arrange?->__invoke();

    postInstagramComment($comment)->assertOk();

    Http::assertNothingSent();
})->with([
    'no keyword' => [['text' => 'Que obra bonita'], null],
    'keyword inside another word' => [['text' => 'me segue no linkedin'], null],
    'own account comment' => [['from' => ['id' => IG_ACCOUNT_ID, 'username' => 'ronaldoaireseng']], null],
    'another post' => [['media' => ['id' => '17900000002']], null],
    'inactive automation' => [[], fn () => InstagramAutomation::query()->update(['is_active' => false])],
]);

it('handles a retried webhook only once', function () {
    fakeInstagramApi();
    InstagramAutomation::factory()->create(['media_id' => '17900000001']);

    postInstagramComment()->assertOk();
    postInstagramComment()->assertOk();

    expect(InstagramAutomationRun::count())->toBe(1);
    Http::assertSentCount(1);
});

it('does not message the same person twice on the same post', function () {
    fakeInstagramApi();
    InstagramAutomation::factory()->create(['media_id' => '17900000001']);

    postInstagramComment()->assertOk();
    postInstagramComment(['id' => '18000000002', 'text' => 'link de novo'])->assertOk();

    expect(InstagramAutomationRun::count())->toBe(1);
    Http::assertSentCount(1);
});

it('prefers the automation of the post over an any-post automation', function () {
    fakeInstagramApi();
    InstagramAutomation::factory()->anyPost()->create(['name' => 'Geral']);
    $specific = InstagramAutomation::factory()->create(['name' => 'Do reels', 'media_id' => '17900000001']);

    postInstagramComment()->assertOk();

    expect(InstagramAutomationRun::sole()->instagram_automation_id)->toBe($specific->id);
});

it('uses an any-post automation on posts without their own rule', function () {
    fakeInstagramApi();
    $general = InstagramAutomation::factory()->anyPost()->create();

    postInstagramComment(['media' => ['id' => '17900000777']])->assertOk();

    expect(InstagramAutomationRun::sole()->instagram_automation_id)->toBe($general->id);
});

it('records the API error when the direct message fails', function () {
    Http::fake([
        'graph.facebook.com/*/messages' => Http::response(['error' => ['code' => 10, 'message' => 'Application does not have permission']], 400),
    ]);
    InstagramAutomation::factory()->withPublicReply()->create(['media_id' => '17900000001']);

    postInstagramComment()->assertOk();

    expect(InstagramAutomationRun::sole())
        ->status->toBe(InstagramRunStatus::Failed)
        ->error->toBe('Direct: 10 Application does not have permission')
        ->public_reply_sent_at->toBeNull();
    // The button attempt, then the plain-text fallback.
    Http::assertSentCount(2);
});

it('lets the same person try again after a failed direct message', function () {
    fakeInstagramApi();
    $automation = InstagramAutomation::factory()->create(['media_id' => '17900000001']);
    InstagramAutomationRun::factory()->for($automation, 'automation')->failed()->create([
        'media_id' => '17900000001',
        'commenter_id' => '2600000001',
    ]);

    postInstagramComment()->assertOk();

    expect(InstagramAutomationRun::query()->where('status', InstagramRunStatus::Sent)->count())->toBe(1);
});

it('hands every comment to the inbox, whose failure never stops an automation', function () {
    fakeInstagramApi();
    InstagramAutomation::factory()->anyPost()->create(['keywords' => ['link']]);
    $this->inbox->shouldReceive('recordInstagramComment')
        ->once()
        ->withArgs(fn (array $comment) => $comment['id'] === '18000000001')
        ->andThrow(new RuntimeException('Inbox fora do ar'));

    postInstagramComment()->assertOk();

    expect(InstagramAutomationRun::sole()->status)->toBe(InstagramRunStatus::Sent);
});
