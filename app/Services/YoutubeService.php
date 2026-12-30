<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper over the YouTube Data API v3 (no SDK), authorized as the
 * owner's channel through a long-lived OAuth refresh token.
 * Every call throws Illuminate\Http\Client\RequestException on a 4xx/5xx answer.
 */
class YoutubeService
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const API_URL = 'https://www.googleapis.com/youtube/v3';

    private const TOKEN_CACHE_KEY = 'youtube.access-token';

    private const CHANNEL_CACHE_KEY = 'youtube.channel';

    private const VIDEOS_CACHE_KEY = 'youtube.recent-videos';

    /** How long the video list used by the admin select stays cached. */
    private const VIDEOS_CACHE_SECONDS = 600;

    private const VIDEOS_LIMIT = 50;

    /** Pages of 100 comments read per video and check, newest first. */
    private const COMMENT_PAGES_LIMIT = 5;

    public function isConfigured(): bool
    {
        return filled(config('services.youtube.client_id'))
            && filled(config('services.youtube.client_secret'))
            && filled(config('services.youtube.refresh_token'));
    }

    /**
     * Short-lived access token (1 hour), renewed from the refresh token.
     *
     * @throws RequestException
     */
    public function accessToken(): string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::asForm()
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->post(self::TOKEN_URL, [
                'client_id' => config('services.youtube.client_id'),
                'client_secret' => config('services.youtube.client_secret'),
                'refresh_token' => config('services.youtube.refresh_token'),
                'grant_type' => 'refresh_token',
            ])
            ->throw();

        $token = (string) $response->json('access_token');
        $expiresIn = (int) $response->json('expires_in', 3600);

        // Renewed 5 minutes early so a call never goes out with an expired token.
        Cache::put(self::TOKEN_CACHE_KEY, $token, max(60, $expiresIn - 300));

        return $token;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(self::API_URL)
            ->withToken($this->accessToken())
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(20);
    }

    /**
     * The channel the refresh token belongs to.
     *
     * @return array{id: string, title: string, thumbnail_url: ?string, uploads_playlist_id: ?string}
     *
     * @throws RequestException
     */
    public function channel(): array
    {
        $cached = Cache::get(self::CHANNEL_CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        $item = $this->client()
            ->get('/channels', ['part' => 'snippet,contentDetails', 'mine' => 'true'])
            ->throw()
            ->json('items.0');

        if (! is_array($item)) {
            throw new \RuntimeException('A conta autorizada não tem canal no YouTube.');
        }

        $channel = [
            'id' => (string) $item['id'],
            'title' => (string) ($item['snippet']['title'] ?? ''),
            'thumbnail_url' => $item['snippet']['thumbnails']['default']['url'] ?? null,
            'uploads_playlist_id' => $item['contentDetails']['relatedPlaylists']['uploads'] ?? null,
        ];

        Cache::put(self::CHANNEL_CACHE_KEY, $channel, now()->addDay());

        return $channel;
    }

    /**
     * Forgets the cached token and channel, so the next call checks the keys again.
     */
    public function forgetConnection(): void
    {
        Cache::forget(self::TOKEN_CACHE_KEY);
        Cache::forget(self::CHANNEL_CACHE_KEY);
        Cache::forget(self::VIDEOS_CACHE_KEY);
    }

    /**
     * Latest uploads of the channel (videos and Shorts), newest first.
     *
     * @return array<int, array{id: string, title: string, thumbnail_url: ?string, published_at: ?string}>
     *
     * @throws RequestException
     */
    public function recentVideos(): array
    {
        return Cache::remember(self::VIDEOS_CACHE_KEY, self::VIDEOS_CACHE_SECONDS, function () {
            $playlistId = $this->channel()['uploads_playlist_id'];

            if (blank($playlistId)) {
                return [];
            }

            $items = $this->client()
                ->get('/playlistItems', [
                    'part' => 'snippet,contentDetails',
                    'playlistId' => $playlistId,
                    'maxResults' => self::VIDEOS_LIMIT,
                ])
                ->throw()
                ->json('items', []);

            return array_values(array_map(fn (array $item) => [
                'id' => (string) ($item['contentDetails']['videoId'] ?? $item['snippet']['resourceId']['videoId'] ?? ''),
                'title' => (string) ($item['snippet']['title'] ?? ''),
                'thumbnail_url' => $item['snippet']['thumbnails']['medium']['url'] ?? $item['snippet']['thumbnails']['default']['url'] ?? null,
                'published_at' => $item['contentDetails']['videoPublishedAt'] ?? $item['snippet']['publishedAt'] ?? null,
            ], $items));
        });
    }

    /**
     * @return array{id: string, title: string, thumbnail_url: ?string, published_at: ?string}|null
     *
     * @throws RequestException
     */
    public function findRecentVideo(string $videoId): ?array
    {
        foreach ($this->recentVideos() as $video) {
            if ($video['id'] === $videoId) {
                return $video;
            }
        }

        return null;
    }

    public function forgetRecentVideos(): void
    {
        Cache::forget(self::VIDEOS_CACHE_KEY);
    }

    /**
     * Top-level comments of a video made after the given moment, newest first.
     * Replies inside threads are not returned, so our own answers never come back.
     *
     * @return array<int, array{id: string, text: string, author_name: ?string, author_channel_id: string, published_at: Carbon}>
     *
     * @throws RequestException
     */
    public function commentsSince(string $videoId, Carbon $since): array
    {
        $comments = [];
        $pageToken = null;

        for ($page = 0; $page < self::COMMENT_PAGES_LIMIT; $page++) {
            $response = $this->client()
                ->get('/commentThreads', array_filter([
                    'part' => 'snippet',
                    'videoId' => $videoId,
                    'order' => 'time',
                    'maxResults' => 100,
                    'textFormat' => 'plainText',
                    'pageToken' => $pageToken,
                ]))
                ->throw();

            foreach ($response->json('items', []) as $thread) {
                $snippet = $thread['snippet']['topLevelComment']['snippet'] ?? [];
                $publishedAt = Carbon::parse($snippet['publishedAt'] ?? 'now');

                // Ordered by time: everything after this one is older still.
                if ($publishedAt->lt($since)) {
                    return $comments;
                }

                $comments[] = [
                    'id' => (string) ($thread['snippet']['topLevelComment']['id'] ?? $thread['id']),
                    'text' => (string) ($snippet['textOriginal'] ?? $snippet['textDisplay'] ?? ''),
                    'author_name' => $snippet['authorDisplayName'] ?? null,
                    'author_channel_id' => (string) ($snippet['authorChannelId']['value'] ?? ''),
                    'published_at' => $publishedAt,
                ];
            }

            $pageToken = $response->json('nextPageToken');

            if (blank($pageToken)) {
                break;
            }
        }

        return $comments;
    }

    /**
     * Newest conversations of the whole channel. YouTube sends at most 5
     * replies with each one; the rest comes from threadReplies().
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws RequestException
     */
    public function channelThreads(): array
    {
        $ownChannelId = $this->channel()['id'];
        $threads = [];
        $pageToken = null;

        for ($page = 0; $page < self::COMMENT_PAGES_LIMIT; $page++) {
            $response = $this->client()
                ->get('/commentThreads', array_filter([
                    'part' => 'snippet,replies',
                    'allThreadsRelatedToChannelId' => $ownChannelId,
                    'order' => 'time',
                    'maxResults' => 100,
                    'textFormat' => 'plainText',
                    'pageToken' => $pageToken,
                ]))
                ->throw();

            foreach ($response->json('items', []) as $item) {
                $videoId = (string) ($item['snippet']['videoId'] ?? '');

                // Comments on the channel page itself belong to no video.
                if ($videoId === '') {
                    continue;
                }

                $replies = $item['replies']['comments'] ?? [];
                $replyCount = (int) ($item['snippet']['totalReplyCount'] ?? count($replies));

                $threads[] = [
                    ...$this->message($item['snippet']['topLevelComment'], $ownChannelId),
                    'media_id' => $videoId,
                    'replies' => array_map(fn (array $reply) => $this->message($reply, $ownChannelId), $replies),
                    'reply_count' => $replyCount,
                    'has_all_replies' => count($replies) >= $replyCount,
                ];
            }

            $pageToken = $response->json('nextPageToken');

            if (blank($pageToken)) {
                break;
            }
        }

        return $threads;
    }

    /**
     * Every reply of a conversation.
     *
     * @return array<int, array{id: string, author_name: ?string, is_own: bool, text: string, published_at: Carbon}>
     *
     * @throws RequestException
     */
    public function threadReplies(string $commentId): array
    {
        $ownChannelId = $this->channel()['id'];
        $replies = [];
        $pageToken = null;

        do {
            $response = $this->client()
                ->get('/comments', array_filter([
                    'part' => 'snippet',
                    'parentId' => $commentId,
                    'maxResults' => 100,
                    'textFormat' => 'plainText',
                    'pageToken' => $pageToken,
                ]))
                ->throw();

            foreach ($response->json('items', []) as $item) {
                $replies[] = $this->message($item, $ownChannelId);
            }

            $pageToken = $response->json('nextPageToken');
        } while (filled($pageToken));

        return $replies;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{id: string, author_name: ?string, is_own: bool, text: string, published_at: Carbon}
     */
    private function message(array $item, string $ownChannelId): array
    {
        $snippet = $item['snippet'] ?? [];

        return [
            'id' => (string) $item['id'],
            'author_name' => $snippet['authorDisplayName'] ?? null,
            'is_own' => ($snippet['authorChannelId']['value'] ?? null) === $ownChannelId,
            'text' => (string) ($snippet['textOriginal'] ?? $snippet['textDisplay'] ?? ''),
            'published_at' => Carbon::parse($snippet['publishedAt'] ?? 'now')->setTimezone(config('app.timezone')),
        ];
    }

    /**
     * Title and thumbnail of any video, recent or not.
     *
     * @param  array<int, string>  $videoIds
     * @return array<string, array{title: string, thumbnail_url: ?string}>
     *
     * @throws RequestException
     */
    public function videoDetails(array $videoIds): array
    {
        $details = [];

        // The API takes up to 50 ids per call.
        foreach (array_chunk(array_values(array_unique($videoIds)), 50) as $chunk) {
            $items = $this->client()
                ->get('/videos', ['part' => 'snippet', 'id' => implode(',', $chunk), 'maxResults' => 50])
                ->throw()
                ->json('items', []);

            foreach ($items as $item) {
                $details[(string) $item['id']] = [
                    'title' => (string) ($item['snippet']['title'] ?? ''),
                    'thumbnail_url' => $item['snippet']['thumbnails']['medium']['url'] ?? $item['snippet']['thumbnails']['default']['url'] ?? null,
                ];
            }
        }

        return $details;
    }

    /**
     * Public reply under a top-level comment.
     *
     * @return array{id?: string}
     *
     * @throws RequestException
     */
    public function replyToComment(string $commentId, string $text): array
    {
        return $this->client()
            ->withQueryParameters(['part' => 'snippet'])
            ->post('/comments', [
                'snippet' => [
                    'parentId' => $commentId,
                    'textOriginal' => $text,
                ],
            ])
            ->throw()
            ->json();
    }

    /**
     * Readable message of a Google API error, kept in the reply history.
     */
    public static function errorMessage(RequestException $exception): string
    {
        $error = $exception->response->json('error');

        if (is_array($error) && filled($error['message'] ?? null)) {
            $reason = $error['errors'][0]['reason'] ?? null;

            return trim(($reason ? $reason.': ' : '').$error['message']);
        }

        // The token endpoint answers {"error": "invalid_grant", "error_description": "..."}.
        if (is_string($error) && $error !== '') {
            return trim($error.' '.$exception->response->json('error_description', ''));
        }

        return 'HTTP '.$exception->response->status();
    }
}
