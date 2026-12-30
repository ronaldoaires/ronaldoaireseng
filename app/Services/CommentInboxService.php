<?php

namespace App\Services;

use App\Enums\CommentPlatform;
use App\Enums\CommentThreadStatus;
use App\Models\CommentMedia;
use App\Models\CommentThread;
use App\Models\InstagramAutomation;
use App\Models\SavedReply;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Keeps a local copy of the comments of both platforms, so the admin can see
 * whose turn it is in each conversation and answer from a single place.
 */
class CommentInboxService
{
    /** Posts fully read per check; the others are picked up by the next checks. */
    public const INSTAGRAM_POSTS_PER_SYNC = 25;

    /** Conversations that stopped before this, when first read, start out closed. */
    private const BACKLOG_DAYS = 30;

    /** A message this recent may still be missing from the platform's list. */
    private const DELETION_GRACE_MINUTES = 15;

    public function __construct(
        private InstagramService $instagram,
        private YoutubeService $youtube,
    ) {}

    // ─── Reading ────────────────────────────────────────────────────

    /**
     * @return array{updated: int, waiting: int, errors: array<int, string>} "waiting" is how many posts were left for the next check
     */
    public function sync(CommentPlatform $platform, int $postLimit = self::INSTAGRAM_POSTS_PER_SYNC): array
    {
        $summary = ['updated' => 0, 'waiting' => 0, 'errors' => []];

        if (! $this->isConfigured($platform)) {
            $summary['errors'][] = 'As chaves do '.$platform->getLabel().' não estão no .env.';

            return $summary;
        }

        try {
            return match ($platform) {
                CommentPlatform::Instagram => $this->syncInstagram($postLimit, $summary),
                CommentPlatform::Youtube => $this->syncYoutube($summary),
            };
        } catch (Throwable $exception) {
            $summary['errors'][] = $this->describe($exception);

            return $summary;
        }
    }

    public function isConfigured(CommentPlatform $platform): bool
    {
        return match ($platform) {
            CommentPlatform::Instagram => $this->instagram->isConfigured(),
            CommentPlatform::Youtube => $this->youtube->isConfigured(),
        };
    }

    /**
     * Only posts whose comment total changed since the last read are opened.
     *
     * @param  array{updated: int, waiting: int, errors: array<int, string>}  $summary
     * @return array{updated: int, waiting: int, errors: array<int, string>}
     */
    private function syncInstagram(int $postLimit, array $summary): array
    {
        $changed = [];
        $recentMedia = $this->instagram->mediaWithCommentCounts();

        // A cosmetic step: it must never stop the comments from being read.
        rescue(fn () => $this->refreshAutomationThumbnails($recentMedia));

        foreach ($recentMedia as $item) {
            $media = $this->media(CommentPlatform::Instagram, $item['id'], $item);

            if ($media->comments_count !== $item['comments_count'] && ($item['comments_count'] > 0 || $media->comments_count !== null)) {
                $changed[] = [$media, $item['comments_count']];
            }
        }

        $summary['waiting'] = max(0, count($changed) - $postLimit);

        foreach (array_slice($changed, 0, $postLimit) as [$media, $commentsCount]) {
            try {
                $result = $this->instagram->commentThreads($media->external_id);
            } catch (Throwable $exception) {
                $summary['errors'][] = Str::limit((string) $media->title, 40).': '.$this->describe($exception);

                continue;
            }

            $known = $media->threads()->with('messages')->get()->keyBy('external_id');

            foreach ($result['threads'] as $data) {
                $summary['updated'] += (int) $this->store($media, $data, $known->get($data['id']));
            }

            // An empty list for a post that has comments is a hiccup, not a mass deletion.
            if ($result['is_complete'] && ($result['threads'] !== [] || $commentsCount === 0)) {
                $media->threads()
                    ->whereNotIn('external_id', array_column($result['threads'], 'id'))
                    ->where('created_at', '<', now()->subMinutes(self::DELETION_GRACE_MINUTES))
                    ->delete();
            }

            $media->update(['comments_count' => $commentsCount]);
        }

        return $summary;
    }

