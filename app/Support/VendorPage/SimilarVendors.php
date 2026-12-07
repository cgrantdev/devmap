<?php

namespace App\Support\VendorPage;

use App\Models\Brand;
use App\Models\Product;
use App\Models\VendorSetting;
use App\Support\CompoundDisplay;
use App\Support\Currency;

/**
 * "{Vendor} compared with similar {country} vendors" on /brand/{slug}
 * (Advantage Collective spec, Dec 7 2026, section 4): this vendor plus up
 * to three other active vendors in the same country, the closest in
 * number of listings first, then by vendor id. The same data always gives
 * the same vendors. Null when the vendor's country is unknown or no other
 * vendor there has listings.
 */
final class SimilarVendors
{
    public const MAX_OTHERS = 3;

    /** Adjectives for the heading; other countries read "vendors in {country}". */
    private const ADJECTIVES = [
        'United States' => 'US',
        'United Kingdom' => 'UK',
        'Canada' => 'Canadian',
        'Australia' => 'Australian',
        'New Zealand' => 'New Zealand',
        'Ireland' => 'Irish',
        'Germany' => 'German',
        'France' => 'French',
        'Netherlands' => 'Dutch',
        'Italy' => 'Italian',
        'Spain' => 'Spanish',
        'Portugal' => 'Portuguese',
        'Belgium' => 'Belgian',
        'Austria' => 'Austrian',
        'Poland' => 'Polish',
        'Romania' => 'Romanian',
        'Czechia' => 'Czech',
        'Czech Republic' => 'Czech',
        'Hungary' => 'Hungarian',
        'Bulgaria' => 'Bulgarian',
        'Sweden' => 'Swedish',
        'Denmark' => 'Danish',
        'Norway' => 'Norwegian',
        'Finland' => 'Finnish',
        'Switzerland' => 'Swiss',
        'China' => 'Chinese',
        'Hong Kong' => 'Hong Kong',
        'Mexico' => 'Mexican',
    ];

    /**
     * @param  array<int, array<string, mixed>>  $mySlice  PriceRanks::forBrand() for this vendor
     * @param  array{percent: float, code: string}|null  $myCoupon
     * @return array<string, mixed>|null
     */
    public static function build(Brand $brand, ?VendorSetting $vs, ?string $country, int $myListings, array $mySlice, ?array $myCoupon): ?array
    {
        if (! $vs || ! $vs->location_id || $country === null || trim($country) === '') {
            return null;
        }

        $others = VendorSetting::query()
            ->where('location_id', $vs->location_id)
            ->where('brand_id', '!=', $brand->id)
            ->whereHas('brand', fn ($q) => $q->where('is_active', true))
            ->with(['brand:id,name,slug,is_active'])
            ->get(['id', 'brand_id', 'location_id', 'founded_year', ...VendorCoupon::COLUMNS, ...(VendorPageFields::ready() ? ['returns_summary'] : [])]);
        if ($others->isEmpty()) {
            return null;
        }

        $counts = Product::query()
            ->visible()
            ->where('status', 'active')
            ->where('price', '>', 0)
            ->whereIn('brand_id', $others->pluck('brand_id')->all())
            ->selectRaw('brand_id, COUNT(*) as listing_count')
            ->groupBy('brand_id')
            ->pluck('listing_count', 'brand_id');

        $picked = $others
            ->filter(fn (VendorSetting $o) => $o->brand && (int) ($counts[$o->brand_id] ?? 0) > 0)
            ->sortBy(fn (VendorSetting $o) => [abs((int) $counts[$o->brand_id] - $myListings), (int) $o->brand_id])
            ->take(self::MAX_OTHERS)
            ->values();
        if ($picked->isEmpty()) {
            return null;
        }

        $vendors = [[
            'brand' => $brand,
            'vs' => $vs,
            'listings' => $myListings,
            'slice' => $mySlice,
            'coupon' => $myCoupon,
            'self' => true,
        ]];
        foreach ($picked as $o) {
            $vendors[] = [
                'brand' => $o->brand,
                'vs' => $o,
                'listings' => (int) $counts[$o->brand_id],
                'slice' => PriceRanks::forBrand((int) $o->brand_id),
                'coupon' => VendorCoupon::active($o),
                'self' => false,
            ];
        }

        $reference = self::reference($vendors);
        $prices = $reference ? self::referencePrices($vendors, $reference['group'], $country) : [];
        $refLabel = $reference['label'] ?? null;
        $anyCodePrice = false;
        foreach ($prices as $price) {
            if ($price['with_code']) {
                $anyCodePrice = true;
            }
        }

        $rows = [];
        foreach ($vendors as $v) {
            $b = $v['brand'];
            $returns = VendorPageFields::ready() ? trim((string) $v['vs']->returns_summary) : '';
            $rows[] = [
                'name' => (string) $b->name,
                'url' => route('brand.products', ['slug' => $b->slug], false),
                'self' => $v['self'],
                'listings' => $v['listings'],
                'reference' => $prices[(int) $b->id]['label'] ?? null,
                'code' => $v['coupon'] ? VendorCoupon::percentLabel($v['coupon']) : null,
                'since' => $v['vs']->founded_year ? (int) $v['vs']->founded_year : null,
                'returns' => $returns !== '' ? $returns : null,
            ];
        }

        $columns = [
            'listings' => true,
            'reference' => $refLabel !== null && self::anyValue($rows, 'reference'),
            'code' => self::anyValue($rows, 'code'),
            'since' => self::anyValue($rows, 'since'),
            'returns' => self::anyValue($rows, 'returns'),
        ];

        $compare = null;
        if ($columns['reference'] && $reference['compare'] !== null) {
            $compare = [
                'label' => "Compare {$refLabel} across all {$reference['vendors']} vendors",
                'url' => route('compare.compound', ['slug' => $reference['compare']], false),
            ];
        }

        $name = (string) $brand->name;
        $adjective = self::ADJECTIVES[trim($country)] ?? null;

        return [
            'heading' => $adjective !== null
                ? "{$name} compared with similar {$adjective} vendors"
                : "{$name} compared with similar vendors in ".self::countryPhrase($country),
            'columns' => $columns,
            'reference_heading' => $refLabel === null ? null : ($anyCodePrice ? "{$refLabel} with code" : "{$refLabel} price"),
            'rows' => $rows,
            'compare' => $compare,
        ];
    }

