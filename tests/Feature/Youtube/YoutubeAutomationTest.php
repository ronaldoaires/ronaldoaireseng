<?php

use App\Enums\YoutubeMatchType;
use App\Models\YoutubeAutomation;
use Illuminate\Support\Carbon;

it('matches comments ignoring case, accents and punctuation', function (string $comment, YoutubeMatchType $matchType, bool $expected) {
    $automation = YoutubeAutomation::factory()->make([
        'keywords' => ['link', 'eu quero'],
        'match_type' => $matchType,
    ]);

    expect($automation->matchesComment($comment))->toBe($expected);
})->with([
    'exact word' => ['LINK!', YoutubeMatchType::Exact, true],
    'exact rejects longer text' => ['me manda o link', YoutubeMatchType::Exact, false],
    'contains a phrase with accents' => ['Oi, eu QUÉRO sim!', YoutubeMatchType::Contains, true],
    'contains needs whole words' => ['segue no linkedin', YoutubeMatchType::Contains, false],
]);

it('builds the reply with the name and the tracked link', function () {
    $automation = YoutubeAutomation::factory()->make(['link_url' => 'https://ronaldoaires.eng.br/ebooks/x']);

    expect($automation->renderReply('{usuario}, segue: {link} Boa obra!', '@maria', 'Ab3dE5gH7j'))
        ->toBe('@maria, segue: '.route('youtube.link', 'Ab3dE5gH7j').' Boa obra!')
        // Without {link} in the text, the link goes on its own line at the end.
        ->and($automation->renderReply('Aqui está, {usuario}!', null, 'Ab3dE5gH7j'))
        ->toBe("Aqui está!\n".route('youtube.link', 'Ab3dE5gH7j'));
});

it('drops the link placeholder when the automation has no link', function () {
    $automation = YoutubeAutomation::factory()->withoutLink()->make();

    expect($automation->renderReply('Valeu, {usuario}! {link}', '@maria', null))->toBe('Valeu, @maria!');
});

it('only answers comments made after the automation is switched on', function () {
    Carbon::setTestNow('2026-11-29 10:00:00');
    $automation = YoutubeAutomation::factory()->inactive()->create();

    Carbon::setTestNow('2026-11-30 08:00:00');
    $automation->update(['is_active' => true]);

    expect($automation->fresh()->replies_since->toDateTimeString())->toBe('2026-11-30 08:00:00');
});

it('uses the typeable short link with its hint when a slug is set', function () {
    $automation = YoutubeAutomation::factory()->make(['link_slug' => 'sapata', 'link_hint' => null]);

    expect($automation->renderReply('Pronto, {usuario}! É só acessar: {link}', '@maria', null))
        ->toBe('Pronto, @maria! É só acessar: localhost/y/sapata '.YoutubeAutomation::DEFAULT_LINK_HINT);
});
