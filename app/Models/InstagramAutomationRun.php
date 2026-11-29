<?php

namespace App\Models;

use App\Enums\InstagramRunStatus;
use Database\Factories\InstagramAutomationRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One comment that matched an automation, and what was sent back.
 */
class InstagramAutomationRun extends Model
{
    /** @use HasFactory<InstagramAutomationRunFactory> */
    use HasFactory;

    protected $fillable = [
        'instagram_automation_id',
        'status',
        'comment_id',
        'media_id',
        'commenter_id',
        'commenter_username',
        'comment_text',
        'link_token',
        'dm_sent_at',
        'public_reply_sent_at',
        'clicked_at',
        'error',
    ];

    protected $casts = [
        'status' => InstagramRunStatus::class,
        'dm_sent_at' => 'datetime',
        'public_reply_sent_at' => 'datetime',
        'clicked_at' => 'datetime',
    ];

    // ─── Relationships ──────────────────────────────────────────────

    public function automation(): BelongsTo
    {
        return $this->belongsTo(InstagramAutomation::class, 'instagram_automation_id');
    }

    // ─── Helpers ────────────────────────────────────────────────────

    public function commenterProfileUrl(): ?string
    {
        return filled($this->commenter_username)
            ? 'https://www.instagram.com/'.$this->commenter_username.'/'
            : null;
    }
}
