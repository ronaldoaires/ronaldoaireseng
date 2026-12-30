<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One comment inside a thread, written by the owner or by anyone else.
 */
class CommentMessage extends Model
{
    protected $fillable = [
        'external_id',
        'author_name',
        'is_own',
        'text',
        'published_at',
    ];

    protected $casts = [
        'is_own' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function thread(): BelongsTo
    {
        return $this->belongsTo(CommentThread::class, 'comment_thread_id');
    }
}
