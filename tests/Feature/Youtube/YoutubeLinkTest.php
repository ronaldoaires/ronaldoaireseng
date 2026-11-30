<?php

use App\Models\YoutubeAutomation;
use App\Models\YoutubeAutomationRun;

it('counts the first click of each reply and redirects to the destination', function () {
    $automation = YoutubeAutomation::factory()->create(['link_url' => 'https://ronaldoaires.eng.br/ebooks/x']);
    $run = YoutubeAutomationRun::factory()->for($automation, 'automation')->create(['link_token' => 'Ab3dE5gH7j']);

    $this->get('/y/Ab3dE5gH7j')->assertRedirect('https://ronaldoaires.eng.br/ebooks/x');
    $this->get('/y/Ab3dE5gH7j')->assertRedirect('https://ronaldoaires.eng.br/ebooks/x');

    expect($automation->fresh()->click_count)->toBe(1)
        ->and($run->fresh()->clicked_at)->not->toBeNull();
});

it('answers an unknown link with 404', function () {
    $this->get('/y/Zz9yX8wV7u')->assertNotFound();
});

it('counts a short link visit once per session and redirects to the destination', function () {
    $automation = YoutubeAutomation::factory()->create([
        'link_url' => 'https://ronaldoaires.eng.br/ebooks/x',
        'link_slug' => 'sapata',
    ]);

    $this->get('/y/sapata')->assertRedirect('https://ronaldoaires.eng.br/ebooks/x');
    $this->get('/y/SAPATA')->assertRedirect('https://ronaldoaires.eng.br/ebooks/x');

    expect($automation->fresh()->click_count)->toBe(1);
});
