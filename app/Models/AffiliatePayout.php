<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A payment a store made to us. Filled by affiliates:sync.
 */
class AffiliatePayout extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'raw' => 'array',
        'paid_at' => 'datetime',
    ];

    protected $hidden = ['raw'];

    public function store()
    {
        return $this->belongsTo(AffiliateStore::class, 'affiliate_store_id');
    }
}
