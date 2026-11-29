<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper over the Instagram Graph API (Facebook Login flavour, no SDK).
 * Every write call throws Illuminate\Http\Client\RequestException on a 4xx/5xx answer.
 */
class InstagramService
{
    /** How long the post list used by the admin select stays cached. */
    private const MEDIA_CACHE_SECONDS = 600;

    private const MEDIA_CACHE_KEY = 'instagram.recent-media';

    private const MEDIA_LIMIT = 50;

    public function isConfigured(): bool
    {
        return filled(config('services.instagram.account_id'))
            && filled(config('services.instagram.access_token'));
    }

    public function accountId(): string
    {
        return (string) config('services.instagram.account_id');
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl('https://graph.facebook.com/'.config('services.instagram.graph_version'))
            ->withToken((string) config('services.instagram.access_token'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    /**
     * Latest posts and reels of the account, newest first.
     *
     * @return array<int, array{id: string, caption: ?string, media_type: ?string, media_product_type: ?string, thumbnail_url: ?string, media_url: ?string, permalink: ?string, timestamp: ?string}>
     */
    public function recentMedia(): array
    {
        return Cache::remember(self::MEDIA_CACHE_KEY, self::MEDIA_CACHE_SECONDS, function () {
            $items = $this->client()
                ->get('/'.$this->accountId().'/media', [
                    'fields' => 'id,caption,media_type,media_product_type,thumbnail_url,media_url,permalink,timestamp',
                    'limit' => self::MEDIA_LIMIT,
                ])
                ->throw()
                ->json('data', []);

            return array_map(fn (array $item) => [
                'id' => (string) $item['id'],
                'caption' => $item['caption'] ?? null,
                'media_type' => $item['media_type'] ?? null,
                'media_product_type' => $item['media_product_type'] ?? null,
                // Videos and reels only have a thumbnail; images only have media_url.
                'thumbnail_url' => $item['thumbnail_url'] ?? $item['media_url'] ?? null,
                'media_url' => $item['media_url'] ?? null,
                'permalink' => $item['permalink'] ?? null,
                'timestamp' => $item['timestamp'] ?? null,
            ], $items);
        });
    }

    /**
     * @return array{id: string, caption: ?string, thumbnail_url: ?string, permalink: ?string}|null
     */
    public function findRecentMedia(string $mediaId): ?array
    {
        foreach ($this->recentMedia() as $media) {
            if ($media['id'] === $mediaId) {
                return $media;
            }
        }

        return null;
    }

    public function forgetRecentMedia(): void
    {
        Cache::forget(self::MEDIA_CACHE_KEY);
    }

    /**
     * Private reply: a direct message to the person who wrote the comment.
     * Instagram accepts only one per comment, up to 7 days after it was made.
     *
     * @return array{recipient_id?: string, message_id?: string}
     *
     * @throws RequestException
     */
    public function sendPrivateReply(string $commentId, string $text): array
    {
        return $this->client()
            ->post('/'.$this->accountId().'/messages', [
                'recipient' => ['comment_id' => $commentId],
                'message' => ['text' => $text],
            ])
            ->throw()
            ->json();
    }

    /**
     * Private reply with the link in a button: links pasted in the text of
     * automated messages are not clickable on Instagram.
     *
     * @return array{recipient_id?: string, message_id?: string}
     *
     * @throws RequestException
     */
    public function sendPrivateButtonReply(string $commentId, string $text, string $buttonTitle, string $url): array
    {
        return $this->client()
            ->post('/'.$this->accountId().'/messages', [
                'recipient' => ['comment_id' => $commentId],
                'message' => [
                    'attachment' => [
                        'type' => 'template',
                        'payload' => [
                            'template_type' => 'button',
                            'text' => $text,
                            'buttons' => [[
                                'type' => 'web_url',
                                'url' => $url,
                                'title' => $buttonTitle,
                            ]],
                        ],
                    ],
                ],
            ])
            ->throw()
            ->json();
    }

    /**
     * Public answer under the comment, shown on the post.
     *
     * @return array{id?: string}
     *
     * @throws RequestException
     */
    public function replyToComment(string $commentId, string $text): array
    {
        return $this->client()
            ->post('/'.$commentId.'/replies', ['message' => $text])
            ->throw()
            ->json();
    }

    /**
     * Readable message of a Graph API error, kept in the dispatch history.
     */
    public static function errorMessage(RequestException $exception): string
    {
        $error = $exception->response->json('error');

        if (is_array($error) && filled($error['message'] ?? null)) {
            return trim(($error['code'] ?? '').' '.$error['message']);
        }

        return 'HTTP '.$exception->response->status();
    }

    /**
     * Webhooks are signed with the app secret (X-Hub-Signature-256 header).
     */
    public function hasValidSignature(Request $request): bool
    {
        $secret = (string) config('services.instagram.app_secret');
        $signature = (string) $request->header('X-Hub-Signature-256');

        if ($secret === '' || ! str_starts_with($signature, 'sha256=')) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $signature);
    }
}
