<?php

namespace App\Models;

use App\Enums\YoutubeRunStatus;
use Database\Factories\YoutubeAutomationRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One YouTube comment that matched an automation, and the reply posted under it.
 */
class YoutubeAutomationRun extends Model
{
    /** @use HasFactory<YoutubeAutomationRunFactory> */
    use HasFactory;

    protected $fillable = [
        'youtube_automation_id',
        'status',
        'comment_id',
        'video_id',
        'author_channel_id',
        'author_name',
        'comment_text',
        'link_token',
        'reply_text',
        'reply_id',
        'replied_at',
        'clicked_at',
        'error',
    ];

    protected $casts = [
        'status' => YoutubeRunStatus::class,
        'replied_at' => 'datetime',
        'clicked_at' => 'datetime',
    ];

    // ─── Relationships ──────────────────────────────────────────────

    public function automation(): BelongsTo
    {
        return $this->belongsTo(YoutubeAutomation::class, 'youtube_automation_id');
    }

    // ─── Helpers ────────────────────────────────────────────────────

    /**
     * Opens the video with the comment highlighted at the top.
     */
    public function commentUrl(): string
    {
        return 'https://www.youtube.com/watch?v='.$this->video_id.'&lc='.$this->comment_id;
    }

    public function authorChannelUrl(): ?string
    {
        return filled($this->author_channel_id)
            ? 'https://www.youtube.com/channel/'.$this->author_channel_id
            : null;
    }
}