    /**
     * Instagram image addresses expire after a few days, so the ones saved
     * with the automations are renewed along with the comments.
     *
     * @param  array<int, array{id: string, thumbnail_url: ?string}>  $recentMedia
     */
    private function refreshAutomationThumbnails(array $recentMedia): void
    {
        $freshUrls = array_column($recentMedia, 'thumbnail_url', 'id');

        foreach (InstagramAutomation::query()->whereNotNull('media_id')->get()->groupBy('media_id') as $mediaId => $automations) {
            // Posts too old for the recent list cost one call each, so they are looked up twice a day.
            if (! array_key_exists($mediaId, $freshUrls) && Cache::add('instagram.thumbnail-checked.'.$mediaId, true, now()->addHours(12))) {
                $freshUrls[$mediaId] = rescue(fn () => $this->instagram->media((string) $mediaId)['thumbnail_url']);
            }

            if (filled($freshUrls[$mediaId] ?? null)) {
                $automations->each->update(['media_thumbnail_url' => $freshUrls[$mediaId]]);
            }
        }
    }

    /**
     * @param  array{updated: int, waiting: int, errors: array<int, string>}  $summary
     * @return array{updated: int, waiting: int, errors: array<int, string>}
     */
    private function syncYoutube(array $summary): array
    {
        $threads = collect($this->youtube->channelThreads());

        $known = CommentThread::query()
            ->where('platform', CommentPlatform::Youtube)
            ->whereIn('external_id', $threads->pluck('id'))
            ->get()
            ->keyBy('external_id');

        // The reply total tells whether anything happened in a conversation.
        $changed = $threads->reject(fn (array $data) => $known->get($data['id'])?->reply_count === $data['reply_count']);
        $mediaById = $this->youtubeMedia($changed->pluck('media_id')->unique());

        foreach ($changed as $data) {
            try {
                if (! $data['has_all_replies']) {
                    $data['replies'] = $this->youtube->threadReplies($data['id']);
                    $data['has_all_replies'] = true;
                }
            } catch (Throwable $exception) {
                $summary['errors'][] = $this->describe($exception);

                continue;
            }

            $summary['updated'] += (int) $this->store($mediaById[$data['media_id']], $data, $known->get($data['id']));
        }

        return $summary;
    }

    /**
     * @param  Collection<int, string>  $videoIds
     * @return Collection<string, CommentMedia>
     */
    private function youtubeMedia(Collection $videoIds): Collection
    {
        $media = CommentMedia::query()
            ->where('platform', CommentPlatform::Youtube)
            ->whereIn('external_id', $videoIds)
            ->get()
            ->keyBy('external_id');

        $missing = $videoIds->diff($media->keys());

        if ($missing->isNotEmpty()) {
            $details = $this->youtube->videoDetails($missing->all());

            foreach ($missing as $videoId) {
                $media[$videoId] = $this->media(CommentPlatform::Youtube, $videoId, [
                    ...($details[$videoId] ?? ['title' => null, 'thumbnail_url' => null]),
                    'permalink' => 'https://www.youtube.com/watch?v='.$videoId,
                ]);
            }
        }

        return $media;
    }

    /**
     * Handles the "value" of one Instagram comments webhook, so a new comment
     * shows up right away instead of at the next check.
     *
     * @param  array{id?: string, parent_id?: string, text?: string, media?: array{id?: string}, from?: array{id?: string, username?: string}}  $comment
     */
    public function recordInstagramComment(array $comment): void
    {
        $commentId = (string) ($comment['id'] ?? '');
        $mediaId = (string) ($comment['media']['id'] ?? '');

        if ($commentId === '' || $mediaId === '') {
            return;
        }

        $media = CommentMedia::query()
            ->where('platform', CommentPlatform::Instagram)
            ->where('external_id', $mediaId)
            ->first()
            ?? $this->media(CommentPlatform::Instagram, $mediaId, $this->instagram->media($mediaId));

        $message = [
            'id' => $commentId,
            'author_name' => $comment['from']['username'] ?? null,
            'is_own' => $this->instagram->isOwner($comment['from']['id'] ?? null, $comment['from']['username'] ?? null),
            'text' => (string) ($comment['text'] ?? ''),
            'published_at' => now(),
        ];

        $parentId = (string) ($comment['parent_id'] ?? '');

        if ($parentId === '') {
            $this->store($media, [...$message, 'replies' => [], 'reply_count' => 0, 'has_all_replies' => false]);

            return;
        }

        $thread = $media->threads()->where('external_id', $parentId)->first();

        // First reply seen of a conversation that was never read: bring all of it.
        if ($thread === null) {
            $this->store($media, $this->instagram->commentThread($parentId));

            return;
        }

        $this->addMessage($thread, $message);
    }

    // ─── Answering ──────────────────────────────────────────────────

