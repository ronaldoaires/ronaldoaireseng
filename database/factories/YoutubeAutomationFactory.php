<?php

namespace Database\Factories;

use App\Enums\YoutubeMatchType;
use App\Models\YoutubeAutomation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<YoutubeAutomation>
 */
class YoutubeAutomationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Ebook no short da sapata',
            'is_active' => true,
            'video_id' => fake()->unique()->regexify('[A-Za-z0-9_-]{11}'),
            'video_title' => 'Erro grosseiro na sapata',
            'keywords' => ['link'],
            'match_type' => YoutubeMatchType::Contains,
            'link_url' => 'https://ronaldoaires.eng.br/ebooks/concreto-armado-sem-misterio',
            'replies' => ['{usuario}, aqui está o link: {link}'],
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function withoutLink(): static
    {
        return $this->state(fn () => ['link_url' => null]);
    }
}
