<?php

use App\Models\InstagramAutomation;
use App\Models\InstagramAutomationRun;

it('counts the first click of each person and redirects to the destination', function () {
    $automation = InstagramAutomation::factory()->create(['link_url' => 'https://ronaldoaires.eng.br/ebooks/x']);
    $run = InstagramAutomationRun::factory()->for($automation, 'automation')->create(['link_token' => 'Ab3dE5gH7j']);

    $this->get('/l/Ab3dE5gH7j')->assertRedirect('https://ronaldoaires.eng.br/ebooks/x');
    $this->get('/l/Ab3dE5gH7j')->assertRedirect('https://ronaldoaires.eng.br/ebooks/x');

    expect($automation->fresh()->click_count)->toBe(1)
        ->and($run->fresh()->clicked_at)->not->toBeNull();
});

it('answers an unknown link with 404', function () {
    $this->get('/l/Zz9yX8wV7u')->assertNotFound();
});
