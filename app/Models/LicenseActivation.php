<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One computer a spreadsheet license key is active on.
 */
class LicenseActivation extends Model
{
    protected $fillable = [
        'purchase_id',
        'machine_hash',
        'machine_name',
        'app_version',
        'terms_version',
        'terms_accepted_at',
        'activated_at',
        'last_seen_at',
        'released_at',
    ];

    protected $casts = [
        'activated_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'terms_accepted_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * Activations that still hold one of the key's seats.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('released_at');
    }

    public function isActive(): bool
    {
        return $this->released_at === null;
    }

    /**
     * Name the buyer recognizes in "Minha conta".
     */
    public function displayName(): string
    {
        return $this->machine_name ?: 'Computador sem nome';
    }
}
