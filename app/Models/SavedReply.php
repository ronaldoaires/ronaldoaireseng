<?php

namespace App\Models;

use App\Enums\SavedReplyKind;
use Database\Factories\SavedReplyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Text reused in the comment inbox.
 */
class SavedReply extends Model
{
    /** @use HasFactory<SavedReplyFactory> */
    use HasFactory;

    /** Placeholder replaced by the person's handle. */
    public const USERNAME_PLACEHOLDER = '{usuario}';

    protected $fillable = [
        'kind',
        'title',
        'text',
        'sort_order',
    ];

    protected $casts = [
        'kind' => SavedReplyKind::class,
        'sort_order' => 'integer',
    ];

    protected $attributes = [
        'sort_order' => 0,
    ];

    public function scopeOfKind(Builder $query, SavedReplyKind $kind): Builder
    {
        return $query->where('kind', $kind)->orderBy('sort_order')->orderBy('id');
    }

    public function mentionsUser(): bool
    {
        return str_contains($this->text, self::USERNAME_PLACEHOLDER);
    }

    public function render(string $mention): string
    {
        $text = str_replace(self::USERNAME_PLACEHOLDER, $mention, $this->text);

        // Closes the gaps left by a missing name ("Valeu, !" → "Valeu!").
        if ($mention === '') {
            $text = preg_replace(['/[ \t]{2,}/', '/[ \t]*,[ \t]*([.!?])/', '/^[ \t]*,[ \t]*/'], [' ', '$1', ''], $text);
        }

        return trim($text);
    }
}
