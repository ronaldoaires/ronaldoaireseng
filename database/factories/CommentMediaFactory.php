<?php

namespace Database\Factories;

use App\Enums\CommentPlatform;
use App\Models\CommentMedia;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommentMedia>
 */
class CommentMediaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'platform' => CommentPlatform::Instagram,
            'external_id' => (string) fake()->unique()->numerify('179########'),
            'title' => 'Sapata sem concreto magro',
            'permalink' => 'https://www.instagram.com/reel/abc/',
        ];
    }

    public function youtube(): static
    {
        return $this->state(fn () => [
            'platform' => CommentPlatform::Youtube,
            'external_id' => fake()->unique()->regexify('[A-Za-z0-9_-]{11}'),
        ]);
    }
}
