<?php

namespace App\Models;

use App\Enums\InstagramMatchType;
use App\Enums\InstagramRunStatus;
use Database\Factories\InstagramAutomationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * "Comment a keyword, get a DM" rule for the owner's Instagram account.
 *
 * @property array<int, string> $keywords
 * @property array<int, string>|null $public_replies
 */
class InstagramAutomation extends Model
{
    /** @use HasFactory<InstagramAutomationFactory> */
    use HasFactory;

    /** Placeholder replaced by the commenter's @username in every text. */
    public const USERNAME_PLACEHOLDER = '{usuario}';

    /** Button text used when the automation does not set one (Instagram allows 20 characters). */
    public const DEFAULT_LINK_BUTTON_LABEL = 'Acessar o link';

    protected $fillable = [
        'name',
        'is_active',
        'media_id',
        'media_caption',
        'media_thumbnail_url',
        'media_permalink',
        'keywords',
        'match_type',
        'dm_message',
        'link_url',
        'link_button_label',
        'reply_publicly',
        'public_replies',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'keywords' => 'array',
        'match_type' => InstagramMatchType::class,
        'reply_publicly' => 'boolean',
        'public_replies' => 'array',
        'click_count' => 'integer',
    ];

    protected $attributes = [
        'is_active' => true,
        'match_type' => 'contains',
        'reply_publicly' => false,
        'click_count' => 0,
    ];

    // ─── Relationships ──────────────────────────────────────────────

    public function runs(): HasMany
    {
        return $this->hasMany(InstagramAutomationRun::class);
    }

    public function sentRuns(): HasMany
    {
        return $this->runs()->where('status', InstagramRunStatus::Sent);
    }

    // ─── Matching ───────────────────────────────────────────────────

    /**
     * Whether a comment triggers this rule. Case, accents and punctuation
     * are ignored, so "LINK!" and "línk" both match "link".
     */
    public function matchesComment(string $comment): bool
    {
        $normalizedComment = self::normalize($comment);

        if ($normalizedComment === '') {
            return false;
        }

        foreach ($this->keywords ?? [] as $keyword) {
            $normalizedKeyword = self::normalize($keyword);

            if ($normalizedKeyword === '') {
                continue;
            }

            $isMatch = $this->match_type === InstagramMatchType::Exact
                ? $normalizedComment === $normalizedKeyword
                // Whole words only: "link" must not fire on "linkedin".
                : str_contains(" {$normalizedComment} ", " {$normalizedKeyword} ");

            if ($isMatch) {
                return true;
            }
        }

        return false;
    }

    public static function normalize(string $text): string
    {
        return Str::of($text)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->squish()
            ->toString();
    }

    // ─── Message building ───────────────────────────────────────────

    public function hasLink(): bool
    {
        return filled($this->link_url);
    }

    /**
     * Message text without the link: with a link, it goes in a button below it.
     */
    public function directMessageBody(?string $username): string
    {
        return $this->replaceUsername((string) $this->dm_message, $username);
    }

    public function linkButtonLabel(): string
    {
        return filled($this->link_button_label) ? $this->link_button_label : self::DEFAULT_LINK_BUTTON_LABEL;
    }

    /**
     * The short link of the site that counts the click, or the destination
     * itself when there is no run yet (admin preview).
     */
    public function trackedLinkUrl(?string $linkToken): ?string
    {
        if (! $this->hasLink()) {
            return null;
        }

        return $linkToken !== null ? route('instagram.link', ['token' => $linkToken]) : $this->link_url;
    }

    /**
     * Plain-text version with the link on its own line, used when Instagram
     * refuses the button message.
     */
    public function directMessageText(?string $username, ?string $linkToken): string
    {
        $text = $this->directMessageBody($username);

        if ($this->hasLink()) {
            $text = rtrim($text)."\n\n".$this->trackedLinkUrl($linkToken);
        }

        return $text;
    }

    /**
     * One of the public reply variations, picked at random so Instagram
     * does not see the same text over and over.
     */
    public function randomPublicReply(?string $username): ?string
    {
        $replies = array_values(array_filter(
            $this->public_replies ?? [],
            fn ($reply) => is_string($reply) && filled($reply),
        ));

        if (! $this->reply_publicly || $replies === []) {
            return null;
        }

        return $this->replaceUsername(Arr::random($replies), $username);
    }

    private function replaceUsername(string $text, ?string $username): string
    {
        $handle = filled($username) ? '@'.ltrim((string) $username, '@') : '';

        $text = str_replace(self::USERNAME_PLACEHOLDER, $handle, $text);

        // Line breaks are kept; only the gaps left by a missing username go ("Oi , tudo" → "Oi, tudo").
        $text = preg_replace('/[ \t]{2,}/', ' ', $text);

        return trim(preg_replace('/[ \t]+([,.!?;:])/', '$1', $text));
    }

    // ─── Scopes ─────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Active rules that watch a given post: the ones made for that post
     * come first, then the "any post" ones.
     */
    public function scopeWatching(Builder $query, string $mediaId): Builder
    {
        return $query->active()
            ->where(fn (Builder $query) => $query->where('media_id', $mediaId)->orWhereNull('media_id'))
            ->orderByRaw('media_id is null')
            ->orderBy('id');
    }
}
