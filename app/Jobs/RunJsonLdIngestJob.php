<?php

namespace App\Jobs;

use App\Jobs\Concerns\OnePerScrapingConfig;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ScrapedProduct;
use App\Models\ScrapingConfig;
use App\Services\IngestionService;
use App\Support\Currency;
use App\Support\PublicUrl;
use App\Support\PublicUrlRefused;
use App\Support\VendorSyncLimit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Ingest products from any storefront that emits Product JSON-LD (schema.org)
 * on each product page. Works for Peptiva (Medusa+Next.js), most Shopify
 * themes, most WooCommerce themes, and any modern SEO-conscious storefront.
 *
 * Flow:
 *   1. Find the product URLs. A sitemap lists the whole catalog, so
 *      products_url ending in .xml is read as a sitemap, and a bare store
 *      root reads {root}/sitemap.xml first. Otherwise (or when the root
 *      has no usable sitemap) take every /products/{slug} link (or
 *      configured link pattern) on the listing page.
 *   2. For each unique product URL, GET the page and read every Product in
 *      its <script type="application/ld+json"> blocks. A page with no
 *      Product reads the variants of its ProductGroup instead (Jupiter
 *      Peptides lists "Single" and "10-Pack" of each size that way).
 *   3. Extract name, image, offers.price, sku, availability, and the size
 *      at the end of the name → stage. A pack of several vials
 *      ("10-Pack") is marked, so a new product from it is a kit.
 *
 * Pages are fetched half a second apart. A 401, 403 or 429 stops the run
 * and pushes the next one out (a day, or six hours for a rate limit).
 *
 * Config fields used:
 *   - products_url                     Listing page, sitemap, or store root
 *                                      (e.g. https://peptiva.eu/store)
 *   - selectors.link_pattern           (optional) Regex for product links on
 *                                      a listing page.
 *                                      Default: #href="(/products/[^"]+)"#
 *   - selectors.url_pattern            (optional) Regex a sitemap URL's path
 *                                      must match. Default: /product/{slug}
 *                                      or /products/{slug}.
 *   - selectors.base_url               (optional) Prepended to relative links.
 *                                      Default: parsed from products_url origin.
 *   - selectors.max_products           (optional, default 200) hard cap
 *   - selectors.image_pattern          (optional) Regex for the path of the
 *                                      product photo on the page, used in
 *                                      place of the JSON-LD image (see
 *                                      withPagePhoto()).
 *   - auth_credentials.currency_code   (optional) filters offers[] by currency
 */
class RunJsonLdIngestJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, OnePerScrapingConfig, Queueable, SerializesModels;

    // One attempt per scheduled run: the schedule is the retry, so a failed
    // or killed run does not hit the vendor again minutes later.
    public int $tries = 1;
    public int $backoff = 60;
    public int $timeout = 900; // 15 min — listing + N product pages

    private const USER_AGENT = 'Mozilla/5.0 (compatible; PeptideMap/1.0; +https://peptidemap.com/bot)';

    /** Sitemap URLs kept by default: /product/{slug} or /products/{slug}. */
    private const PRODUCT_PATH_PATTERN = '~/products?/[^/]+/?$~i';

    /** Child sitemaps read from a sitemap index. */
    private const MAX_CHILD_SITEMAPS = 10;

    /** Pause between requests, so a run is a trickle rather than a burst. */
    private const PAUSE_MICROSECONDS = 500_000;

    /** Set when the store refused a request (401, 403 or 429). */
    private bool $wasRefused = false;

    /** vendorCurrency()'s answer; false until asked. */
    private string|false|null $vendorCurrency = false;

    public function __construct(public ScrapingConfig $config) {}

    public function handle(IngestionService $ingestion): void
    {
        $listing = (string) $this->config->products_url;
        if (!$listing) {
            $this->recordFailure('Missing products_url (listing page)');
            return;
        }

        // At most one fetch per vendor in 24 hours, whatever started this run.
        if (! VendorSyncLimit::claimForConfig($this->config)) {
            return;
        }

        $selectors = $this->config->selectors ?? [];
        $maxProducts = (int) ($selectors['max_products'] ?? 200);

        try {
            $urls = $this->discoverProductUrls($listing, $selectors);
            if ($this->wasRefused) {
                return;
            }
            if ($urls === null) {
                $this->recordFailure('Empty response from listing page');
                return;
            }
            if (empty($urls)) {
                $this->recordFailure('No product URLs found at ' . $listing);
                return;
            }

            $urls = array_slice($urls, 0, $maxProducts);
            $stagedCount = 0;
            $skippedCount = 0;

            foreach ($urls as $absUrl) {
                Sleep::usleep(self::PAUSE_MICROSECONDS);

                $html = $this->fetch($absUrl, 'text/html,application/xhtml+xml');
                if ($this->wasRefused) {
                    return;
                }
                if (!$html) { $skippedCount++; continue; }

                // Every Product on the page (Vancouver Island Peptides puts
                // one per variant on a page), each as one or more listings.
                $listedUrls = [];
                foreach ($this->listingsOnPage($html, $absUrl) as $row) {
                    $listedUrls[] = $row['source_url'];
                    if ($ingestion->upsertStaged($this->config, $row)) {
                        $stagedCount++;
                    }
                }
                if ($listedUrls === []) { $skippedCount++; }
                if (count($listedUrls) > 1 && !in_array($absUrl, $listedUrls, true)) {
                    $this->retirePageListing($absUrl);
                }
            }

            Log::info('JSON-LD ingest complete', [
                'config_id' => $this->config->id,
                'listing' => $listing,
                'discovered_urls' => count($urls),
                'staged_count' => $stagedCount,
                'skipped' => $skippedCount,
            ]);

            $this->config->last_run_at = now();
            $this->config->success_count++;
            $this->config->last_error = null;
            $this->config->calculateNextRunAt();
            $this->config->save();
        } catch (\Throwable $e) {
            $this->recordFailure('Unexpected error: ' . $e->getMessage());
        }
    }

    /**
     * The listings a product page gives, without saving anything: every
     * Product in its JSON-LD, each size its own listing. handle() stages
     * these rows, and the store check (CatalogCheck) previews them.
     *
     * @return list<array<string, mixed>>
     */
    public function listingsOnPage(string $html, string $pageUrl): array
    {
        $selectors = $this->config->selectors ?? [];
        $currency = strtolower((string) (($this->config->auth_credentials ?? [])['currency_code'] ?? 'usd'));

        $rows = [];
        foreach ($this->extractProducts($html) as $product) {
            $product = $this->withPagePhoto($product, $html, $pageUrl, $selectors);
            array_push($rows, ...$this->listingsFor($product, $pageUrl, $currency));
        }

        return $rows;
    }

    /**
     * The page addresses in a sitemap (<loc>), and whether it is a sitemap
     * index (its addresses are more sitemaps).
     *
     * @return array{0: list<string>, 1: bool}
     */
    public static function sitemapLocs(string $xml): array
    {
        preg_match_all('~<loc>\s*(?:<!\[CDATA\[)?\s*(.*?)\s*(?:\]\]>)?\s*</loc>~si', $xml, $matches);
        $locs = array_map(
            fn (string $loc) => html_entity_decode(trim($loc), ENT_QUOTES | ENT_XML1, 'UTF-8'),
            $matches[1] ?? []
        );

        return [$locs, stripos($xml, '<sitemapindex') !== false];
    }

    /**
     * The size at the end of a product name: "BPC-157 10mg" → "10mg",
     * "IGF-1 LR3 0.1mg" → "0.1mg", "BPC-157 + TB-500 Blend 5mg + 5mg" →
     * "5mg/5mg", "Glutathione · 1,500 mg" → "1500mg". Null when the name
     * does not end in a size ("GHK-Cu Face Serum 1.5%", "BPC-157 10mg x 10").
     */
    public static function sizeFromName(?string $name): ?string
    {
        if (!$name) {
            return null;
        }
        // "10 mg/vial", "10 mg per vial", "1 mg vial": the size is per vial.
        // "GLOW · 70 mg total": a blend's size is its total.
        $name = (string) preg_replace('~\s*(?:/\s*vial|per\s+vial|vials?|total)\s*$~i', '', self::withoutThousands(trim($name)));

        // "BPC-157 / TB-500 5/5 5mg" (Bench Grade, Dec 2026): a blend's
        // ratio without units, then the first compound's size. The vial
        // holds 5 mg of each, so the size is "5mg/5mg".
        $number = '\d+(?:\.\d+)?';
        if (preg_match('~(?<![\w.])(' . $number . '(?:\s*/\s*' . $number . ')+)\s+(' . $number . ')\s*(mcg|mg)\s*$~i', $name, $r) === 1) {
            $parts = preg_split('~\s*/\s*~', $r[1]) ?: [];
            if ((float) $parts[0] === (float) $r[2]) {
                $unit = strtolower($r[3]);

                return implode('/', array_map(fn (string $part) => $part . $unit, $parts));
            }
        }

        $amount = '\d+(?:\.\d+)?\s*(?:mcg|mg|iu|ml|g)';
        if (!preg_match('~(?<![\w.])(' . $amount . '(?:\s*[+/]\s*' . $amount . ')*)\s*$~i', $name, $m)) {
            return null;
        }

        return str_replace('+', '/', strtolower((string) preg_replace('/\s+/', '', $m[1])));
    }

    /**
     * The size at the end of a URL slug: "/product/adamax-5mg" → "5mg",
     * "/product/NAD-1000-mg" → "1000mg". For stores whose product names
     * leave the size out (Southern Labs).
     */
    public static function sizeFromUrl(?string $url): ?string
    {
        $slug = basename((string) parse_url((string) $url, PHP_URL_PATH));
        $slug = (string) preg_replace('/\.(html?|php)$/i', '', $slug);
        if (!preg_match('~(?:^|[-_])(\d+(?:\.\d+)?)[-_]?(mcg|mg|ml|iu)$~i', $slug, $m)) {
            return null;
        }

        return $m[1] . strtolower($m[2]);
    }

    /**
     * How many vials a listing sells when it names a pack: "BPC-157 ·
     * 10 mg - 10-Pack" → 10, "Pack of 5" → 5, "BPC-157 10mg — 10 vials"
     * → 10. Zero when it names none.
     */
    public static function packCount(string $name): int
    {
        if (preg_match('~\b(\d+)\s*-?\s*pack\b|\bpack\s+of\s+(\d+)\b|\b(\d+)\s+vials\b~i', $name, $m) !== 1) {
            return 0;
        }

        // One group matched; the others are empty.
        return (int) implode('', array_slice($m, 1));
    }

    /**
     * "1,500 mg" → "1500 mg", "10,000 IU" → "10000 IU".
     */
    private static function withoutThousands(string $text): string
    {
        return (string) preg_replace('/(?<=\d),(?=\d{3}(?!\d))/', '', $text);
    }

    /**
     * The listing name for one sized offer of a product. An offer named by
     * its size ("10 mg", V8 Peptides) follows the product name: "BPC-157
     * 10 mg". An offer that repeats the product name ("BPC-157 10mg" on
     * "BPC-157", Bench Grade) is the listing name as it stands, so the name
     * is not doubled; when the product name already gives the size ("KLOW
     * Blend 80mg (…)", offer "… 80mg"), the product name.
     */
    private static function offerListingName(string $name, string $label, ?string $size): string
    {
        if (stripos($name, $label) !== false) {
            return $name;
        }
        if (stripos($label, $name) === false) {
            return $name . ' ' . $label;
        }
        $nameGivesSize = $size !== null
            && str_contains(strtolower((string) preg_replace('/\s+/', '', self::withoutThousands($name))), $size);

        return $nameGivesSize ? $name : $label;
    }

    /**
     * The size of a ProductGroup variant whose own name leaves it out
     * ("BPC-157 · 10 mg - 10-Pack"): the group's, from its name ("BPC-157 ·
     * 10 mg") or else its page URL. Null for a group of several sizes
     * ("AOD 9604 · 5 mg and 10 mg"), whose variants have to name theirs.
     */
    private static function groupSize(mixed $name, string $url): ?string
    {
        $name = is_string($name) ? $name : '';
        $amounts = preg_match_all('~(?<![\w.])\d+(?:\.\d+)?\s*(?:mcg|mg|iu|ml|g)\b~i', self::withoutThousands($name));

        return $amounts > 1 ? null : (self::sizeFromName($name) ?? self::sizeFromUrl($url));
    }

    /**
     * raw_data marking a pack of several vials of one size, which
     * IngestionService::promote() lists as a kit. A pack with no size
     * (a box of 100 syringes) is not marked.
     *
     * @return array<string, int>
     */
    private static function packData(string $name, ?string $size): array
    {
        $vials = $size !== null ? self::packCount($name) : 0;

        return $vials > 1 ? ['vials' => $vials] : [];
    }

    /**
     * The staged rows for one Product node: one row per offer when the
     * offers name sizes (V8 Peptides lists each size of a product as an
     * offer named "10 mg"), otherwise one row at the first price in the
     * wanted currency.
     *
     * @return list<array<string, mixed>>
     */
    private function listingsFor(array $product, string $pageUrl, string $currency): array
    {
        $name = is_string($product['name'] ?? null)
            ? trim(html_entity_decode($product['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            : '';
        if ($name === '') {
            return [];
        }

        // Set on the variants of a ProductGroup (see variantsOf()).
        $group = is_array($product['_group'] ?? null) ? $product['_group'] : null;
        $description = is_string($product['description'] ?? null) ? trim(strip_tags($product['description'])) : null;
        $url = $group !== null ? $this->variantUrl($product, $pageUrl) : $this->productUrl($product, $pageUrl);
        $pack = $this->packNote($description);
        $common = [
            'source_type' => ScrapedProduct::SOURCE_JSON_LD,
            'description' => $description,
            'discount_price' => null,
            'image_url' => $this->firstString($product['image'] ?? null),
        ];

        $nameSize = self::sizeFromName($name);
        $sized = array_values(array_filter(
            $this->offersIn($product['offers'] ?? null, $currency),
            fn (array $offer) => self::sizeFromName(is_string($offer['name'] ?? null) ? $offer['name'] : null) !== null
        ));

        if ($sized !== [] && ($nameSize === null || count($sized) > 1)) {
            $rows = [];
            foreach ($sized as $offer) {
                $label = trim((string) $offer['name']);
                $offerUrl = $this->offerUrl($offer, $url, $label, count($sized) > 1);
                $size = self::sizeFromName($label);
                $listingName = self::offerListingName($name, $label, $size) . $pack;
                $rows[] = $common + [
                    'external_id' => (string) ($offer['sku'] ?? $offerUrl),
                    'source_url' => $offerUrl,
                    'name' => $listingName,
                    'price' => (float) $offer['price'],
                    'stock_status' => $this->stockStatus($offer['availability'] ?? null),
                    'dosage' => $size,
                    'raw_data' => ['sku' => $offer['sku'] ?? null, 'currency' => $offer['priceCurrency'] ?? null]
                        + self::packData($listingName, $size),
                ];
            }

            return $rows;
        }

        $offer = $this->pickOffer($product['offers'] ?? null, $currency);
        if (!$offer || !isset($offer['price'])) {
            return [];
        }
        $size = $nameSize ?? ($group !== null ? self::groupSize($group['name'] ?? null, $url) : self::sizeFromUrl($url));
        // "Adamax" from /product/adamax-5mg is listed as "Adamax 5mg";
        // "Water 30 mL bottle" already names its size.
        $namesSize = $size !== null
            && str_contains(strtolower((string) preg_replace('/\s+/', '', self::withoutThousands($name))), $size);
        $listingName = ($nameSize === null && $size !== null && !$namesSize ? $name . ' ' . $size : $name) . $pack;

        return [$common + [
            // Variants of one page each need their own key.
            'external_id' => (string) ($product['sku'] ?? $product['@id'] ?? ($group !== null ? $url : $pageUrl)),
            'source_url' => $url,
            'name' => $listingName,
            'price' => (float) $offer['price'],
            'stock_status' => $this->stockStatus($offer['availability'] ?? null),
            'dosage' => $size,
            'raw_data' => ['sku' => $product['sku'] ?? null, 'currency' => $offer['priceCurrency'] ?? null]
                + self::packData($listingName, $size),
        ]];
    }

    /**
     * A page now listed size by size (URL#10-mg, URL#variant-5) supersedes
     * the single listing an earlier import made for the page itself, which
     * carried one size's price and no size. Hide that row so the page is
     * not listed twice (V8 Peptides, 25 Nov 2026). Hidden, not deleted.
     */
    private function retirePageListing(string $pageUrl): void
    {
        $retired = Product::where('brand_id', $this->config->vendor_id)
            ->where('product_url', $pageUrl)
            ->where('hidden', false)
            ->update(['hidden' => true]);
        if ($retired > 0) {
            Log::info('JSON-LD ingest: hid page-level listing superseded by per-size listings', [
                'config_id' => $this->config->id,
                'url' => $pageUrl,
                'rows' => $retired,
            ]);
        }
    }

    /**
     * The product photo from the page itself, for a store whose JSON-LD
     * gives every product one site-wide picture (Summit Research: a share
     * image, 4 Dec 2026). selectors.image_pattern is a regex for the
     * photo's path. Of the <img> tags it matches, the one whose alt names
     * the product wins, else the first. A WebP copy the page also lists is
     * used over AVIF, which the image mirror may not read. A page without
     * such a photo keeps its JSON-LD image, which can be its own (East
     * Coast Tides' Genetek water).
     *
     * @param  array<string, mixed>  $product
     * @param  array<string, mixed>  $selectors
     * @return array<string, mixed>
     */
    private function withPagePhoto(array $product, string $html, string $pageUrl, array $selectors): array
    {
        $pattern = $selectors['image_pattern'] ?? null;
        // A pattern that does not compile changes nothing.
        if (!is_string($pattern) || $pattern === '' || @preg_match($pattern, '') === false) {
            return $product;
        }

        $name = is_string($product['name'] ?? null)
            ? mb_strtolower(trim(html_entity_decode($product['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8')))
            : '';
        $first = null;
        $named = null;
        preg_match_all('#<img\b[^>]*>#i', $html, $tags);
        foreach ($tags[0] as $tag) {
            if (!preg_match('#\ssrc="([^"]+)"#i', $tag, $src)) {
                continue;
            }
            $url = html_entity_decode($src[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match($pattern, (string) parse_url($url, PHP_URL_PATH)) !== 1) {
                continue;
            }
            $first ??= $url;
            if ($name !== '' && preg_match('#\salt="([^"]*)"#i', $tag, $alt)
                && str_contains(mb_strtolower(html_entity_decode($alt[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')), $name)) {
                $named = $url;
                break;
            }
        }

        $photo = $named ?? $first;
        if ($photo === null) {
            return $product;
        }
        if (preg_match('/\.avif(?=$|\?)/i', $photo)) {
            // "x-640.avif?v=2" → "x-640.webp?v=2", or "x-640.webp" when
            // the page lists the WebP without the query.
            $webp = (string) preg_replace('/\.avif(?=$|\?)/i', '.webp', $photo);
            foreach ([$webp, (string) preg_replace('/\?.*$/', '', $webp)] as $candidate) {
                if (str_contains($html, $candidate)) {
                    $photo = $candidate;
                    break;
                }
            }
        }
        if (str_starts_with($photo, '//')) {
            $photo = 'https:' . $photo;
        } elseif (!preg_match('#^https?://#i', $photo)) {
            $photo = $this->originOf($pageUrl) . '/' . ltrim($photo, '/');
        }

        $product['image'] = $photo;

        return $product;
    }

    /**
     * The product's own URL when it is this page (a variant fragment or
     * query allowed: "...bpc-157-canada.html#variant-5"), else the page.
     */
    private function productUrl(array $product, string $pageUrl): string
    {
        $url = is_string($product['url'] ?? null) ? trim($product['url']) : '';
        $strip = fn (string $u) => (string) preg_replace('~[?#].*$~', '', $u);

        return $url !== '' && str_starts_with($url, 'http') && $strip($url) === $strip($pageUrl) ? $url : $pageUrl;
    }

    /**
     * A ProductGroup variant's own URL on this page: its url or its
     * offer's (".../bpc157-10mg?variant=69a5..."), else the page with its
     * SKU as a fragment, so each variant is its own product.
     */
    private function variantUrl(array $variant, string $pageUrl): string
    {
        $strip = fn (string $u) => (string) preg_replace('~[?#].*$~', '', $u);
        $offers = $variant['offers'] ?? null;
        $offer = is_array($offers) && array_is_list($offers) ? ($offers[0] ?? null) : $offers;
        $candidates = [$variant['url'] ?? null, is_array($offer) ? ($offer['url'] ?? null) : null];
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== $pageUrl && str_starts_with($candidate, 'http')
                && $strip($candidate) === $strip($pageUrl)) {
                return $candidate;
            }
        }

        $key = $variant['sku'] ?? $variant['name'] ?? null;
        $fragment = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(is_scalar($key) ? (string) $key : '')), '-');

        return $fragment !== '' ? $pageUrl . '#' . $fragment : $pageUrl;
    }

    /**
     * An offer's own URL. Offers that share the product URL get a fragment
     * per size, or every size would land on the same product.
     */
    private function offerUrl(array $offer, string $productUrl, string $label, bool $several): string
    {
        $url = is_string($offer['url'] ?? null) && str_starts_with($offer['url'], 'http') ? $offer['url'] : $productUrl;
        if ($several && $url === $productUrl && !str_contains($url, '#')) {
            $url .= '#' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($label)), '-');
        }

        return $url;
    }

    /**
     * " — 10 vials" when the description sells a multi-vial pack
     * ("Pack: 10 vials."), so the listing is not read as a single vial.
     */
    private function packNote(?string $description): string
    {
        return $description !== null
            && preg_match('~\bPack:\s*(\d+)\s*vials?\b~i', $description, $m) === 1
            && (int) $m[1] > 1
            ? ' — ' . $m[1] . ' vials'
            : '';
    }

    /**
     * Absolute product page URLs in the order found. Null when the listing
     * page could not be fetched.
     *
     * @return list<string>|null
     */
    private function discoverProductUrls(string $listing, array $selectors): ?array
    {
        $path = (string) parse_url($listing, PHP_URL_PATH);
        $isSitemap = str_ends_with(strtolower($path), '.xml');
        $isStoreRoot = ($path === '' || $path === '/') && parse_url($listing, PHP_URL_QUERY) === null;

        if ($isSitemap || $isStoreRoot) {
            $sitemap = $isSitemap ? $listing : $this->originOf($listing) . '/sitemap.xml';
            $urls = $this->urlsFromSitemap($sitemap, $selectors['url_pattern'] ?? self::PRODUCT_PATH_PATTERN, 0);
            if ($this->wasRefused || $urls !== [] || $isSitemap) {
                return $urls;
            }
            // A store root without a usable sitemap: read the page's links.
        }

        $html = $this->fetch($listing, 'text/html,application/xhtml+xml');
        if ($html === null) {
            return $this->wasRefused ? [] : null;
        }

        $linkPattern = $selectors['link_pattern'] ?? '~href="(/products/[^"?#]+)"~';
        $baseUrl = $selectors['base_url'] ?? $this->originOf($listing);
        preg_match_all($linkPattern, $html, $matches);

        $urls = [];
        foreach ($matches[1] ?? [] as $link) {
            $urls[] = str_starts_with($link, 'http') ? $link : $baseUrl . $link;
        }

        return array_values(array_unique($urls));
    }

    /**
     * Page URLs in a sitemap whose path matches $pattern. A sitemap index is
     * followed one level down, product sitemaps first (Shopify's
     * sitemap_products_1.xml, Yoast's product-sitemap.xml).
     *
     * @return list<string>
     */
    private function urlsFromSitemap(string $url, string $pattern, int $depth): array
    {
        $xml = $this->fetch($url, 'application/xml,text/xml;q=0.9,*/*;q=0.8');
        if ($xml === null) {
            return [];
        }

        [$locs, $isIndex] = self::sitemapLocs($xml);

        if ($isIndex) {
            if ($depth > 0) {
                return [];
            }
            $productSitemaps = array_values(array_filter($locs, fn (string $loc) => stripos($loc, 'product') !== false));
            $urls = [];
            foreach (array_slice($productSitemaps ?: $locs, 0, self::MAX_CHILD_SITEMAPS) as $child) {
                Sleep::usleep(self::PAUSE_MICROSECONDS);
                $urls = array_merge($urls, $this->urlsFromSitemap($child, $pattern, $depth + 1));
                if ($this->wasRefused) {
                    return [];
                }
            }

            return array_values(array_unique($urls));
        }

        $urls = array_filter(
            $locs,
            fn (string $loc) => preg_match($pattern, (string) parse_url($loc, PHP_URL_PATH)) === 1
        );

        return array_values(array_unique($urls));
    }

    /**
     * GET a page. Null when it failed; a 401, 403 or 429 also stops the run
     * (see refused()).
     */
    private function fetch(string $url, string $accept): ?string
    {
        // Only public addresses: the pages come from the store's own
        // sitemap and links, and the store may be one a vendor connected.
        try {
            $resp = PublicUrl::get($url, ['User-Agent' => self::USER_AGENT, 'Accept' => $accept], 30);
        } catch (PublicUrlRefused $e) {
            Log::warning('JSON-LD ingest: address refused', ['config_id' => $this->config->id, 'url' => $url, 'reason' => $e->getMessage()]);

            return null;
        } catch (\Throwable) {
            return null;
        }

        if (in_array($resp->status(), [401, 403, 429], true)) {
            $this->refused($resp->status(), $url);

            return null;
        }

        return $resp->successful() ? $resp->body() : null;
    }

    /**
     * The store refused us: record it and wait before trying again. A block
     * waits a day; a rate limit waits six hours.
     */
    private function refused(int $status, string $url): void
    {
        $this->wasRefused = true;
        $this->recordFailure(($status === 429 ? 'Rate limited (429)' : 'Refused (' . $status . ')') . ' at ' . $url);
        $this->config->deferNextRun($status === 429 ? now()->addHours(6) : now()->addDay());
    }

    /**
     * Every Product node in the page's JSON-LD blocks: top-level objects,
     * arrays of blocks, @graph members, and a Product one level inside
     * another node (WebPage.mainEntity). A page with no Product node gives
     * the variants of its ProductGroups instead.
     *
     * @return list<array<string, mixed>>
     */
    private function extractProducts(string $html): array
    {
        preg_match_all('#<script[^>]+type="application/ld\+json"[^>]*>(.*?)</script>#si', $html, $matches);
        $found = [];
        $variants = [];
        foreach ($matches[1] ?? [] as $raw) {
            $decoded = json_decode(trim($raw), true);
            if (!is_array($decoded)) continue;
            foreach (array_is_list($decoded) ? $decoded : [$decoded] as $node) {
                if (!is_array($node)) continue;
                $candidates = [$node];
                if (!$this->hasType($node, 'Product') && !$this->hasType($node, 'ProductGroup')) {
                    $candidates = [];
                    foreach ($node as $key => $value) {
                        if (!is_array($value)) continue;
                        $children = $key === '@graph' && array_is_list($value) ? $value : (array_is_list($value) ? [] : [$value]);
                        foreach ($children as $child) {
                            if (is_array($child)) $candidates[] = $child;
                        }
                    }
                }
                foreach ($candidates as $candidate) {
                    if ($this->hasType($candidate, 'Product')) {
                        $found[] = $candidate;
                    } elseif ($this->hasType($candidate, 'ProductGroup')) {
                        array_push($variants, ...$this->variantsOf($candidate));
                    }
                }
            }
        }

        return $found !== [] ? $found : $variants;
    }

    /**
     * The variants of a ProductGroup, each a Product that carries the
     * group's description and image when it has none of its own, and the
     * group's name under _group (for the size; see listingsFor()).
     *
     * @return list<array<string, mixed>>
     */
    private function variantsOf(array $group): array
    {
        $variants = $group['hasVariant'] ?? null;
        if (!is_array($variants)) {
            return [];
        }

        $found = [];
        foreach (array_is_list($variants) ? $variants : [$variants] as $variant) {
            // A bare {"@id": ...} reference has no name or price to read.
            if (!is_array($variant) || !isset($variant['offers'])) {
                continue;
            }
            $found[] = $variant + [
                'name' => $group['name'] ?? null,
                'description' => $group['description'] ?? null,
                'image' => $group['image'] ?? null,
                '_group' => ['name' => $group['name'] ?? null],
            ];
        }

        return $found;
    }

    private function hasType(array $node, string $type): bool
    {
        $value = $node['@type'] ?? null;
        if (is_string($value)) return $value === $type;
        if (is_array($value)) return in_array($type, $value, true);
        return false;
    }

    /**
     * Offers can be a single object, an array of Offer, or an AggregateOffer.
     * Prefer matching currency, fall back to lowPrice / first entry.
     */
    private function pickOffer(mixed $offers, string $currency): ?array
    {
        // AggregateOffer — collapse to a synthetic offer keyed on lowPrice.
        if (is_array($offers) && ($offers['@type'] ?? null) === 'AggregateOffer') {
            $price = $offers['lowPrice'] ?? $offers['price'] ?? null;
            return $price !== null ? ['price' => $price, 'priceCurrency' => $offers['priceCurrency'] ?? null] : null;
        }

        return $this->offersIn($offers, $currency)[0] ?? null;
    }

    /**
     * The priced offers, in page order, in the wanted currency when any
     * offer uses it. A price may sit in priceSpecification (WooCommerce).
     *
     * @return list<array<string, mixed>>
     */
    private function offersIn(mixed $offers, string $currency): array
    {
        if (!is_array($offers)) {
            return [];
        }

        $priced = [];
        foreach (array_is_list($offers) ? $offers : [$offers] as $offer) {
            if (!is_array($offer) || ($offer['@type'] ?? null) === 'AggregateOffer') {
                continue;
            }
            $price = $offer['price'] ?? null;
            $spec = $offer['priceSpecification'] ?? null;
            if (($price === null || $price === '') && is_array($spec)) {
                $first = array_is_list($spec) ? ($spec[0] ?? null) : $spec;
                if (is_array($first)) {
                    $price = $first['price'] ?? null;
                    $offer['priceCurrency'] ??= $first['priceCurrency'] ?? null;
                }
            }
            if (!is_numeric($price) || (float) $price <= 0) {
                continue;
            }
            $offer['price'] = $price;
            $priced[] = $offer;
        }

        // The vendor's own currency first: it is the one the site labels
        // their prices with. Then the import's.
        foreach (array_unique(array_filter([$this->vendorCurrency(), $currency])) as $code) {
            $wanted = array_values(array_filter(
                $priced,
                fn (array $offer) => strtolower((string) ($offer['priceCurrency'] ?? '')) === $code
            ));
            if ($wanted !== []) {
                return $wanted;
            }
        }

        return $priced;
    }

    /**
     * The currency the site shows this vendor's prices in, by their
     * country or their own setting (Currency::forVendor), in lower case.
     * A page that prices each product in several currencies is read in
     * this one, so the number matches its label (Volta Peptides, Dec 2026:
     * a USD and a CAD offer on every page, and the USD price was listed
     * as CAD). Null for a config with no vendor: the store check's preview.
     */
    private function vendorCurrency(): ?string
    {
        if ($this->vendorCurrency === false) {
            $brand = $this->config->vendor_id
                ? Brand::with('vendorSetting.location')->find($this->config->vendor_id)
                : null;
            $this->vendorCurrency = $brand !== null
                ? strtolower(Currency::forVendor($brand->slug, $brand->vendorSetting?->location?->name)[0])
                : null;
        }

        return $this->vendorCurrency;
    }

    private function firstString(mixed $v): ?string
    {
        if (is_string($v)) return $v;
        if (is_array($v)) {
            foreach ($v as $item) {
                if (is_string($item)) return $item;
                if (is_array($item) && isset($item['url']) && is_string($item['url'])) return $item['url'];
            }
        }
        return null;
    }

    private function stockStatus(?string $availability): ?string
    {
        if (!$availability) return null;
        $a = strtolower($availability);
        // schema.org URLs like https://schema.org/InStock
        if (str_contains($a, 'instock')) return 'in_stock';
        if (str_contains($a, 'outofstock') || str_contains($a, 'soldout')) return 'out_of_stock';
        return null;
    }

    private function originOf(string $url): string
    {
        $parts = parse_url($url);
        return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
    }

    protected function recordFailure(string $message): void
    {
        Log::error('JSON-LD ingest failed: ' . $message, ['config_id' => $this->config->id]);
        $this->config->error_count++;
        $this->config->last_error = $message;
        $this->config->last_run_at = now();
        $this->config->calculateNextRunAt();
        $this->config->save();
    }
}
