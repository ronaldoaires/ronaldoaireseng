<?php

use App\Enums\YoutubeMatchType;
use App\Filament\Resources\YoutubeAutomations\Pages\CreateYoutubeAutomation;
use App\Filament\Resources\YoutubeAutomations\Schemas\YoutubeAutomationForm;
use App\Models\User;
use App\Models\YoutubeAutomation;
use App\Models\YoutubeAutomationRun;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'services.youtube.client_id' => 'client-id',
        'services.youtube.client_secret' => 'client-secret',
        'services.youtube.refresh_token' => 'refresh-token',
    ]);

    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-token', 'expires_in' => 3599]),
        'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [[
            'id' => 'UCdono',
            'snippet' => ['title' => 'Ronaldo Aires'],
            'contentDetails' => ['relatedPlaylists' => ['uploads' => 'UUdono']],
        ]]]),
        'www.googleapis.com/youtube/v3/playlistItems*' => Http::response(['items' => [[
            'snippet' => [
                'title' => 'Sapata sem concreto magro',
                'thumbnails' => ['medium' => ['url' => 'https://i.ytimg.com/vi/video000001/mqdefault.jpg']],
            ],
            'contentDetails' => ['videoId' => 'video000001', 'videoPublishedAt' => '2026-11-20T15:00:00Z'],
        ]]]),
    ]);
});

it('renders the YouTube pages of the admin panel', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $automation = YoutubeAutomation::factory()->create();
    YoutubeAutomationRun::factory()->for($automation, 'automation')->create(['author_name' => '@maria.obra']);

    $this->get('/admin/youtube/automacoes')->assertOk()->assertSee($automation->name);
    $this->get('/admin/youtube/automacoes/create')->assertOk()->assertSee('Prévia no YouTube');
    $this->get('/admin/youtube/automacoes/'.$automation->id.'/edit')->assertOk();
    $this->get('/admin/youtube/historico')->assertOk()->assertSee('@maria.obra');
});

it('keeps the YouTube pages away from admins who are not superadmins', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

    $this->get('/admin/youtube/automacoes')->assertForbidden();
    $this->get('/admin/youtube/historico')->assertForbidden();
});

it('starts with the ten suggested replies and saves a snapshot of the video', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));

    Livewire::test(CreateYoutubeAutomation::class)
        ->fillForm([
            'name' => 'Ebook no short da sapata',
            'video_id' => 'video000001',
            'keywords' => [' link ', 'ebook', 'link'],
            'match_type' => YoutubeMatchType::Contains->value,
            'link_url' => 'https://ronaldoaires.eng.br/ebooks/concreto-armado-sem-misterio',
            'link_slug' => 'Sapata Ebook',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(YoutubeAutomation::sole())
        ->keywords->toBe(['link', 'ebook'])
        ->link_slug->toBe('sapata-ebook')
        ->replies->toBe(YoutubeAutomationForm::DEFAULT_REPLIES)
        ->video_title->toBe('Sapata sem concreto magro')
        ->video_thumbnail_url->toBe('https://i.ytimg.com/vi/video000001/mqdefault.jpg')
        ->replies_since->not->toBeNull();
});
