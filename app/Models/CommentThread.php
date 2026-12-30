<?php

namespace App\Models;

use App\Enums\CommentPlatform;
use App\Enums\CommentThreadStatus;
use App\Enums\InstagramRunStatus;
use App\Support\PraiseDetector;
use Database\Factories\CommentThreadFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conversation under a post: a top-level comment and its replies. Both
 * platforms have a single level of replies, so answers always go to the
 * top-level comment.
 */
class CommentThread extends Model
{
    /** @use HasFactory<CommentThreadFactory> */
    use HasFactory;

    protected $fillable = [
        'comment_media_id',
        'platform',
        'external_id',
        'reply_count',
        'status',
        'last_message_id',
        'last_message_author',
        'last_message_text',
        'last_message_is_own',
        'last_message_at',
        'is_praise',
        'closed_message_id',
    ];

    protected $casts = [
        'platform' => CommentPlatform::class,
        'reply_count' => 'integer',
        'status' => CommentThreadStatus::class,
        'last_message_is_own' => 'boolean',
        'last_message_at' => 'datetime',
        'is_praise' => 'boolean',
    ];

    protected $attributes = [
        'status' => 'pending',
        'reply_count' => 0,
        'last_message_is_own' => false,
        'is_praise' => false,
    ];

    // ─── Relationships ──────────────────────────────────────────────

    public function media(): BelongsTo
    {
        return $this->belongsTo(CommentMedia::class, 'comment_media_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(CommentMessage::class)->orderBy('published_at')->orderBy('id');
    }

    // ─── Turn control ───────────────────────────────────────────────

    /**
     * Works out whose turn it is from the newest message.
     */
    public function refreshStatus(): void
    {
        $last = $this->messages()->reorder()->orderByDesc('published_at')->orderByDesc('id')->first();

        if ($last === null) {
            return;
        }

        $this->fill([
            'last_message_id' => $last->external_id,
            'last_message_author' => $last->author_name,
            'last_message_text' => $last->text,
            'last_message_is_own' => $last->is_own,
            'last_message_at' => $last->published_at,
            'is_praise' => ! $last->is_own && PraiseDetector::matches($last->text),
            'status' => match (true) {
                $last->is_own, $this->wasAnsweredByDirect($last->external_id) => CommentThreadStatus::Answered,
                $this->closed_message_id === $last->external_id => CommentThreadStatus::Closed,
                default => CommentThreadStatus::Pending,
            },
        ])->save();
    }

    public function close(): void
    {
        $this->update([
            'status' => CommentThreadStatus::Closed,
            'closed_message_id' => $this->last_message_id,
        ]);
    }

    /**
     * An automation may answer only in the Direct, leaving nothing under the comment.
     */
    private function wasAnsweredByDirect(string $commentId): bool
    {
        return $this->platform === CommentPlatform::Instagram
            && InstagramAutomationRun::query()
                ->where('comment_id', $commentId)
                ->where('status', InstagramRunStatus::Sent)
                ->exists();
    }

    // ─── Presentation ───────────────────────────────────────────────

    /**
     * Handle of the last person who wrote, to be mentioned in the answer.
     */
    public function mention(): string
    {
        $name = $this->last_message_is_own
            ? $this->messages()->reorder()->where('is_own', false)->orderByDesc('published_at')->orderByDesc('id')->value('author_name')
            : $this->last_message_author;

        return filled($name) ? '@'.ltrim((string) $name, '@') : '';
    }

    /**
     * Opens the comment on the platform; YouTube can highlight it, Instagram only opens the post.
     */
    public function externalUrl(): ?string
    {
        return $this->platform === CommentPlatform::Youtube
            ? 'https://www.youtube.com/watch?v='.$this->media->external_id.'&lc='.$this->external_id
            : $this->media->permalink;
    }
}