    /**
     * Publishes an answer under the comment and hands the turn to the other side.
     *
     * @throws RequestException
     */
    public function reply(CommentThread $thread, string $text): void
    {
        $reply = match ($thread->platform) {
            CommentPlatform::Instagram => $this->instagram->replyToComment($thread->external_id, $text),
            CommentPlatform::Youtube => $this->youtube->replyToComment($thread->external_id, $text),
        };

        $this->addMessage($thread, [
            'id' => (string) ($reply['id'] ?? 'local-'.Str::uuid()),
            'author_name' => null,
            'is_own' => true,
            'text' => $text,
            'published_at' => now(),
        ]);
    }

    /**
     * Thanks several comments, never using the same wording twice in a row.
     * Stops at the first refusal, which usually means the platform wants a pause.
     *
     * @param  Collection<int, CommentThread>  $threads
     * @param  Collection<int, SavedReply>  $variations
     * @return array{sent: int, error: ?string}
     */
    public function thank(Collection $threads, Collection $variations): array
    {
        $sent = 0;
        $deck = collect();

        foreach ($threads as $thread) {
            if ($deck->isEmpty()) {
                $deck = $variations->shuffle();
            }

            try {
                $this->reply($thread, $deck->pop()->render($thread->mention()));
            } catch (Throwable $exception) {
                return ['sent' => $sent, 'error' => $this->describe($exception)];
            }

            $sent++;
        }

        return ['sent' => $sent, 'error' => null];
    }

    public function describe(Throwable $exception): string
    {
        if (! $exception instanceof RequestException) {
            return $exception->getMessage();
        }

        // Google's token endpoint answers with a plain string instead of an object.
        return is_string($exception->response->json('error'))
            ? YoutubeService::errorMessage($exception)
            : InstagramService::errorMessage($exception);
    }

    // ─── Storage ────────────────────────────────────────────────────

    /**
     * @param  array{title?: ?string, thumbnail_url?: ?string, permalink?: ?string}  $details
     */
    private function media(CommentPlatform $platform, string $externalId, array $details): CommentMedia
    {
        return CommentMedia::updateOrCreate(
            ['platform' => $platform, 'external_id' => $externalId],
            [
                'title' => filled($details['title'] ?? null) ? Str::limit($details['title'], 490) : null,
                // Instagram image addresses expire, so they are renewed on every check.
                'thumbnail_url' => $details['thumbnail_url'] ?? null,
                'permalink' => $details['permalink'] ?? null,
            ],
        );
    }

    /**
     * Brings a conversation up to date. Returns whether anything changed.
     *
     * @param  array<string, mixed>  $data
     */
    private function store(CommentMedia $media, array $data, ?CommentThread $thread = null): bool
    {
        $thread ??= CommentThread::createOrFirst(
            ['platform' => $media->platform, 'external_id' => $data['id']],
            ['comment_media_id' => $media->id],
        );

        $messages = collect([$data, ...$data['replies']]);
        $knownIds = $thread->messages->pluck('external_id');
        $new = $messages->reject(fn (array $message) => $knownIds->contains($message['id']));

        foreach ($new as $message) {
            $this->createMessage($thread, $message);
        }

        $deleted = $data['has_all_replies']
            ? $thread->messages()
                ->reorder()
                ->whereNotIn('external_id', $messages->pluck('id'))
                ->where('created_at', '<', now()->subMinutes(self::DELETION_GRACE_MINUTES))
                ->delete()
            : 0;

        if ($thread->reply_count !== $data['reply_count']) {
            $thread->update(['reply_count' => $data['reply_count']]);
        }

        if ($new->isEmpty() && $deleted === 0) {
            return false;
        }

        $thread->refreshStatus();

        if ($thread->wasRecentlyCreated && $thread->status === CommentThreadStatus::Pending
            && $thread->last_message_at->lt(now()->subDays(self::BACKLOG_DAYS))) {
            $thread->close();
        }

        return true;
    }

    /**
     * @param  array{id: string, author_name: ?string, is_own: bool, text: string, published_at: mixed}  $message
     */
    private function addMessage(CommentThread $thread, array $message): void
    {
        $this->createMessage($thread, $message);
        $thread->refreshStatus();
    }

    /**
     * The same comment can arrive by webhook and by the periodic check at once.
     *
     * @param  array{id: string, author_name: ?string, is_own: bool, text: string, published_at: mixed}  $message
     */
    private function createMessage(CommentThread $thread, array $message): void
    {
        $thread->messages()->createOrFirst(
            ['external_id' => $message['id']],
            [
                'author_name' => $message['author_name'],
                'is_own' => $message['is_own'],
                'text' => $message['text'],
                'published_at' => $message['published_at'],
            ],
        );
    }
}
