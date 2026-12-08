<?php

namespace App\Models;

use App\Support\CompareSlug;
use App\Support\Newsletter\CompoundPrice;
use App\Support\Newsletter\VendorSales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Email me when prices drop" for one compound (compare page) or one
 * vendor (coupon page), for one subscriber. Created when the box is sent;
 * it starts watching (baseline_at set) once the address is confirmed.
 * alerts:send-email-alerts checks the watched alerts once a day.
 */
class PriceAlert extends Model
{
    public const KIND_COMPOUND = 'compound';

    public const KIND_VENDOR = 'vendor';

    public const KINDS = [self::KIND_COMPOUND, self::KIND_VENDOR];

    protected $fillable = ['newsletter_subscriber_id', 'kind', 'product_category_id', 'brand_id'];

    protected $casts = [
        'baseline_usd_per_mg' => 'float',
        'baseline_at' => 'datetime',
        'seen_boost_expires_at' => 'datetime',
        'last_alerted_at' => 'datetime',
    ];

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(NewsletterSubscriber::class, 'newsletter_subscriber_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function isWatching(): bool
    {
        return $this->baseline_at !== null;
    }

    /**
     * Start (or restart) from today's prices: the lowest price per mg for
     * a compound, and the boosted code already running for a vendor, so
     * only what changes after this is emailed. Saves.
     */
    public function startWatching(): void
    {
        $this->baseline_at = now();
        if ($this->kind === self::KIND_COMPOUND) {
            $lowest = $this->category ? CompoundPrice::lowest($this->category) : null;
            $this->baseline_usd_per_mg = $lowest['usd_per_mg'] ?? null;
        } else {
            $this->seen_boost_expires_at = VendorSales::activeBoost((int) $this->brand_id)['expires_at'] ?? null;
        }
        $this->save();
    }

    /** "BPC-157" or the vendor's name. */
    public function targetName(): string
    {
        return $this->kind === self::KIND_COMPOUND
            ? (string) ($this->category?->name ?? 'This compound')
            : (string) ($this->brand?->name ?? 'This vendor');
    }

    /** The page the alert was set on, as a path. */
    public function pagePath(): string
    {
        if ($this->kind === self::KIND_COMPOUND) {
            $slug = CompareSlug::canonical($this->category?->slug);

            return $slug ? '/compare/'.$slug : '/compare';
        }

        return $this->brand?->slug ? '/brand/'.$this->brand->slug : '/vendors';
    }
}