    /**
     * BPC-157 10mg when this vendor and at least one other list it as a
     * single vial; otherwise the single vial this vendor lists that most
     * of the others list too, ties to the lower product id. Null when they
     * share none.
     *
     * @param  list<array<string, mixed>>  $vendors  this vendor first
     * @return array{group: string, label: string, compare: ?string, vendors: int}|null
     */
    private static function reference(array $vendors): ?array
    {
        $mine = [];
        foreach ($vendors[0]['slice'] as $id => $entry) {
            if (empty($entry['table'])) {
                continue;
            }
            $group = $entry['cat'].'|'.$entry['size'];
            if (! isset($mine[$group]) || $id < $mine[$group]['id']) {
                $mine[$group] = ['id' => (int) $id, 'entry' => $entry];
            }
        }
        if ($mine === []) {
            return null;
        }

        $listedBy = [];
        foreach (array_slice($vendors, 1) as $v) {
            $groups = [];
            foreach ($v['slice'] as $entry) {
                $groups[$entry['cat'].'|'.$entry['size']] = true;
            }
            foreach (array_keys($groups) as $group) {
                if (isset($mine[$group])) {
                    $listedBy[$group] = ($listedBy[$group] ?? 0) + 1;
                }
            }
        }
        if ($listedBy === []) {
            return null;
        }

        $bpc = PriceRanks::bpc157CategoryId();
        $choice = ($bpc !== null && isset($listedBy[$bpc.'|10'])) ? $bpc.'|10' : null;
        if ($choice === null) {
            $best = null;
            foreach ($listedBy as $group => $count) {
                $candidate = [$count, -$mine[$group]['id']];
                if ($best === null || $candidate > $best[0]) {
                    $best = [$candidate, $group];
                }
            }
            $choice = $best[1];
        }

        $id = $mine[$choice]['id'];
        $entry = $mine[$choice]['entry'];
        $product = Product::query()->with('category:id,name')->find($id, ['id', 'product_category_id']);
        $compound = $product?->category ? trim((string) CompoundDisplay::label(trim((string) $product->category->name))) : '';
        if ($compound === '') {
            return null;
        }

        return [
            'group' => $choice,
            'label' => $compound.' '.$entry['size'].'mg',
            'compare' => $entry['compare'] ?? null,
            'vendors' => (int) ($entry['vendors'] ?? 0),
        ];
    }

    /**
     * Each vendor's lowest price for the reference product, after its own
     * active code, in its own currency (all of them sell from $country).
     *
     * @param  list<array<string, mixed>>  $vendors
     * @return array<int, array{label: string, with_code: bool}>
     */
    private static function referencePrices(array $vendors, string $group, string $country): array
    {
        $idsByBrand = [];
        foreach ($vendors as $v) {
            foreach ($v['slice'] as $id => $entry) {
                if ($entry['cat'].'|'.$entry['size'] === $group) {
                    $idsByBrand[(int) $v['brand']->id][] = (int) $id;
                }
            }
        }
        $ids = array_merge(...array_values($idsByBrand ?: [[]]));
        if ($ids === []) {
            return [];
        }
        $products = Product::query()
            ->visible()
            ->where('status', 'active')
            ->whereIn('id', $ids)
            ->get(['id', 'brand_id', 'price', 'discount_price']);

        $out = [];
        foreach ($vendors as $v) {
            $brandId = (int) $v['brand']->id;
            $lowest = null;
            foreach ($products->where('brand_id', $brandId) as $product) {
                $price = (float) $product->price;
                $sale = (float) $product->discount_price;
                $listed = ($sale > 0 && ($price <= 0 || $sale < $price)) ? $sale : $price;
                if ($listed <= 0) {
                    continue;
                }
                $final = VendorCoupon::apply($listed, $v['coupon']);
                if ($lowest === null || $final < $lowest) {
                    $lowest = $final;
                }
            }
            if ($lowest === null) {
                continue;
            }
            [, $symbol] = Currency::forVendor((string) $v['brand']->slug, $country);
            $out[$brandId] = [
                'label' => PriceTable::money($symbol ?: '$', $lowest),
                'with_code' => $v['coupon'] !== null,
            ];
        }

        return $out;
    }

    /** @param  list<array<string, mixed>>  $rows */
    private static function anyValue(array $rows, string $key): bool
    {
        foreach ($rows as $row) {
            if ($row[$key] !== null && $row[$key] !== '') {
                return true;
            }
        }

        return false;
    }

    /** "the United States", "Romania". */
    private static function countryPhrase(string $country): string
    {
        $country = trim($country);
        $needsThe = str_starts_with($country, 'United ')
            || in_array($country, ['Netherlands', 'Czech Republic', 'Philippines', 'Bahamas'], true);

        return ($needsThe ? 'the ' : '').$country;
    }
}
