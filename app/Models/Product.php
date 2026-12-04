<?php

namespace App\Models;

use App\Models\Scopes\DemoScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    /**
     * Compounds whose vendors label products under their own name ("GLP-3
     * RT 10mg") rather than the pharma name. Show the vendor's label and
     * never put the compound name next to it (Colin Sep 14).
     */
    public const VENDOR_LABEL_COMPOUNDS = ['Semaglutide', 'Tirzepatide', 'Retatrutide'];

    protected static function booted(): void
    {
        static::addGlobalScope(new DemoScope());

        // The site shows mirrored_image_url over image_url, and
        // products:sync-external-images copies only rows with no copy.
        // So a new image_url (an import or an admin edit) drops the copy
        // of the old picture; the vendor's URL shows until the hourly run
        // copies the new one (Summit Research's share image, 4 Dec 2026).
        // Only attributes the model was loaded with are touched.
        static::updating(function (Product $product) {
            if (!$product->isDirty('image_url') || $product->isDirty('mirrored_image_url')) {
                return;
            }
            $loaded = $product->getAttributes();
            foreach (['mirrored_image_url', 'mirrored_image_at', 'mirror_failed_at'] as $column) {
                if (array_key_exists($column, $loaded)) {
                    $product->{$column} = null;
                }
            }
        });
    }

    protected $fillable = [
        'name',
        'slug',
        'external_id',
        'description',
        'vendor_description',
        'vendor_description_fetched_at',
        'generated_description',
        'generated_description_at',
        'price',
        'discount_price',
        'second_price',
        'brand_id',
        'location_id',
        'product_category_id',
        'product_type',
        'size_mg',
        'purity',
        'availability',
        'status',
        'hidden',
        'is_demo',
        'featured',
        'lab_tested',
        'first_timer_deals',
        'is_encyclopedia_thumb',
        'is_peptide_thumb',
        'auto_update',
        'verified',
        'rating_average',
        'rating_count',
        'image_url',
        'mirrored_image_url',
        'mirrored_image_at',
        'product_url',
        'auto_scraped',
        'last_scraped_at',
        'seo_page_title',
        'seo_description',
        'seo_og_title',
        'seo_og_description',
        'seo_og_image',
    ];

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    public function types()
    {
        return $this->belongsToMany(Type::class, 'product_types');
    }

    public function puses()
    {
        return $this->belongsToMany(Puse::class, 'product_uses');
    }

    public function category()
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function clicks()
    {
        return $this->hasMany(ProductClick::class);
    }

    protected $casts = [
        'last_scraped_at' => 'datetime',
        'hidden' => 'boolean',
        'is_demo' => 'boolean',
        'featured' => 'boolean',
        'lab_tested' => 'boolean',
        'first_timer_deals' => 'boolean',
        'is_encyclopedia_thumb' => 'boolean',
        'is_peptide_thumb' => 'boolean',
        'auto_update' => 'boolean',
        // Money fields as floats. Eloquent's default for decimal columns is
        // string ('100.00'), which then gets compared as a string in JS:
        // '69.99' < '100.00' is FALSE lexically ('6' > '1'), which breaks
        // every 'discount_price < price' check across the frontend (Compare,
        // ProductDetail, search results, brand pages, etc.). Forcing float
        // here means every payload that touches Product ships numbers and
        // every JS comparison is numeric.
        'price' => 'float',
        'discount_price' => 'float',
        'second_price' => 'float',
        'rating_average' => 'float',
        'purity' => 'float',
    ];

    // Always include the derived display_name when the model is serialized
    // (toArray, toJson, Inertia payloads, etc.) so the frontend gets it
    // alongside the original `name`.
    protected $appends = ['display_name', 'brand_discount_percent', 'brand_coupon_code'];

    /**
     * Public-facing product query. Excludes hidden rows AND products whose
     * brand has been deactivated (is_active = 0) — an inactive brand's
     * products should never surface in listings, search, compare, encyclopedia,
     * or homepage tiles. Admin listings that need to see everything should
     * call `withoutGlobalScopes()` or query directly without this scope.
     */
    public function scopeVisible($query)
    {
        return $query
            ->where('hidden', false)
            ->whereHas('brand', fn ($q) => $q->where('is_active', true))
            // Exclude $0 / unpriced rows — always scrape pollution
            // (collection pages, "Shop" listings, blog banners
            // treated as products). A product with no real price is
            // useless on a comparison site anyway.
            ->where(function ($q) {
                $q->where('price', '>', 0)
                  ->orWhere('discount_price', '>', 0);
            });
    }

    /**
     * Get the decoded product name (HTML entities decoded)
     */
    public function getNameAttribute($value)
    {
        if (empty($value)) {
            return $value;
        }
        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Get the original price (before discount)
     * When discount_price exists, price is the original and discount_price is the sale price
     */
    public function getOriginalPriceAttribute()
    {
        if ($this->discount_price && $this->discount_price < $this->price) {
            return $this->price; // price is original, discount_price is sale
        }
        return null;
    }

    /**
     * Derived display name based on the curated category + type + size.
     *
     * Format:
     *   {Category Name} ({size})                 — Peptide (default) or unset
     *   {Category Name} ({size}) | Capsule       — Capsule type
     *   {Category Name} ({size}) | Nasal Spray   — Nasal Spray type
     *
     * Falls back to the imported `name` if category or size is missing,
     * so half-triaged rows don't render as nameless garbage.
     *
     * Examples:
     *   DSIP + 5mg + Peptide       → "DSIP (5mg)"
     *   BPC-157 + 10mg + Peptide   → "BPC-157 (10mg)"
     *   Semax + 10mg + Nasal Spray → "Semax (10mg) | Nasal Spray"
     *   NAD+ + 500mg + Capsule     → "NAD+ (500mg) | Capsule"
     */
    public function getDisplayNameAttribute(): string
    {
        $category = $this->relationLoaded('category') ? $this->category : $this->category()->first();
        $categoryName = $category ? trim($category->name) : null;
        $size = $this->size_mg ? trim((string) $this->size_mg) : null;

        // Fall back to the imported name if we don't have enough to build a
        // clean display name. Only normalize when size_mg is EXPLICITLY set
        // — guessing at sizes by parsing the raw name risks lying (e.g.
        // matching "3g" from a cream that's actually 3mL, or picking up a
        // lot code number). Better to show the raw import than invent.
        if (!$categoryName || !$size) {
            return $this->name ?? '';
        }

        // Colin Sep 14 — vendors deliberately obfuscate the pharma names
        // on GLP-1/2/3 products for regulator optics ("GLP-3 RT 10mg"
        // instead of "Retatrutide 10mg"). Our normalizer was overwriting
        // their careful labeling with the compound name, which is exactly
        // what got Instant Peptides pinged. For these compounds, keep the
        // vendor's raw name verbatim.
        if (in_array($categoryName, self::VENDOR_LABEL_COMPOUNDS, true) && !empty($this->name)) {
            return $this->name;
        }

        // Normalize size: if it's a bare number, append "mg"
        if (preg_match('/^\d+(\.\d+)?$/', $size)) {
            $size .= 'mg';
        }

        // Base "{Category} ({size})"; append a type suffix for non-peptide
        // formats so the name itself signals what you're buying (a spray
        // vs. a lyophilized vial vs. a topical cream). Frontend also renders
        // a colored chip — the string version is what the DB-normalized
        // display_name emits so it flows to serialized JSON, product
        // schema, OG images, etc.
        $base = "{$categoryName} ({$size})";
        $typeSuffix = match ($this->product_type) {
            'Nasal Spray'  => ' Spray',
            'Capsule'      => ' Capsule',
            'Topical'      => ' Topical',
            'Kit'          => ' Kit',
            'Bioregulator' => ' Bioregulator',
            'Lipotropic'   => ' Lipotropic',
            default        => '',
        };
        return $base . $typeSuffix;
    }

    /**
     * The vendor's PeptideMap discount percentage, pulled through the brand's
     * vendor_settings.coupon_discount_percent. Surfaced on every serialized
     * product so cards / listing pages can compute the "PeptideMap Price"
     * without an extra controller round-trip.
     *
     * Returns null when the brand has no discount configured.
     * Requires brand.vendorSetting to be eager-loaded; otherwise returns null
     * rather than firing an N+1 query.
     */
    public function getBrandDiscountPercentAttribute(): ?float
    {
        if (!$this->relationLoaded('brand') || !$this->brand) {
            return null;
        }
        if (!$this->brand->relationLoaded('vendorSetting') || !$this->brand->vendorSetting) {
            return null;
        }
        $pct = $this->brand->vendorSetting->coupon_discount_percent;
        return $pct !== null ? (float) $pct : null;
    }

    /**
     * Sibling to brand_discount_percent: the vendor's coupon code. Used by
     * frontend cards/pages to label the discounted price as "Price with
     * code XYZ". Same eager-load requirements (brand.vendorSetting).
     */
    public function getBrandCouponCodeAttribute(): ?string
    {
        if (!$this->relationLoaded('brand') || !$this->brand) {
            return null;
        }
        if (!$this->brand->relationLoaded('vendorSetting') || !$this->brand->vendorSetting) {
            return null;
        }
        return $this->brand->vendorSetting->coupon_code ?: null;
    }
}
