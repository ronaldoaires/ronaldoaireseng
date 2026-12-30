<?php

use App\Enums\CommentThreadStatus;
use App\Enums\SavedReplyKind;
use App\Filament\Pages\Comments;
use App\Filament\Resources\SavedReplies\Pages\ManageSavedReplies;
use App\Models\CommentThread;
use App\Models\SavedReply;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'services.instagram.account_id' => '17841445433652556',
        'services.instagram.access_token' => 'token-de-teste',
    ]);

    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
});

it('shows the pending conversations of each platform', function () {
    CommentThread::factory()->withMessages([['maria', 'Precisa de lona?']])->create();
    CommentThread::factory()->withMessages([['joao', 'Qual o traço?'], [null, 'Um para quatro']])->create();
    CommentThread::factory()->youtube()->withMessages([['@ana', 'E a viga?']])->create();

    $this->get('/admin/comentarios')
        ->assertOk()
        ->assertSee('Precisa de lona?')
        ->assertDontSee('Um para quatro')
        ->assertDontSee('E a viga?');

    $this->get('/admin/comentarios?rede=youtube')->assertOk()->assertSee('E a viga?');
    $this->get('/admin/comentarios?rede=orkut&situacao=x')->assertOk()->assertSee('Precisa de lona?');
    $this->get('/admin/comentarios/respostas-prontas')->assertOk()->assertSee('Valeu demais, {usuario}!');
});

it('keeps the inbox away from admins who are not superadmins', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

    $this->get('/admin/comentarios')->assertForbidden();
    $this->get('/admin/comentarios/respostas-prontas')->assertForbidden();
});

it('publishes the answer and opens the next conversation', function () {
    Http::fake(['graph.facebook.com/*/replies' => Http::response(['id' => '18000000099'])]);
    $older = CommentThread::factory()->withMessages([['joao', 'Qual o traço?']])->create();
    $this->travel(1)->minutes();
    $newer = CommentThread::factory()->withMessages([['maria', 'Precisa de lona?']])->create();

    Livewire::test(Comments::class)
        ->call('openThread', $newer->id)
        ->assertSet('replyText', '@maria ')
        ->call('sendReply')
        ->assertHasErrors('replyText')
        ->set('replyText', '@maria Precisa sim')
        ->call('sendReply')
        ->assertHasNoErrors()
        ->assertSet('threadId', $older->id)
        ->assertSet('replyText', '@joao ');

    expect($newer->fresh())
        ->status->toBe(CommentThreadStatus::Answered)
        ->last_message_text->toBe('@maria Precisa sim');
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/'.$newer->external_id.'/replies')
        && $request['message'] === '@maria Precisa sim');
});

it('keeps the text and the conversation when the platform refuses the answer', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 100, 'message' => 'Comentário apagado']], 400)]);
    $thread = CommentThread::factory()->withMessages([['maria', 'Precisa de lona?']])->create();

    Livewire::test(Comments::class)
        ->call('openThread', $thread->id)
        ->set('replyText', 'Precisa sim')
        ->call('sendReply')
        ->assertNotified('A resposta não foi publicada')
        ->assertSet('threadId', $thread->id)
        ->assertSet('replyText', 'Precisa sim');

    expect($thread->fresh()->status)->toBe(CommentThreadStatus::Pending);
});

it('closes a conversation without answering', function () {
    $thread = CommentThread::factory()->withMessages([['maria', 'Kkkk']])->create();

    Livewire::test(Comments::class)->call('openThread', $thread->id)->call('closeThread')->assertSet('threadId', null);

    expect($thread->fresh()->status)->toBe(CommentThreadStatus::Closed);
});

it('inserts ready answers and saves new ones', function () {
    $thread = CommentThread::factory()->withMessages([['maria', 'Onde compro?']])->create();
    $withName = SavedReply::factory()->create();
    $withoutName = SavedReply::factory()->create(['text' => 'Está no meu perfil']);

    Livewire::test(Comments::class)
        ->call('openThread', $thread->id)
        ->call('insertSavedReply', $withoutName->id)
        ->assertSet('replyText', '@maria Está no meu perfil')
        ->set('replyText', '@maria ')
        ->call('insertSavedReply', $withName->id)
        ->assertSet('replyText', '@maria, o ebook está no link do meu perfil!')
        ->set('replyText', '@maria usa lona de 200 micras')
        ->callAction('saveReply', ['title' => 'Lona'])
        ->assertHasNoActionErrors();

    expect(SavedReply::firstWhere('title', 'Lona'))
        ->kind->toBe(SavedReplyKind::Answer)
        ->text->toBe('{usuario} usa lona de 200 micras');
});

it('separates praise and thanks the ticked ones', function () {
    Http::fake(['graph.facebook.com/*/replies' => Http::sequence()->push(['id' => 'r1'])->push(['id' => 'r2'])]);
    $praise = CommentThread::factory()->count(2)->withMessages([['maria', 'Top demais 👏']])->create();
    $question = CommentThread::factory()->withMessages([['joao', 'Qual o traço?']])->create();

    Livewire::test(Comments::class)
        ->call('showKind', 'praise')
        ->assertDontSee('Qual o traço?')
        ->call('showStatus', 'closed')
        ->call('showStatus', 'pending')
        ->call('selectVisible')
        ->callAction('thankSelected')
        ->assertNotified('2 agradecimentos publicados')
        ->assertSet('selected', []);

    expect($praise->every(fn ($thread) => $thread->fresh()->status === CommentThreadStatus::Answered))->toBeTrue()
        ->and($question->fresh()->status)->toBe(CommentThreadStatus::Pending);
});

it('creates a thank-you text without asking for a name', function () {
    Livewire::test(ManageSavedReplies::class)
        ->callAction('create', ['kind' => SavedReplyKind::Thanks->value, 'text' => 'Show, {usuario}!'])
        ->assertHasNoFormErrors();

    expect(SavedReply::firstWhere('text', 'Show, {usuario}!')?->kind)->toBe(SavedReplyKind::Thanks);
});
