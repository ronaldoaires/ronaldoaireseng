<?php

namespace App\Services;

use App\Enums\YoutubeRunStatus;
use App\Models\YoutubeAutomation;
use App\Models\YoutubeAutomationRun;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * YouTube has no comment webhook: the scheduler calls checkComments() every
 * few minutes, which reads the new comments of each watched video and posts
 * a reply under the ones that match an automation.
 */
class YoutubeAutomationService
{
    public function __construct(private YoutubeService $youtube) {}

    /**
     * @return array{videos: int, comments: int, replied: int, failed: int, errors: array<int, string>}
     */
    public function checkComments(): array
    {
        $summary = ['videos' => 0, 'comments' => 0, 'replied' => 0, 'failed' => 0, 'errors' => []];

        if (! $this->youtube->isConfigured()) {
            $summary['errors'][] = 'As chaves do YouTube não estão no .env.';

            return $summary;
        }

        $automationsByVideo = YoutubeAutomation::query()->active()->orderBy('id')->get()->groupBy('video_id');

        if ($automationsByVideo->isEmpty()) {
            return $summary;
        }

        try {
            $ownChannelId = $this->youtube->channel()['id'];
        } catch (Throwable $exception) {
            $summary['errors'][] = 'Canal: '.$this->describe($exception);

            return $summary;
        }

        $remainingReplies = max(1, (int) config('services.youtube.max_replies_per_check', 20));

        foreach ($automationsByVideo as $videoId => $automations) {
            if ($remainingReplies <= 0) {
                break;
            }

            $summary['videos']++;
            $since = $automations->min('replies_since') ?? now();

            try {
                $comments = $this->youtube->commentsSince((string) $videoId, $since);
            } catch (Throwable $exception) {
                $summary['errors'][] = 'Vídeo '.$videoId.': '.$this->describe($exception);

                continue;
            }

            // Oldest first, so whoever asked first is answered first when the cap is hit.
            foreach (array_reverse($comments) as $comment) {
                if ($remainingReplies <= 0) {
                    break;
                }

                $summary['comments']++;
                $run = $this->handleComment($automations, (string) $videoId, $comment, $ownChannelId);

                if ($run === null) {
                    continue;
                }

                $remainingReplies--;
                $run->status === YoutubeRunStatus::Sent ? $summary['replied']++ : $summary['failed']++;
            }
        }

        return $summary;
    }

    /**
     * @param  Collection<int, YoutubeAutomation>  $automations  active rules of this video
     * @param  array{id: string, text: string, author_name: ?string, author_channel_id: string, published_at: Carbon}  $comment
     */
    private function handleComment(Collection $automations, string $videoId, array $comment, string $ownChannelId): ?YoutubeAutomationRun
    {
        if ($comment['id'] === '' || $comment['text'] === '' || $comment['author_channel_id'] === '') {
            return null;
        }

        // Comments made by the channel itself are never answered.
        if ($comment['author_channel_id'] === $ownChannelId) {
            return null;
        }

        // Every check sees the same recent comments again: answer each one once.
        if (YoutubeAutomationRun::query()->where('comment_id', $comment['id'])->exists()) {
            return null;
        }

        $automation = $automations->first(fn (YoutubeAutomation $automation) => $automation->replies_since !== null
            && $comment['published_at']->gte($automation->replies_since)
            && $automation->matchesComment($comment['text']));

        if ($automation === null || $this->alreadyAnswered($videoId, $comment['author_channel_id'])) {
            return null;
        }

        try {
            $run = YoutubeAutomationRun::create([
                'youtube_automation_id' => $automation->id,
                'status' => YoutubeRunStatus::Failed,
                'comment_id' => $comment['id'],
                'video_id' => $videoId,
                'author_channel_id' => $comment['author_channel_id'],
                'author_name' => $comment['author_name'],
                'comment_text' => Str::limit($comment['text'], 2000, ''),
                // A short link is shared by everyone, so only the per-person link needs a token.
                'link_token' => $automation->hasLink() && ! $automation->hasShortLink() ? $this->newLinkToken() : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // An overlapping check got here first.
            return null;
        }

        $this->reply($automation, $run);

        return $run;
    }

    private function alreadyAnswered(string $videoId, string $authorChannelId): bool
    {
        return YoutubeAutomationRun::query()
            ->where('video_id', $videoId)
            ->where('author_channel_id', $authorChannelId)
            ->where('status', YoutubeRunStatus::Sent)
            ->exists();
    }

    private function reply(YoutubeAutomation $automation, YoutubeAutomationRun $run): void
    {
        $text = $automation->randomReply($run->author_name, $run->link_token);

        if ($text === null) {
            $run->update(['error' => 'A automação não tem nenhuma versão de resposta.']);

            return;
        }

        $run->update(['reply_text' => $text]);

        try {
            $reply = $this->youtube->replyToComment($run->comment_id, $text);
        } catch (Throwable $exception) {
            $run->update(['error' => $this->describe($exception)]);

            return;
        }

        $run->update([
            'status' => YoutubeRunStatus::Sent,
            'reply_id' => $reply['id'] ?? null,
            'replied_at' => now(),
        ]);
    }

    private function describe(Throwable $exception): string
    {
        return $exception instanceof RequestException
            ? YoutubeService::errorMessage($exception)
            : $exception->getMessage();
    }

    private function newLinkToken(): string
    {
        do {
            $token = Str::random(10);
        } while (YoutubeAutomationRun::query()->where('link_token', $token)->exists());

        return $token;
    }
}
