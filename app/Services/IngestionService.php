<?php

namespace App\Services;

use App\Services\Catalog\ProductListReader;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ScrapedProduct;
use App\Models\ScrapingConfig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Centralizes ingestion: upserts incoming normalized product data into the
 * scraped_products staging table, and promotes staging rows into live products
 * either automatically (for trusted configs) or via admin review.
 *
 * Adapters (CSS scraper, WooCommerce API, XML feed) should normalize their
 * data into the shape accepted by upsertStaged() and call into this service.
 * They should never write to the products table directly.
 */
class IngestionService
{
    /** Category aliases, longest first (see matchCategoryByName). */
    private ?Collection $aliases = null;

    /**
     * Format words in a listing's name and the product type each gives
     * (productTypeFor). The first match wins, so a "Capsule Cream" is a
     * cream. "Lyophilized powder" describes an ordinary vial.
     */
    private const FORMAT_TYPES = [
        'Topical' => '~\b(?:creams?|serums?|lotions?|balms?|shampoos?|topical)\b~iu',
        'Nasal Spray' => '~\b(?:nasal|sprays?|sprayers?|mists?)\b|\batomi[sz]~iu',
        'Capsule' => '~\b(?:capsules?|caps|tablets?|tabs|softgels?)\b|\d\s*(?:count|ct)\b~iu',
        'Pens' => '~\bpens?\b~iu',
        'Other' => '~\braw\b|(?<!lyophilized )(?<!lyophilised )\bpowder\b|strips?\b~iu',
    ];

    /**
     * Upsert a single normalized product into the staging table.
     *
     * $data keys (all optional unless noted):
     *   external_id (string)  - vendor-side unique id (required for stable upsert)
     *   source_url  (string)  - product page URL (fallback dedupe key)
     *   name        (string)  - product name (required)
     *   description (string)
     *   price       (numeric)
     *   discount_price (numeric)
     *   image_url   (string)
     *   stock_status(string)
     *   dosage      (string)
     *   raw_data    (array)
     */
    public function upsertStaged(ScrapingConfig $config, array $data): ?ScrapedProduct
    {
        if (empty($data['name'])) {
            Log::warning('IngestionService: skipping staged product with empty name', [
                'config_id' => $config->id,
            ]);
            return null;
        }

        // Reject rows whose name is clearly an HTML <title> tag rather
        // than a real product name — Julia flagged four such rows from
        // CertaPeptides (Sep 12): the scraper hit /shop/{compound}
        // archive pages, missed the product H1, and cached the
        // browser-tab title (e.g. "Shop Research Peptides | CertaPeptides"
        // or "Semax | CertaPeptides") with an empty price. Two signals
        // that catch the pollution without touching real products:
        //   (a) name begins with "Shop " — WooCommerce shop archive
        //   (b) name ends with " | <VendorName>" AND price is missing —
        //       WordPress default page-title format with no scrape data
        if ($this->looksLikeHtmlPageTitle($data['name'], $config, $data['price'] ?? null)) {
            Log::warning('IngestionService: rejecting HTML-title-shaped row', [
                'config_id' => $config->id,
                'name' => $data['name'],
                'source_url' => $data['source_url'] ?? null,
            ]);
            return null;
        }

        // Reject known non-product line items — checkout add-ons that
        // WooCommerce feeds surface alongside real products. Julia
        // flagged 100 "Ship-Safely Shipping Protection — X.XXmg" rows
        // from Oneday Compounds (Sep 12): the Ship-Safely plugin
        // creates a shipping-insurance variant for every $0.30 price
        // band and each one gets its own product_id in the feed.
        // Match on name substrings that never appear on a real peptide.
        if ($this->looksLikeCheckoutAddon($data['name'])) {
            Log::warning('IngestionService: rejecting checkout-addon row', [
                'config_id' => $config->id,
                'name' => $data['name'],
            ]);
            return null;
        }

        $matchKeys = [
            'scraping_config_id' => $config->id,
        ];

        if (!empty($data['external_id'])) {
            $matchKeys['external_id'] = $data['external_id'];
        } elseif (!empty($data['source_url'])) {
            $matchKeys['source_url'] = $data['source_url'];
        } else {
            $matchKeys['name'] = $data['name'];
        }

        $existing = ScrapedProduct::where($matchKeys)->first();

        $attributes = [
            'scraping_config_id' => $config->id,
            'brand_id' => $config->vendor_id, // vendor_id is treated as brand_id
            'source_type' => $data['source_type'] ?? $config->type ?? ScrapedProduct::SOURCE_CSS_SCRAPE,
            'external_id' => $data['external_id'] ?? null,
            'source_url' => $data['source_url'] ?? null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'price' => $this->normalizePrice($data['price'] ?? null),
            'discount_price' => $this->normalizePrice($data['discount_price'] ?? null),
            'image_url' => $data['image_url'] ?? null,
            'stock_status' => $data['stock_status'] ?? null,
            'dosage' => $data['dosage'] ?? null,
            'raw_data' => $data['raw_data'] ?? null,
            'last_scraped_at' => now(),
        ];

        if ($existing) {
            // Detect price change so analytics / promotion can react
            if ($existing->price !== null && $attributes['price'] !== null
                && (string) $existing->price !== (string) $attributes['price']) {
                $attributes['previous_price'] = $existing->price;
                $attributes['price_changed_at'] = now();
            }

            // Don't overwrite admin overrides
            if (!$existing->manual_override) {
                $existing->fill($attributes)->save();
            }

            $staged = $existing;
        } else {
            $attributes['status'] = ScrapedProduct::STATUS_PENDING;
            $staged = ScrapedProduct::create($attributes);
        }

        // Auto-promote trusted configs
        if ($config->auto_promote) {
            $this->promote($staged);
        }

        return $staged;
    }

