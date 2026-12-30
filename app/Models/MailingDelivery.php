<?php

namespace App\Models;

use App\Enums\MailingDeliveryStatus;
use App\Enums\MailingOrigin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One mailing for one person.
 */
class MailingDelivery extends Model
{
    protected $fillable = [
        'mailing_id',
        'user_id',
        'email',
        'name',
        'origin',
        'token',
        'status',
        'attempts',
        'attempted_at',
        'finished_at',
        'detail',
    ];

    protected $hidden = [
        'token',
    ];

    protected $casts = [
        'origin' => MailingOrigin::class,
        'status' => MailingDeliveryStatus::class,
        'attempts' => 'integer',
        'attempted_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function mailing(): BelongsTo
    {
        return $this->belongsTo(Mailing::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
