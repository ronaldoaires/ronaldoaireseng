<?php

namespace App\Models;

use App\Enums\CommentPlatform;
use Database\Factories\CommentMediaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Instagram post or YouTube video that received comments.
 */
class CommentMedia extends Model
{
    /** @use HasFactory<CommentMediaFactory> */
    use HasFactory;

    protected $table = 'comment_media';

    protected $fillable = [
        'platform',
        'external_id',
        'title',
        'thumbnail_url',
        'permalink',
        'comments_count',
    ];

    protected $casts = [
        'platform' => CommentPlatform::class,
        'comments_count' => 'integer',
    ];

    public function threads(): HasMany
    {
        return $this->hasMany(CommentThread::class);
    }
}
