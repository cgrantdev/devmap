<?php

namespace App\Support\VendorPage;

use App\Models\Brand;
use App\Models\CategoryAlias;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\ComparePriceStats;
use App\Support\CompareSlug;
use App\Support\Currency;
use App\Support\EncyclopediaSlug;
use App\Support\FrontendCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Every single-vial listing on Peptidemap, worked out once and cached, for
 * the vendor page (Advantage Collective spec, Dec 7 2026, sections 3, 4
 * and 10.2). A vendor page reads its own slice; it never scans the
 * catalog or runs a query per product.
 *
 * Per listing:
 *
 * - share: how many listings share its compound and size (any currency,
 *   repeat rows counted once). Orders the price table and the default
 *   product sort.
 * - lead: a single vial whose own name or URL names its compound. These
 *   open the default product sort.
 * - table: lead, and not a compound the vendor labels its own way
 *   (Product::VENDOR_LABEL_COMPOUNDS). These fill the price table.
 * - rank / n: "#rank of n listings" among the listings its compare page
 *   counts for that size: the same rules as the compare page's per-mg
 *   figures (ComparePriceStats: USD, single vial, confirmed size, the 25%
 *   price floor, repeat rows once), ranked by the price after each
 *   vendor's active code, cheapest #1, equal prices sharing a rank.
 *   One more like-for-like check: a listing only counts when its own name
 *   or URL names the compound (or a saved alias of it), so a listing filed
 *   under the wrong compound or a blend sold under a brand name never sets
 *   another vendor's rank. Null when no reliable rank exists.
 * - compare: the /compare/{slug} page that lists it, or null.
 *
 * Rebuilt at least every MAX_AGE seconds, and MIN_AGE seconds after a
 * brand, product, vendor setting or promotion is saved (the frontend cache
 * version) or a boost code ends. A stale index is served once more while
 * the next one builds after the response is sent.
 */
final class PriceRanks
{
    public const MAX_AGE = 900;

    public const MIN_AGE = 90;

    private const META_KEY = 'vendor-page:ranks:meta:v1';

    private const SLICE_PREFIX = 'vendor-page:ranks:v1:';

    private const LOCK_KEY = 'vendor-page:ranks:lock';

    private const SIZE_PATTERN = '/^\s*(\d+(?:\.\d+)?)\s*mg\s*$/i';

    private const NAME_MG_PATTERN = '/(\d+(?:\.\d+)?)\s*mg/iu';

    /**
     * /compare/{slug} sends these slugs to another page (CompareController
     * VS_SIDE_ALIASES), so a listing under one of them is not on the page
     * the slug opens and gets no rank.
     */
    private const REDIRECTED_COMPARE_SLUGS = ['reta', 'pt-141', 'pt141', 'klow'];

    private static bool $rebuildQueued = false;

    /**
     * This vendor's single-vial listings, keyed by product id.
     *
     * @return array<int, array{cat: int, size: string, share: int, vendors: int, lead: bool, table: bool, rank: ?int, n: ?int, compare: ?string}>
     */
    public static function forBrand(int $brandId): array
    {
        $meta = self::meta();
        if ($meta === null) {
            return [];
        }
        $slice = Cache::get(self::SLICE_PREFIX.$meta['build'].':b'.$brandId);

        return is_array($slice) ? $slice : [];
    }

    /** The BPC-157 category whose compare page lists it (section 4). */
    public static function bpc157CategoryId(): ?int
    {
        $meta = self::meta();

        return $meta['bpc157'] ?? null;
    }

    /** "10", "2.5": the size key a slice entry carries. */
    public static function sizeKey(float $mg): string
    {
        if (abs($mg - round($mg)) < 0.001) {
            return (string) (int) round($mg);
        }

        return rtrim(rtrim(number_format($mg, 3, '.', ''), '0'), '.');
    }

