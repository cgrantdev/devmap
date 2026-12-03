<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;

/**
 * One COA screenshot supplied by a vendor, shown on its coupon page.
 * Peptidemap does not test products: the page says these come from the
 * vendor.
 */
class VendorCoa extends Model
{
    protected $fillable = [
        'brand_id',
        'compound',
        'lab',
        'purity',
        'tested_on',
        'image_path',
        'sort_order',
    ];

    protected $casts = [
        'tested_on' => 'date',
        'sort_order' => 'integer',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function imageUrl(): string
    {
        return asset('storage/'.$this->image_path);
    }

    /**
     * A vendor's COA cards, in upload order. Empty when the table is not
     * there yet: the deploy migrates after the new code is live, and a
     * failed migration must not take coupon pages down with it.
     *
     * @return list<array<string, mixed>>
     */
    public static function cardsFor(Brand $brand): array
    {
        try {
            return $brand->coas()->get()->map(fn (self $coa) => $coa->toCard())->values()->all();
        } catch (QueryException $e) {
            report($e);

            return [];
        }
    }

    /**
     * The row the coupon page and the admin panel render.
     *
     * @return array<string, mixed>
     */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'compound' => $this->compound,
            'lab' => $this->lab,
            'purity' => $this->purity,
            'tested_on' => $this->tested_on?->toDateString(),
            'tested_on_label' => $this->tested_on?->format('M j, Y'),
            'image_url' => $this->imageUrl(),
        ];
    }
}
