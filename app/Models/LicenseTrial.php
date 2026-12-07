<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Free trial of a spreadsheet on one computer.
 */
class LicenseTrial extends Model
{
    protected $fillable = [
        'product_id',
        'machine_hash',
        'machine_name',
        'email',
        'app_version',
        'terms_version',
        'terms_accepted_at',
        'started_at',
        'expires_at',
        'last_seen_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'expires_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'terms_accepted_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }

    public function isRunning(): bool
    {
        return $this->expires_at->isFuture();
    }

    /**
     * Whether this e-mail bought the product after (or while) trying it.
     */
    public function hasConverted(): bool
    {
        return Purchase::query()
            ->paid()
            ->where('product_id', $this->product_id)
            ->whereHas('user', fn (Builder $query) => $query->where('email', $this->email))
            ->exists();
    }
}