    /**
     * URL path patterns we accept as real product pages. Reject anything
     * else (homepages, /shop landings without a slug, /about, /blog,
     * /collections roots) — those were the source of the 404 pollution
     * rows Julia flagged Sep 1 (og:image = vendor logo, no price, name
     * from og:title like "BPC-157 Capsules - Shop").
     */
    // Use ~ as the delimiter — the pattern's char class includes # (fragment
    // separator), which collides with # as the delimiter and produces
    // 'Unknown modifier' errors at runtime.
    private const PRODUCT_URL_PATTERN = '~/(product|products|shop|store|item|p)/[^/?#]+~i';

    public function looksLikeProductUrl(?string $url): bool
    {
        if (!$url) return false;
        return (bool) preg_match(self::PRODUCT_URL_PATTERN, $url);
    }

    /**
     * True when `name` is more plausibly an HTML <title> than a product
     * name. Matches two documented pollution shapes:
     *   - Starts with "Shop " (WooCommerce shop archive default title)
     *   - Ends with " | VendorName" AND the row carries no price — the
     *     WordPress `Post Title | Site Name` fallback picked up when the
     *     scraper couldn't find the product H1. Requiring null price
     *     avoids rejecting legitimate branded SKUs that use " | Vendor".
     */
    /**
     * True when `name` is a WooCommerce checkout add-on (shipping
     * insurance, gift wrap, tips) rather than a real product. These
     * plugins create one product_id per price tier so a peptide feed
     * of ~50 products can grow into ~150 with 100 add-on line items.
     */
    private function looksLikeCheckoutAddon(string $name): bool
    {
        static $patterns = [
            'ship-safely',           // Ship-Safely Shipping Protection plugin
            'shipping protection',   // generic shipping-insurance add-ons
            'shipping insurance',
            'route protection',      // Route.com shipping insurance
            'seel protection',       // Seel shipping/returns coverage
            'chilled shipping',      // cold-pack shipping add-on (NextSelf Labs)
            'cold pack',
            'vial box',              // storage box sold beside the vials
            'gift card',
        ];
        $lower = strtolower($name);
        foreach ($patterns as $needle) {
            if (str_contains($lower, $needle)) return true;
        }
        return false;
    }

    private function looksLikeHtmlPageTitle(string $name, ScrapingConfig $config, mixed $price): bool
    {
        if (preg_match('/^Shop\s+[A-Z]/', $name)) {
            return true;
        }
        $hasPrice = $price !== null && $price !== '' && (float) $price > 0;
        if ($hasPrice) return false;

        $vendorName = $config->vendor_name ?? '';
        if ($vendorName !== '' && preg_match('/\s\|\s' . preg_quote($vendorName, '/') . '\s*$/i', $name)) {
            return true;
        }
        return false;
    }

