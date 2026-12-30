<?php

namespace App\Models;

use App\Enums\YoutubeMatchType;
use App\Enums\YoutubeRunStatus;
use Database\Factories\YoutubeAutomationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * "Comment a keyword, get a public reply with the link" rule for one video
 * of the owner's YouTube channel. YouTube has no private messages, so the
 * answer is always a public reply under the comment.
 *
 * @property array<int, string> $keywords
 * @property array<int, string> $replies
 */
class YoutubeAutomation extends Model
{
    /** @use HasFactory<YoutubeAutomationFactory> */
    use HasFactory;

    /** Placeholder replaced by the commenter's channel name. */
    public const USERNAME_PLACEHOLDER = '{usuario}';

    /** Placeholder replaced by the tracked link; added at the end when a reply has none. */
    public const LINK_PLACEHOLDER = '{link}';

    /** Text placed after the short link when the automation does not set one. */
    public const DEFAULT_LINK_HINT = '(copie e cole no navegador ou veja no meu perfil)';

    public const LINK_SLUG_MAX_LENGTH = 40;

    protected $fillable = [
        'name',
        'is_active',
        'video_id',
        'video_title',
        'video_thumbnail_url',
        'keywords',
        'match_type',
        'link_url',
        'link_slug',
        'link_hint',
        'replies',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'keywords' => 'array',
        'match_type' => YoutubeMatchType::class,
        'replies' => 'array',
        'replies_since' => 'datetime',
        'click_count' => 'integer',
    ];

    protected $attributes = [
        'is_active' => true,
        'match_type' => 'contains',
        'click_count' => 0,
    ];

    protected static function booted(): void
    {
        // Only comments made after the rule is switched on get an answer.
        static::saving(function (YoutubeAutomation $automation) {
            if ($automation->is_active && ($automation->isDirty('is_active') || $automation->replies_since === null)) {
                $automation->replies_since = now();
            }
        });
    }

    // ─── Relationships ──────────────────────────────────────────────

    public function runs(): HasMany
    {
        return $this->hasMany(YoutubeAutomationRun::class);
    }

    public function sentRuns(): HasMany
    {
        return $this->runs()->where('status', YoutubeRunStatus::Sent);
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

            $isMatch = $this->match_type === YoutubeMatchType::Exact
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

    // ─── Reply building ─────────────────────────────────────────────

    public function hasLink(): bool
    {
        return filled($this->link_url);
    }

    public function hasShortLink(): bool
    {
        return $this->hasLink() && filled($this->link_slug);
    }

    /**
     * Typeable link without "https://" (Shorts comments are not clickable),
     * e.g. "ronaldoaires.eng.br/y/sapata".
     */
    public function shortLinkText(): ?string
    {
        if (! $this->hasShortLink()) {
            return null;
        }

        return preg_replace('#^https?://(www\.)?#', '', route('youtube.link', ['token' => $this->link_slug]));
    }

    public function linkHint(): string
    {
        return filled($this->link_hint) ? $this->link_hint : self::DEFAULT_LINK_HINT;
    }

    /**
     * The link that goes in the reply: the short link plus its hint when a
     * slug is set, otherwise the per-person tracked link (or the destination
     * itself when there is no run yet, in the admin preview).
     */
    public function trackedLinkUrl(?string $linkToken): ?string
    {
        if (! $this->hasLink()) {
            return null;
        }

        if ($this->hasShortLink()) {
            return $this->shortLinkText().' '.$this->linkHint();
        }

        return $linkToken !== null ? route('youtube.link', ['token' => $linkToken]) : $this->link_url;
    }

    /**
     * @return array<int, string>
     */
    public function replyTemplates(): array
    {
        return array_values(array_filter(
            $this->replies ?? [],
            fn ($reply) => is_string($reply) && filled($reply),
        ));
    }

    /**
     * One of the reply variations, picked at random so YouTube does not see
     * the same text over and over and hold the replies as spam.
     */
    public function randomReply(?string $authorName, ?string $linkToken): ?string
    {
        $templates = $this->replyTemplates();

        if ($templates === []) {
            return null;
        }

        return $this->renderReply(Arr::random($templates), $authorName, $linkToken);
    }

    public function renderReply(string $template, ?string $authorName, ?string $linkToken): string
    {
        $text = str_replace(self::USERNAME_PLACEHOLDER, trim((string) $authorName), $template);
        $link = (string) $this->trackedLinkUrl($linkToken);

        if ($link !== '' && ! str_contains($text, self::LINK_PLACEHOLDER)) {
            $text = rtrim($text)."\n".self::LINK_PLACEHOLDER;
        }

        $text = str_replace(self::LINK_PLACEHOLDER, $link, $text);

        // Line breaks are kept; only the gaps left by an empty placeholder go ("Oi , tudo" → "Oi, tudo").
        $text = preg_replace('/[ \t]{2,}/', ' ', $text);

        $text = preg_replace('/[ \t]+([,.!?;:])/', '$1', $text);

        // A comma left before the end of a sentence goes too ("Aqui está, !" → "Aqui está!").
        return trim(preg_replace('/,[ \t]*([.!?])/', '$1', $text));
    }

    // ─── Scopes ─────────────────────────────────────────────────────

    public static function normalizeSlug(?string $slug): ?string
    {
        $slug = Str::slug((string) $slug);

        return $slug !== '' ? $slug : null;
    }

    /**
     * Next free short link for a copy of this rule ("sapata" → "sapata-2"),
     * since each short link belongs to a single automation.
     */
    public function nextLinkSlug(): ?string
    {
        if (! $this->hasShortLink()) {
            return null;
        }

        $base = preg_replace('/-\d+$/', '', $this->link_slug);
        $number = 2;

        do {
            $suffix = '-'.$number++;
            $slug = substr($base, 0, self::LINK_SLUG_MAX_LENGTH - strlen($suffix)).$suffix;
        } while (self::query()->where('link_slug', $slug)->exists());

        return $slug;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
