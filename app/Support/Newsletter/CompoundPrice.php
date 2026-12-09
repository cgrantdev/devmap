<?php

namespace App\Support\Newsletter;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\ComparePriceStats;
use App\Support\Currency;

/**
 * The lowest listed price per mg for one compound, by the compare page's
 * rules (ComparePriceStats: USD single-compound vials named with their
 * size, far-below-median outliers left out). Price alerts for a compound
 * watch this number.
 */
final class CompoundPrice
{
    /**
     * Rows carry only the fields ComparePriceStats reads, built the way
     * CompareController::listingRow() builds them.
     *
     * @return array{usd_per_mg: float, vendor: string, listing: string, size_mg: int|float, listed_usd: float, url: string}|null
     */
    public static function lowest(ProductCategory $category): ?array
    {
        $rows = Product::visible()
            ->where('status', 'active')
            ->where('product_category_id', $category->id)
            ->where(function ($q) {
                $q->where('discount_price', '>', 0)
                    ->orWhere(fn ($qq) => $qq->whereNull('discount_price')->where('price', '>', 0));
            })
            ->select([
                'id', 'name', 'slug', 'brand_id', 'product_category_id', 'product_type',
                'size_mg', 'price', 'discount_price', 'product_url',
            ])
            ->with([
                'brand' => fn ($q) => $q->forPublic(),
                'brand.vendorSetting' => fn ($q) => $q->forPublic()->with('location'),
                'category:id,name',
            ])
            ->get()
            ->map(fn (Product $product) => self::row($product));

        $lowest = ComparePriceStats::fromProducts($rows)['per_mg']['lowest'] ?? null;

        return is_array($lowest) && (float) ($lowest['usd_per_mg'] ?? 0) > 0 ? $lowest : null;
    }

    /** @return array<string, mixed> */
    private static function row(Product $product): array
    {
        [$currencyCode] = Currency::forVendor(
            $product->brand?->slug,
            $product->brand?->vendorSetting?->location?->name
        );

        return [
            'id' => $product->id,
            'name' => $product->display_name,
            'raw_name' => $product->name,
            'product_type' => $product->product_type,
            'slug' => $product->slug,
            'size_mg' => $product->size_mg,
            'effective_price' => PriceDrops::effective($product->price, $product->discount_price),
            'currency_code' => $currencyCode,
            'brand_name' => $product->brand?->name,
            'brand_slug' => $product->brand?->slug,
            'product_url' => $product->product_url,
        ];
    }
}
