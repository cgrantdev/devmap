<?php

namespace App\Models;

use App\Models\Scopes\DemoScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Brand extends Model
{
    /**
     * Plaintext connection token, set only on the instance that just
     * generated it in the creating hook. Never stored or serialized.
     */
    public ?string $plainConnectionToken = null;

    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'user_id',
        'is_active',
        'is_demo',
        'rating_average',
        'rating_count',
        'shipping_time',
        'customer_service',
        'quality',
        'cost',
        'packaging',
        'affiliate_url_template',
        'affiliate_tag',
        'connection_token',
    ];

    public function clicks()
    {
        return $this->hasMany(ProductClick::class);
    }

    protected $casts = [
        'rating_average' => 'decimal:2',
        'rating_count' => 'integer',
        'is_demo' => 'boolean',
        'is_active' => 'boolean',
        'connection_token_issued_at' => 'datetime',
        'connection_token_used_at' => 'datetime',
    ];

    /**
     * Credentials that authorize vendor integrations. connection_token
     * alone is accepted by POST /api/vendor-plugin/connect. The affiliate
     * template and tag are the tracking secret used to build outbound
     * hops; they are not storefront copy.
     *
     * Hidden from every JSON / Inertia serialization. Admin edit reads
     * the affiliate fields in PHP and copies them into its own props.
     * Call makeVisible() only on that admin instance — never before a
     * public response. The plugin token stays hidden everywhere.
     */
    public const SECRET_COLUMNS = [
        'connection_token',
        'affiliate_url_template',
        'affiliate_tag',
    ];

    /**
     * Brand columns a public response may include. user_id and is_demo
     * are internal. Secrets are listed above and are not repeated here.
     */
    public const PUBLIC_COLUMNS = [
        'id',
        'name',
        'slug',
        'is_active',
        'rating_average',
        'rating_count',
        'shipping_time',
        'customer_service',
        'quality',
        'cost',
        'packaging',
        'updated_at',
    ];

    /**
     * Subset serialized on product grids (the product model is the prop).
     * id is the eager-load key. name, slug, ratings, and is_active are
     * what cards and mapped product rows actually read.
     */
    public const CARD_COLUMNS = [
        'id',
        'name',
        'slug',
        'is_active',
        'rating_average',
        'rating_count',
    ];

    protected $hidden = self::SECRET_COLUMNS;

    public function scopeForPublic($query)
    {
        return $query->select(self::PUBLIC_COLUMNS);
    }

    public function scopeForCard($query)
    {
        return $query->select(self::CARD_COLUMNS);
    }

    protected static function boot()
    {
        parent::boot();

        static::addGlobalScope(new DemoScope());

        static::creating(function ($brand) {
            if (empty($brand->slug)) {
                $baseSlug = Str::slug($brand->name);
                $slug = $baseSlug;
                $counter = 1;

                // Ensure unique slug
                while (static::where('slug', $slug)->exists()) {
                    $slug = $baseSlug . '-' . $counter;
                    $counter++;
                }

                $brand->slug = $slug;
            }

            // Auto-generate a per-brand connection token for the WP plugin.
            // With VENDOR_PLUGIN_HASH_TOKENS on, only sha256(token) is
            // stored, matching what connect looks up.
            if (empty($brand->connection_token)) {
                $hashed = (bool) config('vendor_plugin.hash_tokens');
                do {
                    $token = 'pmap_' . Str::random(40);
                    $stored = $hashed ? hash('sha256', $token) : $token;
                } while (static::withoutGlobalScope(DemoScope::class)->where('connection_token', $stored)->exists());
                $brand->connection_token = $stored;
                // Plaintext for this request only (not an attribute, never
                // persisted or serialized). Deliver it once, then drop it.
                $brand->plainConnectionToken = $token;
            }

            if (empty($brand->connection_token_issued_at)) {
                $brand->connection_token_issued_at = now();
            }
        });

        static::updating(function ($brand) {
            if ($brand->isDirty('name') && empty($brand->slug)) {
                $baseSlug = Str::slug($brand->name);
                $slug = $baseSlug;
                $counter = 1;
                
                // Ensure unique slug
                while (static::where('slug', $slug)->where('id', '!=', $brand->id)->exists()) {
                    $slug = $baseSlug . '-' . $counter;
                    $counter++;
                }
                
                $brand->slug = $slug;
            }
        });
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function vendorSetting()
    {
        return $this->hasOne(VendorSetting::class);
    }

    public function reviews()
    {
        return $this->hasMany(VendorReview::class);
    }

    public function approvedReviews()
    {
        return $this->hasMany(VendorReview::class)
            ->where('status', 'approved');
    }

    public function promotions()
    {
        return $this->hasMany(VendorPromotion::class);
    }

    /** COA screenshots shown on the vendor's coupon page. */
    public function coas()
    {
        return $this->hasMany(VendorCoa::class)->orderBy('sort_order')->orderBy('id');
    }

    public function livePromotions()
    {
        return $this->hasMany(VendorPromotion::class)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            });
    }
}
