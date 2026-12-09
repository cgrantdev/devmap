<?php

namespace App\Support\VendorPage;

use App\Models\Brand;
use App\Models\Product;
use App\Models\VendorCoa;
use App\Support\CompoundDisplay;
use App\Support\VendorSubmissions;

/**
 * "{Vendor} prices ... and the latest lab test" on /brand/{slug}
 * (Advantage Collective spec, Dec 7 2026, section 3). Single-vial
 * listings only (PriceRanks: lead listings that are not vendor-labelled
 * GLP compounds), the most-listed compound and size first, at most
 * MAX_ROWS in the page and VISIBLE_ROWS open. Null when the vendor has no
 * such listing.
 */
final class PriceTable
{
    public const MAX_ROWS = 50;

    public const VISIBLE_ROWS = 8;

    public const FOOTNOTE = 'Single-vial listings shown. Price rank = where this price sits among every listing of the same size on Peptidemap, with the link to the full comparison. Lab reports are supplied by the vendor. Peptidemap does not test products.';

    /**
     * @param  array<int, array<string, mixed>>  $slice  PriceRanks::forBrand()
     * @param  array{percent: float, code: string}|null  $coupon  VendorCoupon::active()
     * @param  array{0: string, 1: string}  $currency  [code, symbol]
     * @return array<string, mixed>|null
     */
    public static function build(Brand $brand, array $slice, ?array $coupon, array $currency, ?string $checkedLabel, int $listingCount): ?array
    {
        $order = self::order($slice);
        if ($order === []) {
            return null;
        }
        // Spare ids: a listing hidden since the index was built, or a
        // repeat row, drops out below.
        $ids = array_slice($order, 0, self::MAX_ROWS * 2);
        $products = Product::query()
            ->with('category:id,name,slug')
            ->visible()
            ->where('status', 'active')
            ->where('brand_id', $brand->id)
            ->whereIn('id', $ids)
            ->get(['id', 'name', 'slug', 'size_mg', 'price', 'discount_price', 'product_type', 'product_category_id', 'product_url', 'brand_id'])
            ->keyBy('id');

        $symbol = $currency[1] ?: '$';
        $rows = [];
        $seen = [];
        foreach ($ids as $id) {
            $product = $products->get($id);
            $entry = $slice[$id] ?? null;
            if (! $product || ! $entry || ! $product->category || trim((string) $product->slug) === '') {
                continue;
            }
            $price = (float) $product->price;
            $sale = (float) $product->discount_price;
            $listed = ($sale > 0 && ($price <= 0 || $sale < $price)) ? $sale : $price;
            if ($listed <= 0) {
                continue;
            }
            $size = (float) $entry['size'];
            if ($size <= 0) {
                continue;
            }
            // The same listing stored twice (scrapers repeat rows) shows once.
            $url = strtolower(trim((string) $product->product_url));
            if ($url !== '') {
                $key = $url.'|'.$entry['size'].'|'.number_format($listed, 2, '.', '');
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
            }

            $final = VendorCoupon::apply($listed, $coupon);
            $compound = trim((string) (CompoundDisplay::label(trim((string) $product->category->name)) ?? ''));
            if ($compound === '') {
                continue;
            }

            $rank = null;
            if ($entry['rank'] !== null && $entry['n'] !== null && $entry['compare'] !== null) {
                $rank = [
                    'rank' => (int) $entry['rank'],
                    'n' => (int) $entry['n'],
                    'label' => '#'.$entry['rank'].' of '.$entry['n'].' listings',
                    'url' => route('compare.compound', ['slug' => $entry['compare']], false),
                ];
            }

            $rows[] = [
                'id' => (int) $product->id,
                'label' => $compound.' '.$entry['size'].'mg',
                'url' => route('product.detail', [
                    'vendorSlug' => $brand->slug,
                    'productSlug' => $product->slug,
                    'id' => $product->id,
                ], false),
                'price' => self::money($symbol, $listed),
                'final' => $coupon !== null ? self::money($symbol, $final) : null,
                'per_mg' => self::perMg($symbol, ($coupon !== null ? $final : $listed) / $size),
                'coa' => null,
                'rank' => $rank,
            ];
            if (count($rows) >= self::MAX_ROWS) {
                break;
            }
        }
        if ($rows === []) {
            return null;
        }

        $coas = self::latestCoas($brand, array_column($rows, 'id'));
        foreach ($rows as $i => $row) {
            $rows[$i]['coa'] = $coas[$row['id']] ?? null;
        }
        $hasCoa = $coas !== [];
        $hasCode = $coupon !== null;
        $name = (string) $brand->name;

        $heading = match (true) {
            $hasCode && $hasCoa => "{$name} prices with code {$coupon['code']}, and the latest lab test",
            $hasCode => "{$name} prices with code {$coupon['code']}",
            $hasCoa => "{$name} prices and the latest lab test",
            default => "{$name} prices",
        };

        return [
            'heading' => $heading,
            'code' => $hasCode ? $coupon['code'] : null,
            'checked' => $checkedLabel,
            'has_code' => $hasCode,
            'has_coa' => $hasCoa,
            'rows' => $rows,
            'visible' => self::VISIBLE_ROWS,
            'all_label' => $listingCount > 0 ? "See all {$listingCount} {$name} listings" : null,
            'footnote' => self::FOOTNOTE,
        ];
    }