    /**
     * The mg size of a single-vial listing row, or null. The rules of
     * ComparePriceStats 2 to 5 in order: product type Peptide, no pack,
     * kit or blend signal in the display name, the vendor's name or the
     * URL, one "N mg" size, and the same mg figure in the display name.
     *
     * @param  array<string, mixed>  $row  name (display name), raw_name, slug, product_type, size_mg, effective_price
     */
    public static function singleVialSize(array $row): ?float
    {
        if (($row['product_type'] ?? null) !== 'Peptide' || ComparePriceStats::isMultiUnitListing($row)) {
            return null;
        }
        $sizeRaw = (string) ($row['size_mg'] ?? '');
        if (str_contains($sizeRaw, '/') || ! preg_match(self::SIZE_PATTERN, $sizeRaw, $sizeMatch)) {
            return null;
        }
        $size = (float) $sizeMatch[1];
        if ($size <= 0 || round((float) ($row['effective_price'] ?? 0), 2) <= 0) {
            return null;
        }
        if (! preg_match_all(self::NAME_MG_PATTERN, (string) ($row['name'] ?? ''), $nameMatches)) {
            return null;
        }
        foreach ($nameMatches[1] as $figure) {
            if (abs((float) $figure - $size) < 0.001) {
                return $size;
            }
        }

        return null;
    }

    /**
     * Whether the vendor's own name or the listing URL names the compound.
     * 'strict': the compound's name, or a saved alias that is a plain word
     * (no digits, so a vendor code such as "MTS-31" saved as an alias does
     * not count). 'any': any saved alias as well.
     *
     * @param  array{plain: list<array{0: string, 1: bool}>, regex: list<string>}  $aliases
     * @return array{strict: bool, any: bool}
     */
    public static function namesCompound(string $rawName, string $slug, string $compound, array $aliases): array
    {
        $haystacks = array_values(array_filter([self::norm($rawName), self::norm($slug)]));
        $contains = function (string $needle) use ($haystacks): bool {
            if (strlen($needle) < 2) {
                return false;
            }
            foreach ($haystacks as $hay) {
                if (str_contains($hay, $needle)) {
                    return true;
                }
            }

            return false;
        };

        $strict = $contains(self::norm($compound));
        $any = $strict;
        foreach ($aliases['plain'] ?? [] as [$alias, $wordOnly]) {
            if ($strict && $any) {
                break;
            }
            if ($contains($alias)) {
                $any = true;
                if ($wordOnly) {
                    $strict = true;
                }
            }
        }
        if (! $any) {
            $lower = strtolower($rawName);
            foreach ($aliases['regex'] ?? [] as $pattern) {
                if (@preg_match($pattern, $lower) === 1) {
                    $any = true;
                    break;
                }
            }
        }

        return ['strict' => $strict, 'any' => $any];
    }

