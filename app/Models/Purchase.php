<?php

namespace App\Models;

use App\Enums\ProductType;
use App\Services\LicenseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Purchase extends Model
{
    public const SOURCE_CHECKOUT = 'checkout';

    public const SOURCE_MANUAL = 'manual';

    /** The order link delivers the files for this many days after the payment. */
    public const LINK_DAYS = 30;

    /** Downloads allowed through the order link (an account library has no limit). */
    public const LINK_DOWNLOADS = 10;

    protected $fillable = [
        'user_id',
        'product_id',
        'amount',
        'licensed_name',
        'payer_cpf',
        'payer_phone',
        'status',
        'source',
        'payment_id',
        'payment_url',
        'payment_method',
        'pix_qr_code',
        'pix_qr_image',
        'pix_expires_at',
        'paid_at',
        'download_count',
        'notes',
        'last_chapter_id',
        'last_read_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'last_read_at' => 'datetime',
        'pix_expires_at' => 'datetime',
        'download_count' => 'integer',
        'payer_cpf' => 'encrypted',
    ];

    protected $hidden = [
        'payer_cpf',
        'pix_qr_image',
    ];

    protected static function booted(): void
    {
        // Public order code: it goes in the order page URL instead of the id.
        static::creating(function (Purchase $purchase) {
            $purchase->uuid ??= (string) Str::uuid();
        });

        // A paid spreadsheet gets its license key, however it was paid or granted.
        // The key stays after a refund: the license API answers "revoked" instead.
        static::saving(function (Purchase $purchase) {
            if ($purchase->license_key === null && $purchase->isPaid() && $purchase->needsLicenseKey()) {
                $purchase->license_key = LicenseService::newKey();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        // A product taken off the store stays in the buyer's library.
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function licenseActivations(): HasMany
    {
        return $this->hasMany(LicenseActivation::class);
    }

    /**
     * Spreadsheets run only after the workbook is activated with a key.
     */
    public function needsLicenseKey(): bool
    {
        return $this->product?->type === ProductType::Spreadsheet;
    }

    public function lastChapter(): BelongsTo
    {
        return $this->belongsTo(ProductChapter::class, 'last_chapter_id');
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', 'paid')->whereNotNull('paid_at');
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid' && $this->paid_at !== null;
    }

    public function linkExpiresAt(): ?Carbon
    {
        return $this->paid_at?->copy()->addDays(self::LINK_DAYS);
    }

    public function linkDownloadsLeft(): int
    {
        return max(0, self::LINK_DOWNLOADS - (int) $this->download_count);
    }

    /**
     * Whether the order link still delivers the files.
     */
    public function linkIsUsable(): bool
    {
        return $this->isPaid()
            && $this->linkExpiresAt()->isFuture()
            && $this->linkDownloadsLeft() > 0;
    }

    /**
     * Spends one download of the order link. Atomic, so two clicks at the
     * same time cannot go past the limit.
     */
    public function consumeLinkDownload(): bool
    {
        $consumed = static::query()
            ->whereKey($this->id)
            ->where('download_count', '<', self::LINK_DOWNLOADS)
            ->increment('download_count');

        if ($consumed) {
            $this->download_count++;
        }

        return $consumed > 0;
    }

    /**
     * Pending Pix whose QR Code can still be paid.
     */
    public function hasActivePix(): bool
    {
        return $this->status === 'pending'
            && filled($this->pix_qr_code)
            && $this->pix_expires_at?->isFuture() === true;
    }

    /**
     * Drops the QR Code of an earlier Pix attempt.
     *
     * @return array<string, null>
     */
    public static function withoutPix(): array
    {
        return ['pix_qr_code' => null, 'pix_qr_image' => null, 'pix_expires_at' => null];
    }

    public function isManual(): bool
    {
        return $this->source === self::SOURCE_MANUAL;
    }

    public static function statusOptions(): array
    {
        return [
            'paid' => 'Pago',
            'pending' => 'Pendente',
            'refunded' => 'Estornado',
            'failed' => 'Falhou',
            'cancelled' => 'Cancelado',
        ];
    }

    public function statusLabel(): string
    {
        return self::statusOptions()[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Tone of the status badge in the account area (see x-ui.badge).
     */
    public function statusTone(): string
    {
        return match ($this->status) {
            'paid' => 'success',
            'pending' => 'warning',
            'refunded' => 'info',
            'failed' => 'danger',
            default => 'neutral',
        };
    }

    public function paymentMethodLabel(): string
    {
        if ($this->isManual()) {
            return 'Liberado pelo autor';
        }

        return match ($this->payment_method) {
            'credit_card' => 'Cartão de crédito',
            'debit_card' => 'Cartão de débito',
            'pix' => 'Pix',
            default => $this->payment_method ?? '—',
        };
    }
}