    /**
     * Listings carrying $flag ('table' for this table, 'lead' for the
     * default product order), most-listed compound and size first, then
     * product id.
     *
     * @param  array<int, array<string, mixed>>  $slice
     * @return list<int>
     */
    public static function order(array $slice, string $flag = 'table'): array
    {
        $entries = [];
        foreach ($slice as $id => $entry) {
            if (! empty($entry[$flag])) {
                $entries[] = [(int) $id, (int) ($entry['share'] ?? 0)];
            }
        }
        usort($entries, fn ($a, $b) => [$b[1], $a[0]] <=> [$a[1], $b[0]]);

        return array_column($entries, 0);
    }

    /**
     * The newest approved COA (by test date) for each listing, keyed by
     * product id. Empty until the COA listing column exists.
     *
     * @param  list<int>  $productIds
     * @return array<int, array<string, mixed>>
     */
    public static function latestCoas(Brand $brand, array $productIds): array
    {
        if ($productIds === [] || ! VendorPageFields::ready()) {
            return [];
        }
        try {
            $coas = VendorCoa::query()
                ->where('brand_id', $brand->id)
                ->whereIn('product_id', $productIds)
                ->when(VendorSubmissions::ready(), fn ($q) => $q->where('status', VendorSubmissions::APPROVED))
                ->orderByDesc('tested_on')
                ->orderByDesc('id')
                ->get();
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);

            return [];
        }

        $out = [];
        foreach ($coas as $coa) {
            $productId = (int) $coa->product_id;
            if (isset($out[$productId]) || ! $coa->fileUrl()) {
                continue;
            }
            $purity = trim((string) $coa->purity);
            $batch = trim((string) $coa->batch);
            $out[$productId] = [
                'purity' => $purity !== '' ? $purity : null,
                'batch' => $batch !== '' ? $batch : null,
                'tested_on' => $coa->tested_on?->toDateString(),
                'tested_label' => $coa->tested_on?->format('j M Y'),
                'lab' => trim((string) $coa->lab) ?: null,
                'url' => $coa->fileUrl(),
                'is_pdf' => (bool) $coa->file_path,
            ];
        }

        return $out;
    }

    public static function money(string $symbol, float $amount): string
    {
        return $symbol.number_format($amount, 2);
    }

    public static function perMg(string $symbol, float $perMg): string
    {
        $decimals = $perMg > 0 && $perMg < 0.01 ? 4 : 2;

        return $symbol.number_format($perMg, $decimals).'/mg';
    }
}
