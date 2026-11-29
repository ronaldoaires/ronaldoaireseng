<?php

namespace Database\Factories;

use App\Enums\YoutubeRunStatus;
use App\Models\YoutubeAutomation;
use App\Models\YoutubeAutomationRun;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<YoutubeAutomationRun>
 */
class YoutubeAutomationRunFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'youtube_automation_id' => YoutubeAutomation::factory(),
            'status' => YoutubeRunStatus::Sent,
            'comment_id' => 'Ug'.Str::random(24),
            'video_id' => fn (array $attributes) => YoutubeAutomation::find($attributes['youtube_automation_id'])?->video_id ?? 'dQw4w9WgXcQ',
            'author_channel_id' => 'UC'.Str::random(22),
            'author_name' => '@'.fake()->userName(),
            'comment_text' => 'link',
            'link_token' => Str::random(10),
            'reply_text' => 'Aqui está o link',
            'replied_at' => now(),
        ];
    }

    public function failed(string $error = 'Erro da API do YouTube'): static
    {
        return $this->state(fn () => [
            'status' => YoutubeRunStatus::Failed,
            'replied_at' => null,
            'error' => $error,
        ]);
    }
}