    /**
     * Run before a list's rows are staged. Sizes that an earlier import
     * wrote onto one listing go their own way.
     *
     * A list with a row for each size and one link for the product (Blank
     * Peptides, Pioneer, Dec 2026) had every size matched to the first
     * size's listing by that link, so the listing showed the first size at
     * the last size's price. The reader now gives each size its own link
     * (ProductListReader::withOwnLinks()). Here the listing stays with the
     * row it was made from (the row with its link, else its name, else its
     * size, else the first row) and the other sizes of that page are
     * unlinked, so promote() lists them as their own products. Rows that
     * still share a link, or sit on different pages, are left as they are.
     *
     * @param  list<array<string, mixed>>  $rows  The list's rows, in the shape upsertStaged() takes.
     * @return int  Rows unlinked from a listing.
     */
    public function separateSizes(ScrapingConfig $config, array $rows): int
    {
        // The list's rows by key, in the list's order.
        $incoming = [];
        foreach ($rows as $row) {
            $key = (string) ($row['external_id'] ?? '');
            if ($key !== '' && !isset($incoming[$key])) {
                $incoming[$key] = $row;
            }
        }
        if (count($incoming) < 2) {
            return 0;
        }

        $staged = collect();
        foreach (array_chunk(array_map('strval', array_keys($incoming)), 400) as $keys) {
            $staged = $staged->concat(
                ScrapedProduct::where('scraping_config_id', $config->id)
                    ->whereNotNull('product_id')
                    ->whereIn('external_id', $keys)
                    ->get()
            );
        }

        $order = array_flip(array_map('strval', array_keys($incoming)));
        $squash = fn (mixed $text) => strtolower(str_replace(' ', '', trim((string) $text)));
        $unlinked = 0;
        foreach ($staged->groupBy('product_id') as $productId => $sharing) {
            if ($sharing->count() < 2) {
                continue;
            }
            $sharing = $sharing->sortBy(fn (ScrapedProduct $row) => $order[(string) $row->external_id] ?? PHP_INT_MAX)->values();
            $linkOf = fn (ScrapedProduct $row) => (string) ($incoming[(string) $row->external_id]['source_url'] ?? '');
            $pageOf = fn (ScrapedProduct $row) => (string) strtok($linkOf($row), '#');
            if ($sharing->map($linkOf)->unique()->count() < 2) {
                continue; // still one link between them
            }
            $product = Product::find($productId);
            if ($product === null) {
                continue;
            }

            $size = $squash($product->size_mg);
            $keeper = $sharing->first(fn (ScrapedProduct $row) => $linkOf($row) !== '' && $linkOf($row) === (string) $product->product_url)
                ?? $sharing->first(fn (ScrapedProduct $row) => (string) ($incoming[(string) $row->external_id]['name'] ?? '') === (string) $product->name)
                ?? ($size !== '' ? $sharing->first(fn (ScrapedProduct $row) => $squash($incoming[(string) $row->external_id]['dosage'] ?? '') === $size) : null)
                ?? $sharing->first();

            foreach ($sharing as $row) {
                // Only another size of the keeper's own page.
                if ($row->is($keeper) || $linkOf($row) === $linkOf($keeper)
                    || $pageOf($row) === '' || $pageOf($row) !== $pageOf($keeper)) {
                    continue;
                }
                $row->product_id = null;
                $row->save();
                $unlinked++;
            }
        }

        if ($unlinked > 0) {
            Log::info('IngestionService: sizes that shared a listing were separated', [
                'config_id' => $config->id,
                'rows_unlinked' => $unlinked,
            ]);
        }

        return $unlinked;
    }

