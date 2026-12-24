<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A visit a store logged from one of our links. Filled by affiliates:sync.
 */
class AffiliateVisit extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'raw' => 'array',
        'visited_at' => 'datetime',
    ];

    protected $hidden = ['raw'];

    public function store()
    {
        return $this->belongsTo(AffiliateStore::class, 'affiliate_store_id');
    }
}
