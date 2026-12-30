<?php

namespace App\Models;

use App\Enums\MailingDeliveryStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An e-mail notice. With products, it goes to who bought them; without any,
 * to every customer. It can be edited until the sending is confirmed.
 */
class Mailing extends Model
{
    use HasFactory;

    protected $fillable = [
        'subject',
        'body',
        'button_label',
        'button_url',
        'is_essential',
        'include_trials',
    ];

    protected $casts = [
        'is_essential' => 'boolean',
        'include_trials' => 'boolean',
        'dispatched_at' => 'datetime',
        'paused_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function products(): BelongsToMany
    {
        // A product taken off the store still has buyers to tell.
        return $this->belongsToMany(Product::class)->withTrashed();
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(MailingDelivery::class);
    }

    /**
     * Confirmed, not paused and with someone left to write to.
     */
    public function scopeSending(Builder $query): Builder
    {
        return $query->whereNotNull('dispatched_at')->whereNull('paused_at')->whereNull('completed_at');
    }

    public function isDraft(): bool
    {
        return $this->dispatched_at === null;
    }

    public function isPaused(): bool
    {
        return $this->paused_at !== null && $this->completed_at === null;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isDraft() => 'Rascunho',
            $this->completed_at !== null => 'Concluído',
            $this->isPaused() => 'Pausado',
            default => 'Enviando',
        };
    }

    public function statusColor(): string
    {
        return match (true) {
            $this->isDraft() => 'gray',
            $this->completed_at !== null => 'success',
            $this->isPaused() => 'warning',
            default => 'info',
        };
    }

    /**
     * Marks the mailing as done once nobody is waiting for it.
     */
    public function completeIfDone(): void
    {
        static::query()
            ->whereKey($this->id)
            ->whereNotNull('dispatched_at')
            ->whereNull('completed_at')
            ->whereDoesntHave('deliveries', fn (Builder $query) => $query->whereIn('status', [
                MailingDeliveryStatus::Pending,
                MailingDeliveryStatus::Sending,
            ]))
            ->update(['completed_at' => now(), 'paused_at' => null, 'last_error' => null]);
    }
}
