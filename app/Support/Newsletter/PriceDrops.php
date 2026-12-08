<?php

namespace App\Support\Newsletter;

use App\Models\Product;
use App\Models\ProductPriceSnapshot;
use App\Support\Currency;
use Illuminate\Support\Carbon;

/**
 * Listings that cost less now than they did at an earlier time.
 *
 * products:snapshot-prices writes a product_price_snapshots row only when
 * a price changes, so a listing that changed since then has a snapshot
 * after it, and its price at that time is its last snapshot at or before
 * it. The price now is the live listing price.
 */
final class PriceDrops
{
    /** A bigger drop than this is taken as a bad import, not a sale. */
    public const MAX_DROP_PCT = 70.0;

    private const PRODUCT_COLUMNS = [
        'id', 'name', 'slug', 'brand_id', 'product_category_id', 'product_type',
        'size_mg', 'price', 'discount_price', 'status', 'hidden',
    ];

    /**
     * Visible listings in a compound whose price fell at least $minPct
     * since $since, biggest saving first. $brandId narrows it to one
     * vendor; $minOldPrice drops cheap items (accessories, test vials).
     *
     * @return list<array{product: Product, old_price: float, new_price: float, drop_pct: float, saved: float, currency_code: string, currency_symbol: string}>
     */
    public static function since(Carbon $since, float $minPct, ?int $brandId = null, float $minOldPrice = 0.0): array
    {
        $changed = ProductPriceSnapshot::query()
            ->where('snapshot_at', '>', $since)
            ->when($brandId !== null, fn ($q) => $q->whereIn(
                'product_id',
                Product::query()->where('brand_id', $brandId)->select('id')
            ))
            ->distinct()
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if ($changed === []) {
            return [];
        }

        $before = self::pricesAt($changed, $since);
        if ($before === []) {
            return [];
        }

        $drops = [];
        foreach (array_chunk(array_keys($before), 500) as $ids) {
            $products = Product::visible()
                ->where('status', 'active')
                ->whereNotNull('product_category_id')
                ->whereIn('id', $ids)
                ->select(self::PRODUCT_COLUMNS)
                ->with([
                    'brand' => fn ($q) => $q->forPublic(),
                    'brand.vendorSetting' => fn ($q) => $q->forPublic()->with('location'),
                    'category:id,name',
                ])
                ->get();

            foreach ($products as $product) {
                $old = $before[$product->id] ?? 0.0;
                $new = self::effective($product->price, $product->discount_price);
                if ($old <= 0 || $new <= 0 || $new >= $old || $old < $minOldPrice) {
                    continue;
                }
                $pct = round(($old - $new) / $old * 100, 1);
                if ($pct < $minPct || $pct > self::MAX_DROP_PCT) {
                    continue;
                }
                [$code, $symbol] = Currency::forVendor(
                    $product->brand?->slug,
                    $product->brand?->vendorSetting?->location?->name
                );
                $drops[] = [
                    'product' => $product,
                    'old_price' => round($old, 2),
                    'new_price' => round($new, 2),
                    'drop_pct' => $pct,
                    'saved' => round($old - $new, 2),
                    'currency_code' => (string) $code,
                    'currency_symbol' => (string) $symbol,
                ];
            }
        }

        usort($drops, function (array $a, array $b): int {
            $cmp = $b['saved'] <=> $a['saved'];
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = $b['drop_pct'] <=> $a['drop_pct'];

            return $cmp !== 0 ? $cmp : $a['product']->id <=> $b['product']->id;
        });

        return $drops;
    }

    /** What a shopper pays before any code: the sale price if lower. */
    public static function effective(mixed $price, mixed $discountPrice): float
    {
        $price = (float) $price;
        $discount = (float) $discountPrice;

        return $discount > 0 && $discount < $price ? $discount : $price;
    }

    /**
     * Each listing's price at $at: its last snapshot at or before then.
     * Listings first seen after $at are left out (new is not a drop).
     *
     * @param  list<int>  $productIds
     * @return array<int, float>
     */
    private static function pricesAt(array $productIds, Carbon $at): array
    {
        $prices = [];
        foreach (array_chunk($productIds, 500) as $ids) {
            $latest = ProductPriceSnapshot::query()
                ->selectRaw('product_id, MAX(snapshot_at) AS last_at')
                ->whereIn('product_id', $ids)
                ->where('snapshot_at', '<=', $at)
                ->groupBy('product_id');

            $rows = ProductPriceSnapshot::query()
                ->joinSub($latest, 'latest', function ($join) {
                    $join->on('latest.product_id', '=', 'product_price_snapshots.product_id')
                        ->on('latest.last_at', '=', 'product_price_snapshots.snapshot_at');
                })
                ->get([
                    'product_price_snapshots.product_id',
                    'product_price_snapshots.price',
                    'product_price_snapshots.discount_price',
                ]);

            foreach ($rows as $row) {
                $prices[(int) $row->product_id] = self::effective($row->price, $row->discount_price);
            }
        }

        return $prices;
    }
}
