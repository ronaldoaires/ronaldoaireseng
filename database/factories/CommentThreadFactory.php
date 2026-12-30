<?php

namespace Database\Factories;

use App\Enums\CommentPlatform;
use App\Models\CommentMedia;
use App\Models\CommentThread;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommentThread>
 */
class CommentThreadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'comment_media_id' => CommentMedia::factory(),
            'platform' => CommentPlatform::Instagram,
            'external_id' => (string) fake()->unique()->numerify('180########'),
        ];
    }

    public function youtube(): static
    {
        return $this->state(fn () => [
            'comment_media_id' => CommentMedia::factory()->youtube(),
            'platform' => CommentPlatform::Youtube,
        ]);
    }

    /**
     * Fills the conversation, oldest message first, and works out whose turn it is.
     *
     * @param  array<int, array{0: string|null, 1: string}>  $messages  [author, text]; a null author is the owner
     */
    public function withMessages(array $messages): static
    {
        return $this->afterCreating(function (CommentThread $thread) use ($messages) {
            foreach ($messages as $index => [$author, $text]) {
                $thread->messages()->create([
                    'external_id' => $index === 0 ? $thread->external_id : $thread->external_id.'.'.$index,
                    'author_name' => $author,
                    'is_own' => $author === null,
                    'text' => $text,
                    'published_at' => now()->subHour()->addMinutes($index),
                ]);
            }

            $thread->refreshStatus();
        });
    }
}
