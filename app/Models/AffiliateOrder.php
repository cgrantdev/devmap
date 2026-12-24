<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An order a store credited to us. Filled by affiliates:sync.
 */
class AffiliateOrder extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'raw' => 'array',
        'ordered_at' => 'datetime',
    ];

    protected $hidden = ['raw'];

    public function store()
    {
        return $this->belongsTo(AffiliateStore::class, 'affiliate_store_id');
    }
}
