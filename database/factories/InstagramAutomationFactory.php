<?php

namespace Database\Factories;

use App\Enums\InstagramMatchType;
use App\Models\InstagramAutomation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InstagramAutomation>
 */
class InstagramAutomationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Ebook no reels',
            'is_active' => true,
            'media_id' => (string) fake()->unique()->numerify('179########'),
            'media_caption' => 'Erro grosseiro na sapata',
            'keywords' => ['link'],
            'match_type' => InstagramMatchType::Contains,
            'dm_message' => 'Oi {usuario}! Aqui está o link que você pediu:',
            'link_url' => 'https://ronaldoaires.eng.br/ebooks/concreto-armado-sem-misterio',
            'reply_publicly' => false,
            'public_replies' => null,
        ];
    }

    /**
     * Watches every post of the account instead of a single one.
     */
    public function anyPost(): static
    {
        return $this->state(fn () => [
            'media_id' => null,
            'media_caption' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    /**
     * @param  array<int, string>  $replies
     */
    public function withPublicReply(array $replies = ['Te mandei no Direct, {usuario}!']): static
    {
        return $this->state(fn () => [
            'reply_publicly' => true,
            'public_replies' => $replies,
        ]);
    }
}