    /**
     * Promote a staged product into the live products table.
     * If the staged row already has a product_id, updates the existing product.
     * Otherwise creates a new Product and links it.
     *
     * Returns null when the staged row fails a sanity check — it gets
     * auto-rejected instead so it can't pollute the live products table.
     * Callers must handle null (StagedProductsController + bulkPromote).
     */
    public function promote(ScrapedProduct $staged): ?Product
    {
        // --- Sanity checks — reject pollution before it lands live -----
        // Colin Sep 1: "it needs a price for sure … and ya, it should
        // probably be /products/ /product/ /shop/ that sorta stuff."
        $hasPrice = ($staged->price !== null && (float) $staged->price > 0)
            || ($staged->discount_price !== null && (float) $staged->discount_price > 0);

        if (!$hasPrice) {
            $this->reject($staged, 'No price — scrape pollution guard');
            return null;
        }

        // Only accept URLs that look like a product detail page. Homepage,
        // /shop landing, /about, /blog, etc. all fail this. Skip the check
        // when the source_url is null (some feeds don't carry it — but that
        // usually means the row came from an authenticated API where the
        // shape is trustworthy, e.g. WooCommerce REST).
        //
        // HTML scrapes only: a feed, a store API or a schema.org Product
        // names its products explicitly, and those stores' URLs need not
        // follow the pattern (Vancouver Island Peptides: /bpc-157-canada.html,
        // so every row from their feed was rejected).
        $scraped = in_array($staged->source_type, [ScrapedProduct::SOURCE_CSS_SCRAPE, ScrapedProduct::SOURCE_PAGE_SCRAPE, null], true);
        if ($scraped && $staged->source_url && !$this->looksLikeProductUrl($staged->source_url)) {
            $this->reject($staged, 'Source URL does not look like a product page: ' . $staged->source_url);
            return null;
        }

        return DB::transaction(function () use ($staged) {
            // Resolve product_category_id (used only for NEW products — see below):
            //   1. Use the scraping config's category if it pinned one (legacy single-category vendors)
            //   2. Otherwise auto-match the product name against the category_aliases table
            $categoryId = $staged->scrapingConfig?->product_category_id
                ?? $this->matchCategoryByName($staged->name);

            $brandId = $staged->brand_id ?? $staged->scrapingConfig?->vendor_id;

            // Find an existing Product to update instead of creating a
            // duplicate. Priority:
            //   1. staged->product_id (explicit link from a prior promote)
            //   2. Same brand + same product_url (URL is the most stable
            //      per-vendor identifier — different scraping_configs for
            //      the same vendor will still land on the same URL)
            //   3. Same brand + exact name match (fallback for feeds that
            //      don't carry stable URLs, e.g. some JSON feeds)
            //
            // Colin Sep 7: 'why is our scrapes creating NEW products?' —
            // previously this method fell straight through to Product::create
            // whenever staged->product_id was null, which happens on every
            // fresh scraping_config or when a config is recreated. Result:
            // 140 duplicate live rows across Instant Peptides + Peptselect
            // by the time we caught it.
            $product = null;
            if ($staged->product_id) {
                $product = Product::find($staged->product_id);
            }
            if (!$product && $brandId && !empty($staged->source_url)) {
                $product = Product::where('brand_id', $brandId)
                    ->where('product_url', $staged->source_url)
                    ->first();
            }
            if (!$product && $brandId && !empty($staged->name)) {
                $product = Product::where('brand_id', $brandId)
                    ->where('name', $staged->name)
                    ->first();
            }

            if ($product) {
                // Existing product — preserve everything a VA might have
                // curated (name, category, type, size, slug) and only refresh
                // upstream-owned fields (price, image, stock, description).
                //
                // Otherwise an auto-sync would clobber "DSIP" back to
                // "DSIP (Delta Sleep Inducing Peptide 5mg)" and undo the work
                // of every triage pass.
                if ($product->auto_update || $staged->manual_override) {
                    $product->update(array_merge([
                        'description' => $staged->description,
                        'price' => $staged->price,
                        'discount_price' => $staged->discount_price,
                        'image_url' => $staged->image_url,
                        'product_url' => $staged->source_url,
                        'auto_scraped' => true,
                        'last_scraped_at' => $staged->last_scraped_at ?? now(),
                    ], $this->availabilityFrom($staged), $this->placeholderRepairs($product, $staged)));
                }
                // Backfill the link so subsequent promotes hit tier (1)
                // directly and skip the URL/name lookups.
                if (!$staged->product_id) {
                    $staged->product_id = $product->id;
                }
            } else {
                // Truly new product — nothing matched.
                $product = Product::create(array_merge([
                    'name' => $staged->name,
                    'slug' => $this->uniqueSlug($staged->name),
                    'description' => $staged->description,
                    'brand_id' => $brandId,
                    'product_category_id' => $categoryId,
                    'product_type' => $this->productTypeFor($staged, $categoryId),
                    'size_mg' => $this->sizeFrom($staged->dosage),
                    'price' => $staged->price,
                    'discount_price' => $staged->discount_price,
                    'image_url' => $staged->image_url,
                    'product_url' => $staged->source_url,
                    'auto_scraped' => true,
                    'last_scraped_at' => $staged->last_scraped_at ?? now(),
                ], $this->availabilityFrom($staged)));
                $staged->product_id = $product->id;
            }

            $staged->status = ScrapedProduct::STATUS_APPROVED;
            $staged->save();

            return $product;
        });
    }

