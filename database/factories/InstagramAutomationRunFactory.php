<?php

namespace Database\Factories;

use App\Enums\InstagramRunStatus;
use App\Models\InstagramAutomation;
use App\Models\InstagramAutomationRun;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<InstagramAutomationRun>
 */
class InstagramAutomationRunFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'instagram_automation_id' => InstagramAutomation::factory(),
            'status' => InstagramRunStatus::Sent,
            'comment_id' => (string) fake()->unique()->numerify('180########'),
            'media_id' => fn (array $attributes) => InstagramAutomation::find($attributes['instagram_automation_id'])?->media_id ?? '17900000001',
            'commenter_id' => (string) fake()->numerify('26#########'),
            'commenter_username' => fake()->userName(),
            'comment_text' => 'link',
            'link_token' => Str::random(10),
            'dm_sent_at' => now(),
        ];
    }

    public function failed(string $error = 'Erro da API do Instagram'): static
    {
        return $this->state(fn () => [
            'status' => InstagramRunStatus::Failed,
            'dm_sent_at' => null,
            'error' => $error,
        ]);
    }
}
