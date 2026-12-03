<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\ExternalReview;

/**
 * A vendor's combined rating: native reviews plus imported external
 * reviews, weighted by count. Shared by the vendor badge and the coupon
 * page so both show the same number.
 */
final class VendorRating
{
    /**
     * @return array{rating: float, rating_count: int, has_rating: bool}
     */
    public static function stats(Brand $brand): array
    {
        $nativeAvg = (float) ($brand->rating_average ?? 0);
        $nativeCount = (int) ($brand->rating_count ?? 0);

        $ext = ExternalReview::where('brand_id', $brand->id)
            ->whereNotNull('rating')
            ->selectRaw('AVG(rating) as avg, COUNT(*) as cnt')
            ->first();
        $extAvg = $ext && $ext->cnt ? (float) $ext->avg : 0;
        $extCount = $ext ? (int) $ext->cnt : 0;

        $totalCount = $nativeCount + $extCount;
        $avg = $totalCount > 0
            ? (($nativeAvg * $nativeCount) + ($extAvg * $extCount)) / $totalCount
            : 0;

        return [
            'rating' => round($avg, 1),
            'rating_count' => $totalCount,
            'has_rating' => $totalCount > 0,
        ];
    }
}