    /**
     * In stock or sold out, as the vendor's list, store or product page
     * says (Index Peptides, Dec 2026: sold-out sizes showed "In stock",
     * because no import set it). Empty, leaving the stock as it is, when
     * the source does not say or is an HTML scrape, which only guesses.
     *
     * @return array{availability?: string}
     */
    private function availabilityFrom(ScrapedProduct $staged): array
    {
        if (in_array($staged->source_type, [ScrapedProduct::SOURCE_CSS_SCRAPE, ScrapedProduct::SOURCE_PAGE_SCRAPE, null], true)) {
            return [];
        }
        $stock = ProductListReader::stockStatus($staged->stock_status);

        return $stock !== null ? ['availability' => $stock] : [];
    }

    /**
     * "Discover Products" in admin names a product after its URL ("Cp1 Sg
     * 10mg" for /products/cp1-sg-10mg) and hides it when that name matches
     * no compound. Nobody chose that name, so the vendor's own name
     * replaces it, an empty size is filled, and a hidden uncategorized row
     * gets its compound and goes live once the real name matches one.
     * Any other product only gets an empty size filled (sizeRepair).
     * Names, compounds and sizes a person set are left alone.
     *
     * @return array<string, mixed>
     */
    private function placeholderRepairs(Product $product, ScrapedProduct $staged): array
    {
        $name = trim((string) $staged->name);
        $slug = basename((string) parse_url((string) $product->product_url, PHP_URL_PATH));
        $slug = (string) preg_replace('/\.(html?|php|aspx?)$/', '', $slug);
        if ($name === '' || $slug === '' || $product->name !== ucwords(str_replace(['-', '_'], ' ', $slug))) {
            return $this->sizeRepair($product, $staged);
        }

        $repairs = ['name' => $name] + $this->sizeRepair($product, $staged);

        $categoryId = $product->product_category_id;
        $uncategorized = $categoryId === null
            || ProductCategory::whereKey($categoryId)->where('slug', 'uncategorized')->exists();
        $match = $uncategorized ? $this->matchCategoryByName($name) : null;
        if ($match !== null) {
            $repairs['product_category_id'] = $match;
            $repairs['hidden'] = false;
        }

        return $repairs;
    }

    /**
     * An empty size filled from the vendor's data ("BPC-157" whose page
     * says 10 mg). A size someone set is never changed.
     *
     * @return array<string, string>
     */
    private function sizeRepair(Product $product, ScrapedProduct $staged): array
    {
        $size = $this->sizeFrom($staged->dosage);

        return $size !== null && trim((string) $product->size_mg) === '' ? ['size_mg' => $size] : [];
    }

    /**
     * True when the JSON-LD importer read a pack of several vials off the
     * listing ("BPC-157 · 10 mg - 10-Pack"; RunJsonLdIngestJob::packData()),
     * so a new product from it is a kit rather than one vial. Other
     * importers keep the store's own fields in raw_data, so only that
     * importer's rows are read.
     */
    private function isPackOfVials(ScrapedProduct $staged): bool
    {
        $raw = $staged->raw_data;

        return $staged->source_type === ScrapedProduct::SOURCE_JSON_LD
            && is_array($raw)
            && is_numeric($raw['vials'] ?? null)
            && (int) $raw['vials'] > 1;
    }

