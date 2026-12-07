<?php

namespace App\Models;

use App\Enums\ProductType;
use App\Services\ImageService;
use App\Traits\CleansRichContentImages;
use App\Traits\HasPublicImages;
use App\Traits\TracksViews;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use CleansRichContentImages;
    use HasPublicImages;
    use SoftDeletes;
    use TracksViews;

    protected $fillable = [
        'type',
        'title',
        'slug',
        'subtitle',
        'summary',
        'body',
        'cover_path',
        'sales_video_url',
        'preview_pdf_path',
        'preview_images',
        'sample_text',
        'sales_reasons',
        'sales_page',
        'price',
        'compare_at_price',
        'highlights',
        'specs',
        'faq',
        'version',
        'has_reader',
        'seo_title',
        'seo_description',
        'is_published',
        'is_featured',
        'published_at',
        'sort_order',
    ];

    protected $casts = [
        'type' => ProductType::class,
        'price' => 'decimal:2',
        'compare_at_price' => 'decimal:2',
        'highlights' => 'array',
        'preview_images' => 'array',
        'sample_downloads' => 'integer',
        'trial_downloads' => 'integer',
        'sales_reasons' => 'array',
        'sales_page' => 'array',
        'specs' => 'array',
        'faq' => 'array',
        'has_reader' => 'boolean',
        'is_published' => 'boolean',
        'is_featured' => 'boolean',
        'published_at' => 'datetime',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        // First publication date, kept when the product is unpublished and published again.
        static::saving(function (Product $product) {
            if ($product->is_published && ! $product->published_at) {
                $product->published_at = now();
            }
        });

        // Purchases protect the row (restrictive FK), so this only runs for
        // products nobody bought. Soft deletes keep the files until a force delete.
        static::forceDeleting(function (Product $product) {
            if ($product->cover_path) {
                app(ImageService::class)->deleteImageAndThumb($product->cover_path, 'public');
            }

            $product->files()->get()->each->delete();
        });

        // A sample PDF or page image replaced in the admin must not stay behind on the public disk.
        static::updated(function (Product $product) {
            $disk = Storage::disk('public');
            $kept = array_filter([$product->preview_pdf_path, ...array_column($product->preview_images ?? [], 'path')]);

            if ($product->wasChanged('preview_pdf_path')) {
                $old = $product->getOriginal('preview_pdf_path');

                if ($old && ! in_array($old, $kept, true)) {
                    $disk->delete($old);
                }
            }

            if ($product->wasChanged('preview_images')) {
                foreach (array_column($product->getOriginal('preview_images') ?? [], 'path') as $old) {
                    if ($old && ! in_array($old, $kept, true)) {
                        $disk->delete($old);
                    }
                }
            }
        });
    }

    // ─── Accessors ──────────────────────────────────────────────────

    protected function coverUrl(): Attribute
    {
        return Attribute::make(get: fn () => $this->publicImageUrl($this->cover_path));
    }

    protected function coverThumbUrl(): Attribute
    {
        return Attribute::make(get: fn () => $this->publicThumbUrl($this->cover_path));
    }

    /**
     * Long benefit-led sales page edited in the admin, or null when it is off.
     *
     * @return array<string, mixed>|null
     */
    public function salesPage(): ?array
    {
        $page = $this->sales_page;

        return ($page['enabled'] ?? false) && filled($page['headline'] ?? null) ? $page : null;
    }

    protected function previewPdfUrl(): Attribute
    {
        return Attribute::make(get: fn () => $this->preview_pdf_path
            ? route('storage.serve', ['path' => $this->preview_pdf_path], false)
            : null);
    }

    /**
     * Whether the free sample PDF is on the public disk and can be shared.
     */
    public function hasSample(): bool
    {
        return filled($this->preview_pdf_path) && Storage::disk('public')->exists($this->preview_pdf_path);
    }

    /**
     * Shareable free-sample page, e.g. /ebooks/concreto-armado/amostra-gratis.
     */
    protected function sampleUrl(): Attribute
    {
        return Attribute::make(get: fn () => route('products.sample', [
            'type' => $this->type->segment(),
            'product' => $this->slug,
        ]));
    }

    /**
     * Direct download of the free sample PDF (counted in sample_downloads).
     */
    protected function sampleDownloadUrl(): Attribute
    {
        return Attribute::make(get: fn () => route('products.sample.download', [
            'type' => $this->type->segment(),
            'product' => $this->slug,
        ]));
    }

    /**
     * File name the visitor gets, e.g. concreto-armado-amostra-gratis.pdf.
     */
    public function sampleFileName(): string
    {
        return $this->slug.'-amostra-gratis.pdf';
    }

    /**
     * Spreadsheet file anyone may download to try it: the same workbook the buyer
     * gets (first spreadsheet in Arquivos), locked until a trial or a key unlocks it.
     */
    public function trialFile(): ?ProductFile
    {
        if ($this->type !== ProductType::Spreadsheet) {
            return null;
        }

        return $this->files
            ->sortBy('sort_order')
            ->first(fn (ProductFile $file) => in_array($file->extension(), ['xlsm', 'xlsx', 'xls'], true)
                && Storage::disk($file->disk)->exists($file->path));
    }

    /**
     * Extra files the free-trial page hands out with the workbook, such as the tutorials.
     *
     * @return Collection<int, ProductFile>
     */
    public function trialExtraFiles(): Collection
    {
        $workbook = $this->trialFile();

        if (! $workbook) {
            return collect();
        }

        return $this->files
            ->sortBy('sort_order')
            ->filter(fn (ProductFile $file) => $file->in_trial
                && $file->id !== $workbook->id
                && Storage::disk($file->disk)->exists($file->path))
            ->values();
    }

    public function hasTrial(): bool
    {
        return $this->trialFile() !== null;
    }

    /**
     * Shareable free-trial page, e.g. /planilhas/armei-vigas/teste-gratis.
     */
    protected function trialUrl(): Attribute
    {
        return Attribute::make(get: fn () => route('products.trial', [
            'type' => $this->type->segment(),
            'product' => $this->slug,
        ]));
    }

    /**
     * Direct download of the trial workbook (counted in trial_downloads).
     */
    protected function trialDownloadUrl(): Attribute
    {
        return Attribute::make(get: fn () => route('products.trial.download', [
            'type' => $this->type->segment(),
            'product' => $this->slug,
        ]));
    }

    /**
     * Trial file size for the download button, e.g. "480 KB".
     */
    public function trialSize(): ?string
    {
        $file = $this->trialFile();

        if (! $file) {
            return null;
        }

        $bytes = $file->size_bytes ?: Storage::disk($file->disk)->size($file->path);

        return $bytes >= 1_048_576
            ? number_format($bytes / 1_048_576, 1, ',', '.').' MB'
            : number_format(max(1, $bytes / 1024), 0, ',', '.').' KB';
    }

    /**
     * Sample PDF size for the download button, e.g. "3,1 MB".
     */
    public function sampleSize(): ?string
    {
        if (! $this->hasSample()) {
            return null;
        }

        $bytes = Storage::disk('public')->size($this->preview_pdf_path);

        return $bytes >= 1_048_576
            ? number_format($bytes / 1_048_576, 1, ',', '.').' MB'
            : number_format(max(1, $bytes / 1024), 0, ',', '.').' KB';
    }

    protected function salesVideoEmbedUrl(): Attribute
    {
        return Attribute::make(get: function () {
            $url = $this->sales_video_url;

            if (! $url || ! str_starts_with($url, 'https://')) {
                return null;
            }

            $host = strtolower(parse_url($url, PHP_URL_HOST) ?: '');
            $path = trim(parse_url($url, PHP_URL_PATH) ?: '', '/');

            if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
                $id = $path === 'watch' ? parse_url($url, PHP_URL_QUERY) : null;
                parse_str($id ?: '', $query);
                $id = $query['v'] ?? (str_starts_with($path, 'shorts/') ? substr($path, 7) : null);

                return is_string($id) && preg_match('/^[a-zA-Z0-9_-]{11}$/', $id) ? 'https://www.youtube-nocookie.com/embed/'.$id : null;
            }

            if ($host === 'youtu.be' && preg_match('/^[a-zA-Z0-9_-]{11}$/', $path)) {
                return 'https://www.youtube-nocookie.com/embed/'.$path;
            }

            if (in_array($host, ['vimeo.com', 'www.vimeo.com'], true) && preg_match('/^\d+$/', $path)) {
                return 'https://player.vimeo.com/video/'.$path;
            }

            return null;
        });
    }

    protected function metaTitle(): Attribute
    {
        return Attribute::make(get: fn () => $this->seo_title ?: $this->title);
    }

    protected function metaDescription(): Attribute
    {
        return Attribute::make(get: fn () => $this->seo_description ?: $this->summary);
    }

    /**
     * Public sales page, e.g. /ebooks/concreto-armado.
     */
    protected function url(): Attribute
    {
        return Attribute::make(get: fn () => route('products.show', [
            'type' => $this->type->segment(),
            'product' => $this->slug,
        ]));
    }

    public function formattedPrice(): string
    {
        return self::money($this->price);
    }

    public function formattedCompareAtPrice(): ?string
    {
        return $this->hasDiscount() ? self::money($this->compare_at_price) : null;
    }

    public function hasDiscount(): bool
    {
        return $this->compare_at_price !== null && (float) $this->compare_at_price > (float) $this->price;
    }

    public function discountPercent(): ?int
    {
        return $this->hasDiscount()
            ? (int) round((1 - (float) $this->price / (float) $this->compare_at_price) * 100)
            : null;
    }

    public static function money(mixed $value): string
    {
        return 'R$ '.number_format((float) $value, 2, ',', '.');
    }

    public function isPublished(): bool
    {
        return $this->is_published && ! $this->trashed();
    }

    /**
     * Whether buyers get the online (digital) version.
     */
    public function hasOnlineReader(): bool
    {
        return $this->has_reader && $this->type === ProductType::Ebook;
    }

    // ─── Relationships ──────────────────────────────────────────────

    public function files(): HasMany
    {
        return $this->hasMany(ProductFile::class)->orderBy('sort_order')->orderBy('id');
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(ProductChapter::class)->orderBy('sort_order')->orderBy('id');
    }

    public function previewChapters(): HasMany
    {
        return $this->chapters()->where('is_preview', true);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(ProductFeedback::class);
    }

    public function approvedReviews(): HasMany
    {
        return $this->feedback()->approvedReviews();
    }

    // ─── Scopes ─────────────────────────────────────────────────────

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeOfType(Builder $query, ProductType $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderByDesc('published_at')->orderBy('id');
    }
}
