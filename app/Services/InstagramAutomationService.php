<?php

namespace App\Services;

use App\Enums\InstagramRunStatus;
use App\Models\InstagramAutomation;
use App\Models\InstagramAutomationRun;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;

/**
 * Turns an Instagram "comments" webhook event into a direct message
 * (and an optional public reply) when an automation matches it.
 */
class InstagramAutomationService
{
    public function __construct(private InstagramService $instagram) {}

    /**
     * Handles the "value" of one comments change. Returns the run that was
     * recorded, or null when the comment is ignored.
     *
     * @param  array{id?: string, text?: string, media?: array{id?: string}, from?: array{id?: string, username?: string}}  $comment
     */
    public function handleComment(array $comment): ?InstagramAutomationRun
    {
        $commentId = (string) ($comment['id'] ?? '');
        $text = (string) ($comment['text'] ?? '');
        $mediaId = (string) ($comment['media']['id'] ?? '');
        $commenterId = (string) ($comment['from']['id'] ?? '');
        $username = $comment['from']['username'] ?? null;

        if ($commentId === '' || $mediaId === '' || $commenterId === '' || $text === '') {
            return null;
        }

        // Our own public replies also arrive as comments: never answer ourselves.
        if ($commenterId === $this->instagram->accountId()) {
            return null;
        }

        // Meta retries a webhook until it gets a 200: handle each comment once.
        if (InstagramAutomationRun::query()->where('comment_id', $commentId)->exists()) {
            return null;
        }

        $automation = InstagramAutomation::query()
            ->watching($mediaId)
            ->get()
            ->first(fn (InstagramAutomation $automation) => $automation->matchesComment($text));

        if ($automation === null || $this->alreadyMessaged($mediaId, $commenterId)) {
            return null;
        }

        try {
            $run = InstagramAutomationRun::create([
                'instagram_automation_id' => $automation->id,
                'status' => InstagramRunStatus::Failed,
                'comment_id' => $commentId,
                'media_id' => $mediaId,
                'commenter_id' => $commenterId,
                'commenter_username' => $username,
                'comment_text' => Str::limit($text, 2000, ''),
                'link_token' => filled($automation->link_url) ? $this->newLinkToken() : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // A parallel retry of the same webhook got here first.
            return null;
        }

        $this->send($automation, $run);

        return $run;
    }

    private function alreadyMessaged(string $mediaId, string $commenterId): bool
    {
        return InstagramAutomationRun::query()
            ->where('media_id', $mediaId)
            ->where('commenter_id', $commenterId)
            ->where('status', InstagramRunStatus::Sent)
            ->exists();
    }

    private function send(InstagramAutomation $automation, InstagramAutomationRun $run): void
    {
        try {
            $note = $this->sendDirectMessage($automation, $run);
        } catch (RequestException $exception) {
            $run->update(['error' => 'Direct: '.InstagramService::errorMessage($exception)]);

            return;
        }

        $run->update(['status' => InstagramRunStatus::Sent, 'dm_sent_at' => now(), 'error' => $note]);

        $publicReply = $automation->randomPublicReply($run->commenter_username);

        if ($publicReply === null) {
            return;
        }

        try {
            $this->instagram->replyToComment($run->comment_id, $publicReply);
            $run->update(['public_reply_sent_at' => now()]);
        } catch (RequestException $exception) {
            // The direct message already went out, so the run stays "sent".
            $run->update(['error' => 'Resposta pública: '.InstagramService::errorMessage($exception)]);
        }
    }

    /**
     * Sends the link in a button; if Instagram refuses that format, sends the
     * plain-text version instead. Returns a note for the history when the
     * fallback was used.
     *
     * @throws RequestException
     */
    private function sendDirectMessage(InstagramAutomation $automation, InstagramAutomationRun $run): ?string
    {
        if (! $automation->hasLink()) {
            $this->instagram->sendPrivateReply($run->comment_id, $automation->directMessageBody($run->commenter_username));

            return null;
        }

        try {
            $this->instagram->sendPrivateButtonReply(
                $run->comment_id,
                $automation->directMessageBody($run->commenter_username),
                $automation->linkButtonLabel(),
                (string) $automation->trackedLinkUrl($run->link_token),
            );

            return null;
        } catch (RequestException $exception) {
            // A 5xx or a timeout may mean the message went out; only a clear refusal is retried.
            if (! $exception->response->clientError()) {
                throw $exception;
            }

            $this->instagram->sendPrivateReply(
                $run->comment_id,
                $automation->directMessageText($run->commenter_username, $run->link_token),
            );

            return 'Botão recusado pelo Instagram ('.InstagramService::errorMessage($exception).'). Enviado com o link no texto.';
        }
    }

    private function newLinkToken(): string
    {
        do {
            $token = Str::random(10);
        } while (InstagramAutomationRun::query()->where('link_token', $token)->exists());

        return $token;
    }
}