    /** Lowercase letters and digits only: "BPC-157" and "bpc 157" match. */
    public static function norm(string $text): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower($text)) ?? '';
    }

    /** Drops the cached index, for tests and after a bulk import. */
    public static function forget(): void
    {
        Cache::forget(self::META_KEY);
        self::$rebuildQueued = false;
    }

    /**
     * The current index's metadata, building it when there is none.
     *
     * @return array{build: string, built_at: int, version: int, expires_at: ?int, bpc157: ?int}|null
     */
    private static function meta(): ?array
    {
        $meta = Cache::get(self::META_KEY);
        if (! is_array($meta) || ! isset($meta['build'], $meta['built_at'])) {
            return self::rebuild();
        }

        $now = time();
        $age = $now - (int) $meta['built_at'];
        $changed = (int) ($meta['version'] ?? 0) !== FrontendCache::version();
        $codeEnded = ($meta['expires_at'] ?? null) !== null && $now >= (int) $meta['expires_at'];
        $stale = $age >= self::MAX_AGE || (($changed || $codeEnded) && $age >= self::MIN_AGE);
        if ($stale && ! self::$rebuildQueued) {
            self::$rebuildQueued = true;
            app()->terminating(function () {
                self::rebuild();
            });
        }

        return $meta;
    }

    /** Builds and stores a new index under a lock. Null when it cannot. */
    private static function rebuild(): ?array
    {
        $lock = null;
        try {
            $lock = Cache::lock(self::LOCK_KEY, 300);
            if (! $lock->get()) {
                // Another request is building it; this page renders without.
                return null;
            }
        } catch (\Throwable $e) {
            // A cache store without locks builds without one.
            $lock = null;
        }

        try {
            return self::store(self::build());
        } catch (\Throwable $e) {
            report($e);

            return null;
        } finally {
            try {
                $lock?->release();
            } catch (\Throwable) {
                // The lock times out on its own.
            }
        }
    }

    /**
     * @param  array{brands: array<int, array<int, array<string, mixed>>>, bpc157: ?int, expires_at: ?int, version: int}  $built
     */
    private static function store(array $built): array
    {
        $build = substr(md5(uniqid('', true)), 0, 12);
        $ttl = self::MAX_AGE * 4;
        foreach ($built['brands'] as $brandId => $slice) {
            Cache::put(self::SLICE_PREFIX.$build.':b'.$brandId, $slice, $ttl);
        }
        $meta = [
            'build' => $build,
            'built_at' => time(),
            'version' => $built['version'],
            'expires_at' => $built['expires_at'],
            'bpc157' => $built['bpc157'],
        ];
        Cache::put(self::META_KEY, $meta, $ttl);

        return $meta;
    }

    /**
     * One pass over every visible, active, priced listing of an active
     * vendor (the compare pages' listing set).
     */
    private static function build(): array
    {
        $version = FrontendCache::version();

        $brands = Brand::query()
            ->where('is_active', true)
            ->with([
                'vendorSetting' => fn ($q) => $q->select(['id', 'brand_id', 'location_id', ...VendorCoupon::COLUMNS]),
                'vendorSetting.location:id,name',
            ])
            ->get(['id', 'name', 'slug', 'is_active'])
            ->keyBy('id');

        $vendor = [];
        $expiresAt = null;
        foreach ($brands as $brand) {
            $vs = $brand->vendorSetting;
            [$currency] = Currency::forVendor($brand->slug, $vs?->location?->name);
            $vendor[$brand->id] = [
                'name' => (string) $brand->name,
                'slug' => (string) $brand->slug,
                'currency' => $currency,
                'coupon' => VendorCoupon::active($vs),
            ];
            $ends = $vs?->coupon_boost_expires_at;
            if ($ends instanceof \DateTimeInterface && $ends->getTimestamp() > time()
                && ($expiresAt === null || $ends->getTimestamp() < $expiresAt)) {
                $expiresAt = $ends->getTimestamp();
            }
        }

        $categories = ProductCategory::query()->get(['id', 'name', 'slug', 'is_active'])->keyBy('id');
        $aliases = self::aliases();

        // Per listing: [brand, cat, size key, lead, table].
        $info = [];
        // Repeat rows (same vendor, URL, size and price) count once.
        $seen = [];
        $shares = [];
        $groupVendors = [];
        // Compare-page rows per category, for ComparePriceStats.
        $rankRows = [];
        $compareSlugs = [];

        Product::query()
            ->visible()
            ->where('status', 'active')
            ->where(function ($q) {
                $q->where('discount_price', '>', 0)
                    ->orWhere(function ($qq) {
                        $qq->whereNull('discount_price')->where('price', '>', 0);
                    });
            })
            ->whereNotNull('product_category_id')
            ->select([
                'products.id',
                'products.name',
                'products.slug',
                'products.product_type',
                'products.size_mg',
                'products.price',
                'products.discount_price',
                'products.brand_id',
                'products.product_category_id',
                'products.product_url',
            ])
            ->chunkById(1000, function ($chunk) use (
                &$info, &$seen, &$shares, &$groupVendors, &$rankRows, &$compareSlugs,
                $vendor, $categories, $aliases
            ) {
                foreach ($chunk as $product) {
                    $brandId = (int) $product->brand_id;
                    $category = $categories->get((int) $product->product_category_id);
                    if (! isset($vendor[$brandId]) || ! $category || ! $category->is_active) {
                        continue;
                    }
                    $product->setRelation('category', $category);

                    $price = (float) $product->price;
                    $sale = (float) $product->discount_price;
                    $listed = ($product->discount_price && $sale < $price) ? $sale : $price;
                    $row = [
                        'id' => (int) $product->id,
                        'name' => (string) $product->display_name,
                        'raw_name' => (string) $product->name,
                        'slug' => (string) $product->slug,
                        'product_type' => $product->product_type,
                        'size_mg' => $product->size_mg,
                        'effective_price' => $listed,
                        'currency_code' => $vendor[$brandId]['currency'],
                        'brand_name' => $vendor[$brandId]['name'],
                        'brand_slug' => $vendor[$brandId]['slug'],
                        'product_url' => (string) $product->product_url,
                    ];

                    $size = self::singleVialSize($row);
                    if ($size === null) {
                        continue;
                    }
                    $names = self::namesCompound(
                        $row['raw_name'],
                        str_replace('-', ' ', $row['slug']),
                        (string) $category->name,
                        $aliases[(int) $category->id] ?? ['plain' => [], 'regex' => []]
                    );
                    if (! $names['any']) {
                        continue;
                    }

                    $sizeKey = self::sizeKey($size);
                    $group = $category->id.'|'.$sizeKey;
                    $info[$row['id']] = [
                        'brand' => $brandId,
                        'cat' => (int) $category->id,
                        'size' => $sizeKey,
                        'lead' => $names['strict'],
                        'table' => $names['strict'] && ! in_array(trim((string) $category->name), Product::VENDOR_LABEL_COMPOUNDS, true),
                    ];

                    $url = strtolower(trim($row['product_url']));
                    $repeatKey = $url !== '' ? implode("\x1e", [$brandId, $url, $sizeKey, number_format($listed, 2, '.', '')]) : null;
                    if ($repeatKey === null || ! isset($seen[$repeatKey])) {
                        if ($repeatKey !== null) {
                            $seen[$repeatKey] = true;
                        }
                        $shares[$group] = ($shares[$group] ?? 0) + 1;
                        $groupVendors[$group][$brandId] = true;
                    }

                    if (! array_key_exists($category->id, $compareSlugs)) {
                        $compareSlugs[$category->id] = self::compareSlugFor($category);
                    }
                    if ($compareSlugs[$category->id] !== null && $row['currency_code'] === 'USD') {
                        $row['final_price'] = VendorCoupon::apply($listed, $vendor[$brandId]['coupon']);
                        $rankRows[(int) $category->id][] = $row;
                    }
                }
            }, 'products.id', 'id');

        // Ranks per compare page and size.
        $ranks = [];
        foreach ($rankRows as $categoryId => $rows) {
            // The compare page orders rows cheapest first before its stats,
            // so a repeat row collapses onto the cheapest copy.
            usort($rows, fn ($a, $b) => [$a['final_price'], $a['id']] <=> [$b['final_price'], $b['id']]);
            $stats = ComparePriceStats::fromProducts($rows);
            $byId = [];
            foreach ($rows as $row) {
                $byId[$row['id']] = $row;
            }

            $counted = [];
            $countedKeys = [];
            foreach ($stats['per_mg']['rows'] as $eligible) {
                $id = (int) $eligible['id'];
                if (! isset($info[$id], $byId[$id])) {
                    continue;
                }
                $sizeKey = self::sizeKey((float) $eligible['size_mg']);
                $cents = (int) round($byId[$id]['final_price'] * 100);
                $counted[$sizeKey][] = $cents;
                $countedKeys[self::repeatKey($byId[$id], $sizeKey)] = true;
            }

            foreach ($counted as $sizeKey => $prices) {
                sort($prices, SORT_NUMERIC);
                $counted[$sizeKey] = $prices;
            }

            foreach ($rows as $row) {
                $id = $row['id'];
                if (! isset($info[$id])) {
                    continue;
                }
                $sizeKey = $info[$id]['size'];
                // A repeat of a counted row ranks with it.
                if (! isset($countedKeys[self::repeatKey($row, $sizeKey)], $counted[$sizeKey])) {
                    continue;
                }
                $cents = (int) round($row['final_price'] * 100);
                $prices = $counted[$sizeKey];
                $below = 0;
                foreach ($prices as $p) {
                    if ($p >= $cents) {
                        break;
                    }
                    $below++;
                }
                $ranks[$id] = ['rank' => $below + 1, 'n' => count($prices)];
            }
        }

        $slices = [];
        foreach (array_keys($vendor) as $brandId) {
            $slices[$brandId] = [];
        }
        foreach ($info as $id => $entry) {
            $group = $entry['cat'].'|'.$entry['size'];
            $slices[$entry['brand']][$id] = [
                'cat' => $entry['cat'],
                'size' => $entry['size'],
                'share' => (int) ($shares[$group] ?? 1),
                'vendors' => isset($groupVendors[$group]) ? count($groupVendors[$group]) : 1,
                'lead' => $entry['lead'],
                'table' => $entry['table'],
                'rank' => $ranks[$id]['rank'] ?? null,
                'n' => $ranks[$id]['n'] ?? null,
                'compare' => $compareSlugs[$entry['cat']] ?? null,
            ];
        }

        $bpc = ProductCategory::findForCompareSlug('bpc-157');

        return [
            'brands' => $slices,
            'bpc157' => ($bpc && self::compareSlugFor($bpc) === 'bpc-157') ? (int) $bpc->id : null,
            'expires_at' => $expiresAt,
            'version' => $version,
        ];
    }

    /**
     * The compare slug whose page lists this category's listings: the
     * category is that page's owner and the slug does not redirect.
     */
    private static function compareSlugFor(ProductCategory $category): ?string
    {
        if (! $category->is_active) {
            return null;
        }
        $slug = CompareSlug::canonical($category->slug);
        if ($slug === null || in_array($slug, self::REDIRECTED_COMPARE_SLUGS, true)) {
            return null;
        }
        if ($slug !== 'elamipretide' && EncyclopediaSlug::publicSlug($slug) === 'elamipretide') {
            return null;
        }
        $owner = ProductCategory::findForCompareSlug($slug);

        return ($owner && (int) $owner->id === (int) $category->id) ? $slug : null;
    }

    /** Vendor, listing, size, price and URL: ComparePriceStats' repeat key. */
    private static function repeatKey(array $row, string $sizeKey): string
    {
        return implode("\x1e", [
            trim((string) $row['brand_name']),
            (string) $row['name'],
            $sizeKey,
            number_format(round((float) $row['effective_price'], 2), 2, '.', ''),
            trim((string) $row['product_url']),
        ]);
    }

    /**
     * Saved category aliases, per category: plain keywords (normalized,
     * with whether they are a word without digits) and /regex/i keywords.
     *
     * @return array<int, array{plain: list<array{0: string, 1: bool}>, regex: list<string>}>
     */
    private static function aliases(): array
    {
        if (! Schema::hasTable('category_aliases')) {
            return [];
        }
        $out = [];
        foreach (CategoryAlias::query()->get(['product_category_id', 'keyword']) as $alias) {
            $keyword = trim((string) $alias->keyword);
            $categoryId = (int) $alias->product_category_id;
            if ($keyword === '') {
                continue;
            }
            $out[$categoryId] ??= ['plain' => [], 'regex' => []];
            if (str_starts_with($keyword, '/') && str_ends_with($keyword, '/i')) {
                $out[$categoryId]['regex'][] = $keyword;

                continue;
            }
            $norm = self::norm($keyword);
            if (strlen($norm) >= 2) {
                $wordOnly = ! preg_match('/\d/', $norm) && strlen($norm) >= 4;
                $out[$categoryId]['plain'][] = [$norm, $wordOnly];
            }
        }

        return $out;
    }
}