    /**
     * The product type a new listing gets. Compare-page price figures and
     * the vendor-page price table count only listings typed Peptide
     * (ComparePriceStats rule 2, PriceRanks), and imported listings used
     * to arrive untyped until someone set the type in admin (Products,
     * Missing type). Peptix USA's feed and NextSelf Labs' store left ten
     * listings out that way (Dec 2026).
     *
     * A pack of vials read by the JSON-LD importer is a Kit. Otherwise a
     * format word in the name decides, as in the vendor syncs
     * (SyncPurgoLabs::inferType()): a cream or serum is Topical, a spray
     * or mist Nasal Spray, capsules, tablets or "60 count" Capsule, a pen
     * Pens, raw powder or strips Other. Any other listing whose compound
     * is known is a Peptide, the type people gave nearly every vial, pack
     * and blend by hand. A listing with no compound stays untyped for
     * someone to file in admin. Existing listings keep their type.
     */
    private function productTypeFor(ScrapedProduct $staged, ?int $categoryId): ?string
    {
        if ($this->isPackOfVials($staged)) {
            return 'Kit';
        }

        $name = (string) $staged->name;
        foreach (self::FORMAT_TYPES as $type => $pattern) {
            if (preg_match($pattern, $name) === 1) {
                return $type;
            }
        }

        return $categoryId !== null ? 'Peptide' : null;
    }

    /**
     * A staged size in the shape the admin product form accepts for
     * size_mg ("10mg", "0.5 mg", "5mg/5mg"), or null.
     */
    private function sizeFrom(?string $dosage): ?string
    {
        $size = trim((string) $dosage);
        if ($size === '' || strlen($size) > 50) {
            return null;
        }
        $amount = '\d+(?:\.\d+)?\s?(?:mcg|mg|g|iu|ml|oz)?';

        return preg_match('~^'.$amount.'(?:/'.$amount.')*$~i', $size) === 1 ? $size : null;
    }

    public function reject(ScrapedProduct $staged, ?string $reason = null): void
    {
        $staged->status = ScrapedProduct::STATUS_REJECTED;
        $staged->save();

        Log::info('Staged product rejected', [
            'scraped_product_id' => $staged->id,
            'reason' => $reason,
        ]);
    }

    protected function normalizePrice($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return number_format((float) $value, 2, '.', '');
        }
        // Strip currency symbols, thousands separators
        $clean = preg_replace('/[^\d.]/', '', (string) $value);
        return $clean !== '' ? number_format((float) $clean, 2, '.', '') : null;
    }

    protected function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'product-' . Str::random(6);
        }
        if (strlen($base) > 180) {
            $base = substr($base, 0, 180);
        }

        $slug = $base;
        $i = 1;
        while (Product::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
            if ($i > 500) {
                $slug = $base . '-' . Str::random(6);
                break;
            }
        }
        return $slug;
    }

    /**
     * The compound (product category id) a new product with this name is
     * filed under, as promote() files it; null when no alias matches. The
     * store check shows it next to each listing it previews.
     */
    public function categoryFor(?string $name): ?int
    {
        return $this->matchCategoryByName($name);
    }

    /**
     * Resolve a product_category_id by matching the product name against
     * the category_aliases table. Aliases are tried longest-first so
     * "BPC-157" wins over a generic "BPC" alias if both exist.
     *
     * Returns null when nothing matches (the product still imports, it
     * just won't appear on compound/encyclopedia/compare pages).
     */
    protected function matchCategoryByName(?string $name): ?int
    {
        if (empty($name)) return null;

        // Cache aliases for this instance (one ingest run) so bulk syncs do
        // not query them per product. A static cache outlived the run: a
        // queue worker kept the aliases it first loaded until restarted.
        if ($this->aliases === null) {
            // Longest alias wins. MySQL CHAR_LENGTH counts characters.
            // SQLite has no CHAR_LENGTH; its LENGTH() also counts characters.
            // Do not use MySQL LENGTH() here — that counts bytes.
            $lengthExpr = DB::connection()->getDriverName() === 'sqlite'
                ? 'LENGTH(keyword)'
                : 'CHAR_LENGTH(keyword)';

            $this->aliases = DB::table('category_aliases')
                ->orderByRaw($lengthExpr.' DESC')
                ->get(['keyword', 'product_category_id']);
        }

        $haystack = mb_strtolower($name);
        foreach ($this->aliases as $alias) {
            $needle = mb_strtolower($alias->keyword);
            if ($needle === '') continue;
            if (str_contains($haystack, $needle)) {
                return (int) $alias->product_category_id;
            }
        }

        return null;
    }
}
