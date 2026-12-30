<?php

use App\Enums\InstagramMatchType;
use App\Filament\Resources\InstagramAutomations\Pages\CreateInstagramAutomation;
use App\Filament\Resources\InstagramAutomations\Pages\EditInstagramAutomation;
use App\Filament\Resources\InstagramAutomations\Pages\ListInstagramAutomations;
use App\Filament\Resources\InstagramAutomations\Schemas\InstagramAutomationForm;
use App\Models\InstagramAutomation;
use App\Models\InstagramAutomationRun;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'services.instagram.account_id' => '17841445433652556',
        'services.instagram.access_token' => 'token-de-teste',
    ]);
});

function fakeInstagramMedia(): void
{
    Http::fake([
        'graph.facebook.com/*/media*' => Http::response(['data' => [[
            'id' => '17900000001',
            'caption' => 'Sapata sem concreto magro',
            'media_type' => 'VIDEO',
            'media_product_type' => 'REELS',
            'thumbnail_url' => 'https://cdn.example/thumb.jpg',
            'permalink' => 'https://www.instagram.com/reel/abc/',
            'timestamp' => '2026-11-20T15:00:00+0000',
        ]]]),
    ]);
}

it('renders the Instagram pages of the admin panel', function () {
    fakeInstagramMedia();
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $automation = InstagramAutomation::factory()->create();
    InstagramAutomationRun::factory()->for($automation, 'automation')->create(['commenter_username' => 'maria.obra']);

    $this->get('/admin/instagram/automacoes')->assertOk()->assertSee($automation->name);
    $this->get('/admin/instagram/automacoes/create')->assertOk()->assertSee('Prévia no Direct');
    $this->get('/admin/instagram/automacoes/'.$automation->id.'/edit')->assertOk();
    $this->get('/admin/instagram/historico')->assertOk()->assertSee('@maria.obra');
});

it('keeps the Instagram pages away from admins who are not superadmins', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

    $this->get('/admin/instagram/automacoes')->assertForbidden();
    $this->get('/admin/instagram/historico')->assertForbidden();
});

it('creates an automation with a snapshot of the chosen post', function () {
    fakeInstagramMedia();
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));

    Livewire::test(CreateInstagramAutomation::class)
        ->fillForm([
            'name' => 'Ebook no reels da sapata',
            'media_id' => '17900000001',
            'keywords' => [' link ', 'ebook', 'link'],
            'match_type' => InstagramMatchType::Contains->value,
            'dm_message' => 'Oi {usuario}! Aqui está:',
            'link_url' => 'https://ronaldoaires.eng.br/ebooks/concreto-armado-sem-misterio',
            'reply_publicly' => false,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(InstagramAutomation::sole())
        ->keywords->toBe(['link', 'ebook'])
        ->media_caption->toBe('Sapata sem concreto magro')
        ->media_thumbnail_url->toBe('https://cdn.example/thumb.jpg')
        ->media_permalink->toBe('https://www.instagram.com/reel/abc/')
        ->public_replies->toBeNull();
});

it('requires a public reply text when replying publicly', function () {
    fakeInstagramMedia();
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));

    Livewire::test(CreateInstagramAutomation::class)
        ->fillForm([
            'name' => 'Teste',
            'keywords' => ['link'],
            'dm_message' => 'Oi!',
            'reply_publicly' => true,
            'public_replies' => [],
        ])
        ->call('create')
        ->assertHasFormErrors(['public_replies']);
});

it('tells whether a comment would trigger the automation', function (string $comment, string $title) {
    fakeInstagramMedia();
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $automation = InstagramAutomation::factory()->create(['keywords' => ['link']]);

    Livewire::test(EditInstagramAutomation::class, ['record' => $automation->getRouteKey()])
        ->callAction('testComment', ['comment' => $comment])
        ->assertHasNoActionErrors()
        ->assertNotified($title);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/messages'));
})->with([
    'matching' => ['Me manda o LINK', 'Dispararia o Direct'],
    'not matching' => ['Que obra bonita', 'Não dispararia'],
]);

it('previews the direct message and a public reply while the form is filled', function () {
    fakeInstagramMedia();
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));

    Livewire::test(CreateInstagramAutomation::class)
        ->fillForm([
            'dm_message' => 'Oi {usuario}! Aqui está:',
            'link_url' => 'https://ronaldoaires.eng.br/ebooks/x',
            'reply_publicly' => true,
            'public_replies' => ['Te mandei no Direct, {usuario}!'],
        ])
        ->assertSee('Oi @seguidor.exemplo! Aqui está:')
        ->assertSee(route('instagram.link', 'Ab3dE5gH7j'))
        ->assertSee('Te mandei no Direct, @seguidor.exemplo!');
});

it('fills in the suggested public replies when the public reply is turned on', function () {
    fakeInstagramMedia();
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));

    Livewire::test(CreateInstagramAutomation::class)
        ->fillForm([
            'name' => 'Ebook',
            'keywords' => ['link'],
            'dm_message' => 'Oi!',
        ])
        ->set('data.reply_publicly', true)
        ->call('create')
        ->assertHasNoFormErrors();

    expect(InstagramAutomation::sole()->public_replies)->toBe(InstagramAutomationForm::DEFAULT_PUBLIC_REPLIES);
});

it('duplicates an automation onto another post', function () {
    fakeInstagramMedia();
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $original = InstagramAutomation::factory()->inactive()->withPublicReply()->create(['link_button_label' => 'Baixar o ebook']);
    $original->forceFill(['click_count' => 7])->save();
    InstagramAutomationRun::factory()->for($original, 'automation')->create();

    Livewire::test(ListInstagramAutomations::class)
        ->callAction(TestAction::make('replicate')->table($original), ['media_id' => '17900000001'])
        ->assertHasNoFormErrors();

    $copy = InstagramAutomation::whereKeyNot($original->id)->sole();

    expect($copy)
        ->name->toBe('Cópia de '.$original->name)
        ->is_active->toBeTrue()
        ->media_id->toBe('17900000001')
        ->media_caption->toBe('Sapata sem concreto magro')
        ->media_permalink->toBe('https://www.instagram.com/reel/abc/')
        ->keywords->toBe($original->keywords)
        ->match_type->toBe($original->match_type)
        ->dm_message->toBe($original->dm_message)
        ->link_url->toBe($original->link_url)
        ->link_button_label->toBe('Baixar o ebook')
        ->public_replies->toBe($original->public_replies)
        ->click_count->toBe(0)
        ->and($copy->runs()->count())->toBe(0)
        ->and($original->fresh()->media_id)->toBe($original->media_id);
});

it('requires the new post when duplicating', function () {
    fakeInstagramMedia();
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $original = InstagramAutomation::factory()->create();

    Livewire::test(ListInstagramAutomations::class)
        ->callAction(TestAction::make('replicate')->table($original))
        ->assertHasFormErrors(['media_id' => 'required']);

    expect(InstagramAutomation::count())->toBe(1);
});
