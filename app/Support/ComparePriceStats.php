<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Per-mg price stats for a compare page, computed from the rows
 * productsForCategory() already returns. No new columns, no FX.
 *
 * A row counts only when every rule below holds. Rules run in order;
 * the first one a row fails is its exclusion reason.
 *
 * 1. currency_code is USD (else non_usd). Currency comes from the vendor
 *    (Currency::forVendor: an override, else the vendor's country), not
 *    from the listing.
 * 2. product_type is Peptide (else kit_or_other_type).
 * 3. Blend / multi-unit check, before the size check (else multi_unit_or_blend).
 * 4. size_mg is one number plus "mg" (else size_unparsable).
 * 5. The listing name contains an mg figure equal to that size
 *    (else no_mg_in_name or name_size_mismatch).
 * 6. $/mg is not below 25% of the median $/mg of the rows left after 1–5
 *    (else below_median_floor).
 * 7. Exact duplicates (vendor, listing name, size, listed price, outbound
 *    product_url) collapse to one row. Collapsed copies are not a named reason.
 * 8. Product ids on the off-category review list (else other).
 *
 * Price basis is the listed price (effective_price): retail after a vendor
 * sale price, before Peptidemap codes.
 */
class ComparePriceStats
{
    /** @var list<int> */
    public const OFF_CATEGORY_REVIEW_IDS = [5918];

    /**
     * Blend check runs before the size check. "vial" is not "vials", so a
     * single-vial name stays eligible. The slash is written as "/" because
     * the pattern is delimited with "#".
     *
     * "cag" is not in this pattern. It is a substring of "cagrilintide"
     * and of "glucagon", so a bare search excluded every single-vial
     * cagrilintide listing. Standalone blend tokens live in
     * BLEND_TOKEN_PATTERN. A "+" only counts when a letter follows it,
     * so "NAD+" stays a single compound. Display names drop pack wording
     * ("Cagrilintide (10mg)" can be a 10-pack), so the same check also
     * runs on the raw vendor name and on the slug with hyphens read as
     * spaces. "vial" is still not "vials".
     */
    private const MULTI_UNIT_PATTERN = '#(pack|kit|vials|bundle|box|×|\bx\s*\d|\d\s*x\s*\d|mgx|pen\b|blend|/|mix|tablet|bulk)#iu';

    /**
     * A name that ends in "/ 1 vial" or "/vial" ("FOXO4-DRI — 10mg / 1 vial",
     * "MOTS-C 40 mg/vial") is priced per vial. That ending is removed before
     * MULTI_UNIT_PATTERN runs, so its slash is not read as a blend. Every
     * other slash still counts: sizes ("5mg/10mg/15mg"), blends
     * ("BPC-157/TB-500"), and a vial count ("10mg / 2 vials"). "per vial"
     * has no slash, so it already passed.
     */
    private const PER_VIAL_SUFFIX_PATTERN = '#\s*/\s*(?:1\s*)?vial\s*$#iu';

    /**
     * Whole-word blend markers. Boundaries keep these from matching
     * inside "cagrilintide" or "glucagon". Separators cover Cagri-Sema,
     * Cagri Sema, and Cagrilintide Semaglutide, not only CagriSema.
     * Bare "cag" is not in this pattern: "CAG 5mg" is a single compound.
     */
    private const BLEND_TOKEN_PATTERN = '#\b(?:cagri[\s_-]*sema(?:glutide)?|cagrilintide[\s_-]*sema(?:glutide)?)\b#iu';

    /**
     * "cag" is a blend only when it sits next to another compound
     * ("Reta Cag", "Cag/Sema", "Reta + Cag"). "CAG 5mg" and "Cag 10mg"
     * have no neighbor compound, so they stay single vials.
     */
    private const CAG_BESIDE_COMPOUND_PATTERN = '#\b(?:reta(?:trutide)?|sema(?:glutide)?|tirz(?:epatide)?|glp\d*r?)\b[\s_+&./-]*\bcag(?:ri)?\b|\bcag(?:ri)?\b[\s_+&./-]*\b(?:reta(?:trutide)?|sema(?:glutide)?|tirz(?:epatide)?|glp\d*r?)\b#iu';

    /**
     * Two compounds joined by +, &, or "and". The character after the
     * join must be a letter, so "NAD+" alone and "20mg & 40mg" are not
     * blends. The left side may be the "+" in "NAD+" ("NAD+ & NMN") or
     * a digit ("BPC-157 and TB-500").
     */
    private const COMPOUND_JOIN_PATTERN = '#(?:[[:alnum:]]|\+)\s*(?:\+|\&|\band\b)\s*[[:alpha:]]#iu';

    /**
     * GLP-1 / GIP / Glucagon written without slashes, including the
     * slug form "1gipglucagon". A lone "Glucagon 10mg" has no GLP or
     * GIP marker, so it stays a single vial.
     */
    private const GLUCAGON_BLEND_PATTERN = '#gip[\s_-]*glucagon|\b(?:glp|gip)\b[\w\s().+\-]*\bglucagon\b|\bglucagon\b[\w\s().+\-]*\b(?:glp|gip)\b#iu';

    /**
     * One accessory rule, on the display name, the raw name, and the slug:
     * "+ BAC" or "+BAC" is a bacteriostatic-water bundle and is excluded.
     */
    private const BAC_ACCESSORY_PATTERN = '#\+\s*bac\b#iu';

    private const SIZE_PATTERN = '/^\s*(\d+(?:\.\d+)?)\s*mg\s*$/i';

    private const NAME_MG_PATTERN = '/(\d+(?:\.\d+)?)\s*mg/iu';

    /** @var list<string> */
    private const REASON_KEYS = [
        'non_usd',
        'kit_or_other_type',
        'multi_unit_or_blend',
        'size_unparsable',
        'no_mg_in_name',
        'name_size_mismatch',
        'below_median_floor',
        'other',
    ];

    /**
     * @param  Collection<int, array<string, mixed>>|array<int, array<string, mixed>>  $products
     * @return array<string, mixed>
     */
    public static function fromProducts(Collection|array $products): array
    {
        $rows = $products instanceof Collection ? $products->all() : array_values($products);

        $reasons = array_fill_keys(self::REASON_KEYS, 0);
        $currencies = [];
        $vendors = [];
        $candidates = [];

        foreach ($rows as $product) {
            if ($product instanceof \Illuminate\Contracts\Support\Arrayable) {
                $product = $product->toArray();
            }
            $product = (array) $product;

            $code = strtoupper(trim((string) ($product['currency_code'] ?? '')));
            if ($code !== '' && ! in_array($code, $currencies, true)) {
                $currencies[] = $code;
            }

            $vendor = trim((string) ($product['brand_name'] ?? ''));
            if ($vendor !== '') {
                $vendors[$vendor] = true;
            }

            $reason = self::exclusionReason($product);
            if ($reason !== null) {
                $reasons[$reason]++;
                continue;
            }

            $candidates[] = self::eligibleRow($product);
        }

        $medianForFloor = self::median(array_column($candidates, 'usd_per_mg'));
        $floor = $medianForFloor === null ? null : $medianForFloor * 0.25;
        $afterFloor = [];
        foreach ($candidates as $row) {
            if ($floor !== null && $row['usd_per_mg'] < $floor) {
                $reasons['below_median_floor']++;
                continue;
            }
            $afterFloor[] = $row;
        }

        $afterReview = [];
        foreach ($afterFloor as $row) {
            if (in_array((int) $row['id'], self::OFF_CATEGORY_REVIEW_IDS, true)) {
                $reasons['other']++;
                continue;
            }
            $afterReview[] = $row;
        }

        $seen = [];
        $eligible = [];
        foreach ($afterReview as $row) {
            $key = implode("\x1e", [
                $row['vendor'],
                $row['listing'],
                (string) $row['size_mg'],
                number_format($row['listed_usd'], 2, '.', ''),
                $row['outbound_url'],
            ]);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            unset($row['outbound_url']);
            $eligible[] = $row;
        }

        usort($eligible, function (array $a, array $b): int {
            $cmp = $a['usd_per_mg'] <=> $b['usd_per_mg'];
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcasecmp($a['vendor'], $b['vendor']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcasecmp($a['listing'], $b['listing']);
        });

        $listingCount = count($rows);
        $eligibleCount = count($eligible);

        return [
            'listing_count' => $listingCount,
            'vendor_count' => count($vendors),
            'per_mg' => [
                'eligible_count' => $eligibleCount,
                'eligible_vendor_count' => self::uniqueVendors($eligible),
                'excluded_count' => $listingCount - $eligibleCount,
                'excluded_reasons' => $reasons,
                'lowest' => $eligible === [] ? null : self::lowestPerMg($eligible[0]),
                'median_usd_per_mg' => self::median(array_column($eligible, 'usd_per_mg')),
                'rows' => $eligible,
            ],
            'lowest_single_vial_listed' => self::lowestSingleVial($eligible),
            'common_sizes' => self::commonSizes($eligible),
            'currencies_present' => $currencies,
        ];
    }

    /**
     * Footnote sentences for the summary strip and the per-mg table.
     * Tokens are filled from the stats array. prices_updated_human is the
     * same "last checked" string the page shows elsewhere; null (no listing
     * has a price import date) drops the "Prices last checked" sentence.
     *
     * @param  array<string, mixed>  $stats
     * @return array{summary: string, table: string}
     */
    public static function footnotes(array $stats, ?string $pricesUpdatedHuman): array
    {
        $checked = $pricesUpdatedHuman !== null && $pricesUpdatedHuman !== ''
            ? " Prices last checked {$pricesUpdatedHuman}."
            : '';
        $reasons = $stats['per_mg']['excluded_reasons'];
        $eligible = (int) $stats['per_mg']['eligible_count'];
        $listings = (int) $stats['listing_count'];
        $unconfirmed = (int) $reasons['no_mg_in_name']
            + (int) $reasons['name_size_mismatch']
            + (int) $reasons['size_unparsable'];
        $other = (int) $reasons['other'];
        $otherNoun = $other === 1 ? 'listing' : 'listings';

        return [
            'summary' => "Per-mg figures use USD single-vial listings whose size we could confirm ({$eligible} of {$listings} listings). Multi-vial kits, blends, pens, non-USD listings, and rows without a confirmed vial size are left out of per-mg math but stay in the full table.{$checked} Listed prices come from vendor catalogs and can change at any time.",
            'table' => "{$eligible} of {$listings} listings are included. Left out of per-mg math: {$reasons['multi_unit_or_blend']} multi-vial or blend listings, {$reasons['non_usd']} non-USD listings, {$unconfirmed} listings without a confirmed vial size, {$reasons['kit_or_other_type']} kits, pens, or other formats, and {$other} {$otherNoun} awaiting a category review.{$checked}",
        ];
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private static function exclusionReason(array $product): ?string
    {
        $code = strtoupper(trim((string) ($product['currency_code'] ?? '')));
        if ($code !== 'USD') {
            return 'non_usd';
        }

        if (($product['product_type'] ?? null) !== 'Peptide') {
            return 'kit_or_other_type';
        }

        $name = (string) ($product['name'] ?? '');
        $rawName = trim((string) ($product['raw_name'] ?? ''));
        $slugText = str_replace('-', ' ', trim((string) ($product['slug'] ?? '')));
        $sizeRaw = (string) ($product['size_mg'] ?? '');
        if (
            self::isMultiUnitOrBlend($name)
            || ($rawName !== '' && self::isMultiUnitOrBlend($rawName))
            || ($slugText !== '' && self::isMultiUnitOrBlend($slugText))
            || str_contains($sizeRaw, '/')
        ) {
            return 'multi_unit_or_blend';
        }

        if (! preg_match(self::SIZE_PATTERN, $sizeRaw, $sizeMatch)) {
            return 'size_unparsable';
        }

        $size = (float) $sizeMatch[1];
        if ($size <= 0) {
            return 'size_unparsable';
        }

        $listed = round((float) ($product['effective_price'] ?? 0), 2);
        if ($listed <= 0) {
            return 'size_unparsable';
        }

        $found = preg_match_all(self::NAME_MG_PATTERN, $name, $nameMatches);
        if (! $found) {
            return 'no_mg_in_name';
        }

        foreach ($nameMatches[1] as $figure) {
            if (abs((float) $figure - $size) < 0.001) {
                return null;
            }
        }

        return 'name_size_mismatch';
    }

    /**
     * Milligrams in a single-compound size string: "10mg", "10 mg",
     * "500mcg", "1g", or a bare legacy number read as mg. Null for blends
     * ("10mg/3mg"), volumes, IU, and anything else unparsable.
     */
    public static function parseSizeMg(?string $size): ?float
    {
        $s = strtolower(trim((string) $size));
        if ($s === '' || str_contains($s, '/')) {
            return null;
        }
        if (preg_match('/^(\d+(?:\.\d+)?)$/', $s, $bare)) {
            $n = (float) $bare[1];

            return $n > 0 ? $n : null;
        }
        if (! preg_match('/^(\d+(?:\.\d+)?)\s*(mg|mcg|g)$/', $s, $m)) {
            return null;
        }
        $n = (float) $m[1];
        if ($n <= 0) {
            return null;
        }

        return match ($m[2]) {
            'mcg' => $n / 1000,
            'g' => $n * 1000,
            default => $n,
        };
    }

    /**
     * True when a listing's price does not map to one vial of its stated
     * size: non-vial formats (capsules, sprays, kits, pens) and the same
     * pack / blend / bundle signals the per-mg stats use.
     *
     * @param  array<string, mixed>  $row
     */
    public static function isMultiUnitListing(array $row): bool
    {
        $type = $row['product_type'] ?? null;
        if ($type !== null && $type !== '' && $type !== 'Peptide') {
            return true;
        }
        $name = (string) ($row['name'] ?? '');
        $rawName = trim((string) ($row['raw_name'] ?? ''));
        $slugText = str_replace('-', ' ', trim((string) ($row['slug'] ?? '')));

        return self::isMultiUnitOrBlend($name)
            || ($rawName !== '' && self::isMultiUnitOrBlend($rawName))
            || ($slugText !== '' && self::isMultiUnitOrBlend($slugText));
    }

    private static function isMultiUnitOrBlend(string $name): bool
    {
        $packName = preg_replace(self::PER_VIAL_SUFFIX_PATTERN, '', $name) ?? $name;

        return preg_match(self::MULTI_UNIT_PATTERN, $packName) === 1
            || preg_match(self::BLEND_TOKEN_PATTERN, $name) === 1
            || preg_match(self::CAG_BESIDE_COMPOUND_PATTERN, $name) === 1
            || preg_match(self::COMPOUND_JOIN_PATTERN, $name) === 1
            || preg_match(self::GLUCAGON_BLEND_PATTERN, $name) === 1
            || preg_match(self::BAC_ACCESSORY_PATTERN, $name) === 1;
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private static function eligibleRow(array $product): array
    {
        preg_match(self::SIZE_PATTERN, (string) $product['size_mg'], $sizeMatch);
        $size = (float) $sizeMatch[1];
        $sizeMg = abs($size - round($size)) < 0.001 ? (int) round($size) : $size;
        $listed = round((float) $product['effective_price'], 2);
        $perMg = round($listed / $size, 2);
        $brandSlug = (string) ($product['brand_slug'] ?? '');
        $slug = (string) ($product['slug'] ?? '');
        $id = $product['id'] ?? '';

        return [
            'id' => $id,
            'vendor' => trim((string) ($product['brand_name'] ?? '')),
            'brand_slug' => $brandSlug,
            'listing' => (string) ($product['name'] ?? ''),
            'size_mg' => $sizeMg,
            'listed_usd' => $listed,
            'usd_per_mg' => $perMg,
            'currency_code' => 'USD',
            'url' => "/product/{$brandSlug}/{$slug}/{$id}",
            'outbound_url' => trim((string) ($product['product_url'] ?? '')),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function lowestPerMg(array $row): array
    {
        return [
            'usd_per_mg' => $row['usd_per_mg'],
            'vendor' => $row['vendor'],
            'listing' => $row['listing'],
            'size_mg' => $row['size_mg'],
            'listed_usd' => $row['listed_usd'],
            'url' => $row['url'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $eligible
     * @return array<string, mixed>|null
     */
    private static function lowestSingleVial(array $eligible): ?array
    {
        if ($eligible === []) {
            return null;
        }

        $byPrice = $eligible;
        usort($byPrice, function (array $a, array $b): int {
            $cmp = $a['listed_usd'] <=> $b['listed_usd'];
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcasecmp($a['vendor'], $b['vendor']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcasecmp($a['listing'], $b['listing']);
        });

        $row = $byPrice[0];

        return [
            'listed_usd' => $row['listed_usd'],
            'size_mg' => $row['size_mg'],
            'vendor' => $row['vendor'],
            'url' => $row['url'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $eligible
     * @return list<array<string, mixed>>
     */
    private static function commonSizes(array $eligible): array
    {
        $groups = [];
        foreach ($eligible as $row) {
            $size = $row['size_mg'];
            if (! isset($groups[$size])) {
                $groups[$size] = [
                    'size_mg' => $size,
                    'listings' => 0,
                    'vendors' => [],
                    'prices' => [],
                ];
            }
            $groups[$size]['listings']++;
            $groups[$size]['vendors'][$row['vendor']] = true;
            $groups[$size]['prices'][] = $row['listed_usd'];
        }

        $out = [];
        foreach ($groups as $group) {
            $out[] = [
                'size_mg' => $group['size_mg'],
                'listings' => $group['listings'],
                'vendors' => count($group['vendors']),
                'min_listed_usd' => min($group['prices']),
                'median_listed_usd' => self::median($group['prices']),
            ];
        }

        usort($out, function (array $a, array $b): int {
            $cmp = $b['listings'] <=> $a['listings'];
            if ($cmp !== 0) {
                return $cmp;
            }

            return $a['size_mg'] <=> $b['size_mg'];
        });

        return array_slice($out, 0, 3);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private static function uniqueVendors(array $rows): int
    {
        $vendors = [];
        foreach ($rows as $row) {
            if ($row['vendor'] !== '') {
                $vendors[$row['vendor']] = true;
            }
        }

        return count($vendors);
    }

    /**
     * @param  list<float|int>  $values
     */
    private static function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        sort($values, SORT_NUMERIC);
        $count = count($values);
        $mid = intdiv($count, 2);
        if ($count % 2 === 1) {
            return round((float) $values[$mid], 2);
        }

        return round(((float) $values[$mid - 1] + (float) $values[$mid]) / 2, 2);
    }
}
