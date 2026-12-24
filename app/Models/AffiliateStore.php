<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A store our affiliate account is enrolled in (GoAffPro today).
 * Linked to a vendor (Brand) by website, or by hand on /admin/affiliates.
 */
class AffiliateStore extends Model
{
    protected $fillable = [
        'platform',
        'external_id',
        'brand_id',
        'name',
        'website',
        'status',
        'currency',
        'ref_code',
        'referral_link',
        'coupon_code',
        'stats',
        'raw',
        'synced_at',
        'sync_error',
    ];

    protected $casts = [
        'stats' => 'array',
        'raw' => 'array',
        'synced_at' => 'datetime',
    ];

    // Commercial terms. Never sent to a page as a whole model.
    protected $hidden = ['raw', 'stats', 'ref_code', 'referral_link', 'coupon_code'];

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function orders()
    {
        return $this->hasMany(AffiliateOrder::class);
    }

    public function visits()
    {
        return $this->hasMany(AffiliateVisit::class);
    }

    public function payouts()
    {
        return $this->hasMany(AffiliatePayout::class);
    }
}
