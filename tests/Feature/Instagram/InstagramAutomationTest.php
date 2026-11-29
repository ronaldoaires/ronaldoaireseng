<?php

use App\Enums\InstagramMatchType;
use App\Models\InstagramAutomation;

it('matches comments ignoring case, accents and punctuation', function (string $comment, InstagramMatchType $matchType, bool $expected) {
    $automation = InstagramAutomation::factory()->make([
        'keywords' => ['link', 'eu quero'],
        'match_type' => $matchType,
    ]);

    expect($automation->matchesComment($comment))->toBe($expected);
})->with([
    'exact word' => ['LINK!', InstagramMatchType::Exact, true],
    'exact phrase with accents' => ['Eu  QUÉRO', InstagramMatchType::Exact, true],
    'exact rejects longer text' => ['me manda o link', InstagramMatchType::Exact, false],
    'contains inside a sentence' => ['me manda o link por favor', InstagramMatchType::Contains, true],
    'contains a phrase' => ['Oi, eu quero sim!', InstagramMatchType::Contains, true],
    'contains needs whole words' => ['segue no linkedin', InstagramMatchType::Contains, false],
    'emoji only' => ['🔥🔥', InstagramMatchType::Contains, false],
]);

it('builds the direct message with the username and the tracked link', function () {
    $automation = InstagramAutomation::factory()->make([
        'dm_message' => 'Oi {usuario}, segue o material:',
        'link_url' => 'https://ronaldoaires.eng.br/ebooks/x',
    ]);

    expect($automation->directMessageText('maria', 'Ab3dE5gH7j'))
        ->toBe("Oi @maria, segue o material:\n\n".route('instagram.link', 'Ab3dE5gH7j'))
        ->and($automation->directMessageText(null, null))
        ->toBe("Oi, segue o material:\n\nhttps://ronaldoaires.eng.br/ebooks/x");
});

it('sends no public reply unless it is enabled with at least one text', function () {
    $withoutToggle = InstagramAutomation::factory()->make(['reply_publicly' => false, 'public_replies' => ['Oi']]);
    $withoutTexts = InstagramAutomation::factory()->make(['reply_publicly' => true, 'public_replies' => ['']]);

    expect($withoutToggle->randomPublicReply('maria'))->toBeNull()
        ->and($withoutTexts->randomPublicReply('maria'))->toBeNull();
});
