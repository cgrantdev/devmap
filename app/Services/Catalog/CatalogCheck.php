<?php

namespace App\Services\Catalog;

use App\Jobs\RunJsonLdIngestJob;
use App\Jobs\RunWooStoreIngestJob;
use App\Models\ProductCategory;
use App\Models\ScrapingConfig;
use App\Services\IngestionService;
use App\Support\PublicUrl;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * "Can we import this vendor's products, and how?" Colin, Dec 2026: no
 * more custom work per vendor; check the store with the vendor during
 * onboarding and tell them what, if anything, they need to do.
 *
 * Takes a store address or a product list link (and a key for a private
 * list) and tries, in order:
 *
 *   1. A product list: JSON, CSV, XML or a Google Sheet, read by
 *      ProductListReader, the reader the daily import uses.
 *   2. WooCommerce's public Store API (RunWooStoreIngestJob).
 *   3. /products.json (Shopify, and stores that publish their own).
 *   4. Product pages: the sitemap's pages and the links on the page,
 *      grouped by address shape (/products/x, /catalogue/a/b,
 *      /producten/x.html). A few pages of each likely group are read with
 *      RunJsonLdIngestJob; the group whose pages are products gives the
 *      address pattern the daily import follows.
 *
 * Returns what was found, a preview of the listings, plain-words notes,
 * and (for the server only) the import config that would read it. When
 * nothing can be read, why and what the vendor can do instead.
 *
 * Every request goes through PublicUrl, so a typed address can never
 * reach this server's own network. A check takes at most about 25
 * seconds and a couple of dozen requests. It does not count toward the
 * once-a-day sync (VendorSyncLimit): it is one look, started by a person.
 */
final class CatalogCheck
{
    private const USER_AGENT = 'Mozilla/5.0 (compatible; PeptideMap/1.0; +https://peptidemap.com/bot)';

    private const PREVIEW_ROWS = 12;

    /** Product pages read to confirm and preview a group of pages. */
    private const MAX_PAGE_READS = 10;

    private const MAX_CHILD_SITEMAPS = 5;

    /** Sitemap addresses kept (a big catalog still fits). */
    private const MAX_SITEMAP_URLS = 5000;

    private const DEADLINE_SECONDS = 25.0;

    /** How long a check's result can be used to connect it. */
    public const TOKEN_HOURS = 6;

    /** Words in an address that suggest a product page. */
    private const PRODUCT_SEGMENTS = ['product', 'products', 'producten', 'produkt', 'produkte', 'produits', 'produit',
        'prodotti', 'productos', 'producto', 'shop', 'store', 'catalogue', 'catalog', 'item', 'items', 'p',
        'peptide', 'peptides', 'peptiden', 'buy', 'research-peptides'];

    /** Words in an address that suggest anything but a product page. */
    private const OTHER_SEGMENTS = ['blog', 'news', 'article', 'articles', 'post', 'posts', 'kennisbank', 'guide', 'guides',
        'learn', 'academy', 'academie', 'category', 'categories', 'collections', 'tag', 'tags', 'author', 'page', 'pages',
        'docs', 'documentation', 'faq', 'legal', 'policies', 'policy', 'wiki', 'lab', 'compounds', 'science', 'research',
        'account', 'cart', 'checkout', 'login', 'wp-content', 'wp-json', 'feed', 'search'];

    /** Sub-folders of product pages that hold bundles rather than products. */
    private const BUNDLE_SEGMENTS = 'stacks?|bundles?|merch|merchandise|apparel|gift-?cards?';

    /** Peptide words in an address, for picking product pages to read first. */
    private const PEPTIDE_WORDS = '~(\d+\s*-?\s*(mg|mcg|ml|iu)\b|bpc|tb-?500|sema|tirz|reta|glp|ghk|ipamorelin|cjc|tesamorelin|nad|mots|selank|semax|epit|dsip|kpv|ss-?31|pt-?141|melanotan|aod|igf|hgh|klow|glow|cagri|oxytocin|kisspeptin|thymosin|ll-?37|bac.*water)~i';

    private float $startedAt = 0.0;

    /** @var list<string> */
    private array $hints = [];

    private bool $blocked = false;

    /** The key of a private list while it is checked. Never returned. */
    private ?string $key = null;

    /** Query parameters a pasted link may carry its key in. */
    private const KEY_PARAMS = ['key', 'api_key', 'apikey', 'token', 'access_token', 'auth', 'secret'];

    /**
     * Check $input (a store address or product list link). $key is the key
     * for a private product list.
     *
     * @return array<string, mixed>
     */
    public function run(string $input, ?string $key = null): array
    {
        $this->startedAt = microtime(true);
        $this->hints = [];
        $this->blocked = false;
        $key = trim((string) $key) !== '' ? trim((string) $key) : null;

        $url = PublicUrl::normalize($input);
        if ($url === null) {
            return $this->problem('error', 'That does not look like a web address. Paste the address of your store or of your product list.');
        }

        // A link pasted with its key in it: the key is kept apart
        // (encrypted), never in the address we save or show.
        [$url, $param, $linkKey] = self::withoutKey($url);
        $key ??= $linkKey;
        $this->key = $key;
        $refused = PublicUrl::problem($url);
        if ($refused !== null) {
            return $this->problem('error', $refused, $url);
        }

        $sheet = self::googleSheetCsv($url);
        if ($sheet !== null) {
            return $this->checkList($sheet, $url, $key, true);
        }
        if ($key !== null) {
            return $this->checkList($url, $url, $key, false, $param);
        }

        $finalUrl = $url;
        $response = $this->fetch($url, 'text/html,application/json;q=0.9,text/csv;q=0.9,application/xml;q=0.8,*/*;q=0.5', $finalUrl);
        if ($response === null) {
            return $this->problem('error', 'We could not reach '.self::host($url).'. Check the address and that the site is up.', $url);
        }

        if ($response->successful()) {
            $list = ProductListReader::decode($response->body(), $response->header('Content-Type'));
            if ($list !== null && $list['format'] !== 'sitemap') {
                return $this->listResult($list, $finalUrl, $url, [], false);
            }
            if ($list !== null) {
                return $this->checkStore($finalUrl, null, $finalUrl);
            }
            $this->noteHints($response->body(), $response);

            return $this->checkStore($finalUrl, $response->body(), null);
        }

        if (in_array($response->status(), [401, 403], true) && self::isJson($response)) {
            return $this->problem('needs_key', 'This product list is private: it asked for a key. Enter the key and check again.', $url);
        }
        // The page itself refused us.
        if (in_array($response->status(), [401, 403, 429, 503], true)) {
            $this->blocked = true;
        }
        $this->noteHints($response->body(), $response);

        // The page itself refused us: the store's own feeds may not.
        return $this->checkStore($finalUrl, null, null);
    }

    /**
     * The result's import config, kept on the server for a few hours under
     * a token, so the browser never holds a key or a config. $scope ties
     * the token to where it may be used (a vendor's id, or the signup).
     */
    public static function remember(array $result, string $scope): ?string
    {
        if (($result['status'] ?? null) !== 'found' || empty($result['config'])) {
            return null;
        }
        $token = Str::random(40);
        Cache::put('catalog-check:'.$token, Crypt::encryptString(json_encode([
            'scope' => $scope,
            'config' => $result['config'],
            'source' => $result['source'],
            'count' => $result['count'],
            'url' => $result['url'],
            'platform' => $result['platform'] ?? null,
        ])), now()->addHours(self::TOKEN_HOURS));

        return $token;
    }

    /** What remember() kept for $token in $scope, or null. */
    public static function recall(?string $token, string $scope): ?array
    {
        if (!is_string($token) || preg_match('~^[A-Za-z0-9]{40}$~', $token) !== 1) {
            return null;
        }
        $stored = Cache::get('catalog-check:'.$token);
        if (!is_string($stored)) {
            return null;
        }
        try {
            $kept = json_decode(Crypt::decryptString($stored), true);
        } catch (\Throwable) {
            return null;
        }

        return is_array($kept) && ($kept['scope'] ?? null) === $scope ? $kept : null;
    }

    /** The result without what stays on the server, for the browser. */
    public static function forBrowser(array $result, ?string $token): array
    {
        unset($result['config']);
        $result['token'] = $token;

        return $result;
    }

    /**
     * $url without a key in its query (?key=…, ?token=…), the parameter's
     * name and the key. The address is unchanged when it carries none.
     *
     * @return array{0: string, 1: string|null, 2: string|null}
     */
    public static function withoutKey(string $url): array
    {
        $parts = parse_url($url);
        $query = (string) ($parts['query'] ?? '');
        if ($query === '') {
            return [$url, null, null];
        }
        $kept = [];
        $param = null;
        $key = null;
        foreach (explode('&', $query) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $value = trim(rawurldecode($value));
            if ($param === null && $value !== '' && in_array(strtolower(rawurldecode($name)), self::KEY_PARAMS, true)) {
                $param = rawurldecode($name);
                $key = $value;

                continue;
            }
            $kept[] = $pair;
        }
        if ($param === null) {
            return [$url, null, null];
        }
        $base = strtok($url, '?#');
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        return [$base.($kept !== [] ? '?'.implode('&', $kept) : '').$fragment, $param, $key];
    }

    /**
     * A Google Sheet's address as its CSV download: shared ("Anyone with
     * the link") or published sheets. A file kept in Google Drive (a CSV a
     * vendor shared, Pioneer, Dec 2026) as its download. Null for anything
     * else.
     */
    public static function googleSheetCsv(string $url): ?string
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        parse_str((string) ($parts['query'] ?? ''), $query);
        if ($host === 'drive.google.com') {
            $id = preg_match('~^/file/d/([\w-]+)~', $path, $m) === 1 ? $m[1] : ($query['id'] ?? null);

            return is_string($id) && preg_match('~^[\w-]+$~', $id) === 1
                ? 'https://drive.google.com/uc?export=download&id='.$id
                : null;
        }
        if ($host !== 'docs.google.com') {
            return null;
        }
        $gid = $query['gid'] ?? null;
        if (preg_match('~(?:^|[&#])gid=(\d+)~', (string) ($parts['fragment'] ?? ''), $m) === 1) {
            $gid = $m[1];
        }
        $tab = is_scalar($gid) && preg_match('~^\d+$~', (string) $gid) === 1 ? '&gid='.$gid : '';

        if (preg_match('~^/spreadsheets/d/e/([\w-]+)~', $path, $m) === 1) {
            return 'https://docs.google.com/spreadsheets/d/e/'.$m[1].'/pub?output=csv'.$tab;
        }
        if (preg_match('~^/spreadsheets/d/([\w-]+)~', $path, $m) === 1) {
            return 'https://docs.google.com/spreadsheets/d/'.$m[1].'/export?format=csv'.$tab;
        }

        return null;
    }

    /**
     * A product list at $listUrl, with its key when it needs one: sent as
     * a Bearer token, else in the address as key, api_key or token.
     */
    private function checkList(string $listUrl, string $shownUrl, ?string $key, bool $sheet, ?string $param = null): array
    {
        $attempts = $key === null
            ? [[[], [], null]]
            : [
                [['Authorization' => 'Bearer '.$key], [], ['key_header' => 'Authorization']],
                [[], ['key' => $key], ['key_param' => 'key']],
                [[], ['api_key' => $key], ['key_param' => 'api_key']],
                [[], ['token' => $key], ['key_param' => 'token']],
            ];
        // The link carried its key in a parameter: send it the same way first.
        if ($key !== null && $param !== null) {
            $attempts = array_values(array_filter($attempts, fn (array $a) => ($a[2]['key_param'] ?? null) !== $param));
            array_unshift($attempts, [[], [$param => $key], ['key_param' => $param]]);
        }

        // A file in Google Drive that will not open gets one answer, how to
        // share it, whatever Google sent back: a sign-in page, a refusal,
        // or redirects we stopped following.
        $drive = $sheet && str_contains(strtolower($listUrl), '//drive.google.com/')
            ? $this->problem('not_found', 'We could not open the file in Google Drive. In Drive, click Share and set General access to "Anyone with the link" (Viewer), then check again. It has to be a CSV file. For an Excel file, save it as a Google Sheet (File, then Save as Google Sheets) and paste that link.', $shownUrl, ['product_list'])
            : null;

        $last = null;
        foreach ($attempts as [$headers, $query, $selectors]) {
            $finalUrl = $listUrl;
            $response = $this->fetch(self::withQuery($listUrl, $query), 'application/json, text/csv;q=0.9, application/xml;q=0.8, */*;q=0.5', $finalUrl, $headers);
            if ($response === null) {
                return $drive ?? $this->problem('error', 'We could not reach '.self::host($listUrl).'. Check the address and that the site is up.', $shownUrl);
            }
            $last = $response;
            if ($key !== null && in_array($response->status(), [400, 401, 403], true)) {
                continue;
            }
            if (!$response->successful()) {
                break;
            }

            $list = ProductListReader::decode($response->body(), $response->header('Content-Type'));
            if ($list === null || $list['format'] === 'sitemap') {
                if ($drive !== null) {
                    return $drive;
                }

                return $sheet
                    ? $this->problem('not_found', 'We could not open the Google Sheet. In Google Sheets, click Share and set General access to "Anyone with the link" (Viewer), then check again.', $shownUrl, ['product_list'])
                    : $this->problem('not_found', 'That address is a web page, not a product list.', $shownUrl, ['product_list']);
            }

            $keyConfig = $key === null ? [] : ['selectors' => $selectors, 'auth' => ['feed_key' => $key]];

            return $this->listResult($list, $listUrl, $shownUrl, $keyConfig, $sheet);
        }

        if ($drive !== null) {
            return $drive;
        }

        if ($last !== null && in_array($last->status(), [400, 401, 403], true)) {
            return $this->problem('needs_key', $key === null
                ? 'This product list is private: it asked for a key.'
                : 'The list refused the key. Check that the whole key was copied, with nothing added.', $shownUrl);
        }

        return $this->problem('error', 'The list answered "'.($last?->status() ?? 'no answer').'"'.($last?->status() === 404 ? ' (not found). Check the address.' : '.'), $shownUrl);
    }

    /** The result for a product list we fetched and decoded. */
    private function listResult(array $list, string $listUrl, string $shownUrl, array $keyConfig, bool $sheet): array
    {
        $origin = $sheet ? null : self::origin($listUrl);
        $reader = new ProductListReader($origin);
        $listings = $reader->listings($list['products']);
        if ($listings === []) {
            $why = $list['note'] ?? $reader->whatIsMissing($list['products']) ?? 'No product in it has both a name and a price.';

            return $this->problem('not_found', 'We read the '.($sheet ? 'sheet' : 'list').' but found no products we can list. '.$why, $shownUrl, ['product_list']);
        }

        $shopify = self::isShopifyList($list['products']);
        $more = ($list['total_pages'] ?? 1) > 1;

        return $this->found(
            $shopify ? 'shopify' : 'product_list',
            $shownUrl,
            $origin,
            $listings,
            count($listings),
            null,
            [
                'type' => ScrapingConfig::TYPE_JSON_FEED,
                'products_url' => $listUrl,
                'store_url' => $origin,
                'selectors' => $keyConfig['selectors'] ?? [],
                'auth_credentials' => $keyConfig['auth'] ?? null,
            ],
            $list['currency'],
            $more ? ['The list has more pages; the import reads every page.'] : []
        );
    }

    /**
     * A store: the WooCommerce Store API, /products.json, then product
     * pages. $html is the page the vendor gave (null when it refused us),
     * $sitemap a sitemap the vendor gave.
     */
    private function checkStore(string $pageUrl, ?string $html, ?string $sitemap): array
    {
        $origin = (string) self::origin($pageUrl);

        if (!in_array('shopify', $this->hints, true)) {
            $woo = $this->checkWoo($origin);
            if ($woo !== null) {
                return $woo;
            }
        }

        $products = $this->checkProductsJson($origin);
        if ($products !== null) {
            return $products;
        }

        $pages = $this->checkProductPages($origin, $pageUrl, $html, $sitemap);
        if ($pages !== null) {
            return $pages;
        }

        return $this->nothingFound($pageUrl);
    }

    private function checkWoo(string $origin): ?array
    {
        $listings = [];
        $total = 0;
        foreach (['simple', 'variation'] as $type) {
            $response = $this->fetch($origin.'/wp-json/wc/store/v1/products?type='.$type.'&per_page=50', 'application/json');
            if ($response === null || !$response->successful() || !self::isJson($response)) {
                if ($type === 'simple') {
                    return null;
                }
                break;
            }
            $this->hints[] = 'wordpress';
            $items = $response->json();
            if (!is_array($items) || !array_is_list($items)) {
                return null;
            }
            foreach ($items as $item) {
                try {
                    $listing = is_array($item) ? RunWooStoreIngestJob::listingFor($item) : null;
                } catch (\Throwable) {
                    $listing = null; // a product in a shape we did not expect
                }
                if ($listing !== null) {
                    $listings[] = $listing;
                }
            }
            $total += max(count($items), (int) ($response->header('X-WP-Total') ?: 0));
        }

        if ($listings === []) {
            return null;
        }

        $currency = $listings[0]['raw_data']['currency'] ?? null;

        return $this->found('woo_store', $origin, $origin, $listings, max($total, count($listings)), null, [
            'type' => ScrapingConfig::TYPE_WOO_STORE,
            'products_url' => $origin,
            'store_url' => $origin,
            'selectors' => [],
            'auth_credentials' => null,
        ], is_string($currency) ? strtoupper($currency) : null, []);
    }

    private function checkProductsJson(string $origin): ?array
    {
        $listUrl = $origin.'/products.json?limit=250';
        $response = $this->fetch($listUrl, 'application/json');
        if ($response === null || !$response->successful()) {
            return null;
        }
        $list = ProductListReader::decode($response->body(), $response->header('Content-Type'));
        if ($list === null || $list['format'] !== 'json' || $list['products'] === []) {
            return null;
        }
        $listings = (new ProductListReader($origin))->listings($list['products']);
        if ($listings === []) {
            return null;
        }
        $shopify = self::isShopifyList($list['products']) || in_array('shopify', $this->hints, true);

        return $this->found($shopify ? 'shopify' : 'product_list', $origin, $origin, $listings, count($listings), null, [
            'type' => ScrapingConfig::TYPE_JSON_FEED,
            'products_url' => $listUrl,
            'store_url' => $origin,
            'selectors' => [],
            'auth_credentials' => null,
        ], $list['currency'], count($list['products']) >= 250 ? ['The store has more than 250 products; the import reads every page.'] : []);
    }

    /**
     * Product pages with schema.org Product data. Candidate pages come
     * from the sitemap(s) and the links on the page given; pages are
     * grouped by address shape and a few pages of the likeliest groups are
     * read until one group turns out to be product pages.
     */
    private function checkProductPages(string $origin, string $pageUrl, ?string $html, ?string $sitemap): ?array
    {
        $host = self::host($origin);
        $parser = new RunJsonLdIngestJob(new ScrapingConfig(['selectors' => [], 'auth_credentials' => null]));

        // The page given may itself be a product page.
        $given = $html !== null ? self::pageListings($parser, $html, $pageUrl) : [];

        $pageLinks = $html !== null ? self::sameHostLinks($html, $pageUrl, $host) : [];
        [$sitemapUrls, $sitemapOf] = $this->sitemapUrls($origin, $sitemap, $host);

        $candidates = array_values(array_unique(array_merge($pageLinks, $sitemapUrls)));
        $groups = [];
        foreach ($candidates as $url) {
            $shape = self::shape((string) parse_url($url, PHP_URL_PATH));
            if ($shape !== null) {
                $groups[$shape['key']] ??= ['shape' => $shape, 'urls' => []];
                $groups[$shape['key']]['urls'][] = $url;
            }
        }
        if ($given !== []) {
            $shape = self::shape((string) parse_url($pageUrl, PHP_URL_PATH));
            if ($shape !== null) {
                $groups[$shape['key']] ??= ['shape' => $shape, 'urls' => []];
                $groups[$shape['key']]['given'] = true;
                if (!in_array($pageUrl, $groups[$shape['key']]['urls'], true)) {
                    $groups[$shape['key']]['urls'][] = $pageUrl;
                }
            }
        }
        if ($groups === []) {
            return null;
        }

        uasort($groups, fn (array $a, array $b) => self::groupScore($b) <=> self::groupScore($a));

        $reads = 0;
        foreach (array_slice($groups, 0, 4, true) as $group) {
            if ($reads >= self::MAX_PAGE_READS || $this->secondsLeft() < 3) {
                break;
            }
            $listings = !empty($group['given']) ? $given : [];
            $read = !empty($group['given']) ? [$pageUrl] : [];
            foreach (self::likelyProducts($group['urls']) as $url) {
                if ($listings !== [] || count($read) >= 2 || $reads >= self::MAX_PAGE_READS || $this->secondsLeft() < 3) {
                    break;
                }
                if (in_array($url, $read, true)) {
                    continue;
                }
                $read[] = $url;
                $reads++;
                $page = $this->fetch($url, 'text/html,application/xhtml+xml');
                if ($page !== null && $page->successful()) {
                    array_push($listings, ...self::pageListings($parser, $page->body(), $url));
                }
            }
            if ($listings === []) {
                continue;
            }

            // Product pages. Read a few more for the preview.
            foreach (self::likelyProducts($group['urls']) as $url) {
                if (count($read) >= 6 || $reads >= self::MAX_PAGE_READS || $this->secondsLeft() < 4) {
                    break;
                }
                if (in_array($url, $read, true)) {
                    continue;
                }
                $read[] = $url;
                $reads++;
                $page = $this->fetch($url, 'text/html,application/xhtml+xml');
                if ($page !== null && $page->successful()) {
                    array_push($listings, ...self::pageListings($parser, $page->body(), $url));
                }
            }

            return $this->pagesResult($group, $listings, $origin, $pageUrl, $pageLinks, $sitemapUrls, $sitemapOf);
        }

        return null;
    }

    /**
     * The listings on a product page; none when its data is in a shape we
     * did not expect.
     *
     * @return list<array<string, mixed>>
     */
    private static function pageListings(RunJsonLdIngestJob $parser, string $html, string $url): array
    {
        try {
            return $parser->listingsOnPage($html, $url);
        } catch (\Throwable) {
            return [];
        }
    }

    /** The result for a group of product pages, with the config that follows them. */
    private function pagesResult(array $group, array $listings, string $origin, string $pageUrl, array $pageLinks, array $sitemapUrls, array $sitemapOf): array
    {
        $pattern = $group['shape']['pattern'];
        $matches = fn (string $url) => preg_match($pattern, (string) parse_url($url, PHP_URL_PATH)) === 1;
        $inSitemap = array_values(array_filter($sitemapUrls, $matches));
        $onPage = array_values(array_filter($pageLinks, $matches));

        // The sitemap that lists most of these pages, when it is a .xml
        // address the importer reads as a sitemap.
        $bySitemap = [];
        foreach ($inSitemap as $url) {
            $source = $sitemapOf[$url] ?? null;
            if ($source !== null && str_ends_with(strtolower((string) parse_url($source, PHP_URL_PATH)), '.xml')) {
                $bySitemap[$source] = ($bySitemap[$source] ?? 0) + 1;
            }
        }
        arsort($bySitemap);
        $bestSitemap = array_key_first($bySitemap);
        $sitemapCount = $bestSitemap !== null ? $bySitemap[$bestSitemap] : 0;

        $notes = [];
        if ($bestSitemap !== null && $sitemapCount >= count($onPage)) {
            $count = $sitemapCount;
            $config = [
                'type' => ScrapingConfig::TYPE_JSON_LD,
                'products_url' => $bestSitemap,
                'store_url' => $origin,
                'selectors' => ['url_pattern' => $pattern, 'max_products' => self::maxProducts($count)],
            ];
        } elseif ($onPage !== []) {
            $count = count($onPage);
            $config = [
                'type' => ScrapingConfig::TYPE_JSON_LD,
                'products_url' => $pageUrl,
                'store_url' => $origin,
                'selectors' => [
                    'link_pattern' => self::linkPattern($group['shape'], self::host($origin)),
                    'base_url' => $origin,
                    'max_products' => self::maxProducts($count),
                ],
            ];
            if ($sitemapCount > 0) {
                $notes[] = 'This page links to more products than your sitemap lists, so we follow the links on this page.';
            }
        } else {
            // Only the page given is a product page.
            $count = 1;
            $config = null;
            $notes[] = 'This is one product page. Check your store\'s home page or catalog page to find every product.';
        }

        $currency = null;
        foreach ($listings as $listing) {
            $currency ??= $listing['raw_data']['currency'] ?? null;
        }
        if ($config !== null && is_string($currency) && $currency !== '') {
            $config['auth_credentials'] = ['currency_code' => strtoupper($currency)];
        }

        if ($config === null) {
            $result = $this->problem('not_found', 'We can read this product page, but could not find your other products from it.', $pageUrl, ['product_list']);
            $result['preview'] = $this->preview($listings);

            return $result;
        }

        return $this->found('product_pages', $pageUrl, $origin, $listings, count($listings), $count, $config,
            is_string($currency) ? strtoupper($currency) : null, $notes);
    }

    /**
     * Shopify's /products.json: handles and body_html. ThePeptide.ca
     * answers /products.json with its own list, which has handles only.
     */
    private static function isShopifyList(array $products): bool
    {
        $first = $products[0] ?? null;

        return is_array($first) && array_key_exists('handle', $first) && array_key_exists('body_html', $first);
    }

    /** Nothing we can read: why, and what the vendor can do. */
    private function nothingFound(string $pageUrl): array
    {
        $advice = [];
        if (in_array('wordpress', $this->hints, true)) {
            $advice[] = 'woo_key';
        }
        $advice[] = 'product_list';

        if ($this->blocked) {
            return $this->problem('blocked', 'Your website\'s security blocked our check'
                .(in_array('cloudflare', $this->hints, true) ? ' (Cloudflare)' : '')
                .', so we could not see your products.', $pageUrl, array_merge(['allow_bot'], $advice));
        }

        return $this->problem('not_found', in_array('wordpress', $this->hints, true)
            ? 'Your store runs on WordPress, but its product list is switched off for visitors, so we could not read your products.'
            : 'We could not find your products automatically. Your product pages do not carry the product details (name, price, size) that we read.',
            $pageUrl, $advice);
    }

    /**
     * A found result.
     *
     * @param  list<array<string, mixed>>  $listings
     * @param  list<string>  $notes
     */
    private function found(string $source, string $url, ?string $storeUrl, array $listings, int $count, ?int $pages, array $config, ?string $currency, array $notes): array
    {
        $labels = [
            'woo_store' => 'your WooCommerce store',
            'shopify' => 'your Shopify store',
            'product_pages' => 'your product pages',
            'product_list' => 'your product list',
        ];
        $what = $pages !== null
            ? 'about '.$pages.' product '.Str::plural('page', $pages)
            : $count.' '.Str::plural('product', $count);

        return [
            'status' => 'found',
            'source' => $source,
            'source_label' => $labels[$source] ?? 'your store',
            'url' => $url,
            'store_url' => $storeUrl,
            'count' => $count,
            'pages' => $pages,
            'currency' => $currency,
            'message' => 'We can import your products from '.($labels[$source] ?? 'your store').': '.$what.' found.',
            'reason' => null,
            'advice' => [],
            'platform' => in_array('shopify', $this->hints, true) || $source === 'shopify' ? 'shopify'
                : (in_array('wordpress', $this->hints, true) ? 'wordpress' : null),
            'notes' => array_values(array_merge($notes, $this->listingNotes($listings, $source))),
            'preview' => $this->preview($listings),
            'config' => $config,
        ];
    }

    /** @param  list<string>  $advice */
    private function problem(string $status, string $reason, ?string $url = null, array $advice = []): array
    {
        return [
            'status' => $status,
            'source' => null,
            'source_label' => null,
            'url' => $url,
            'store_url' => $url !== null ? self::origin($url) : null,
            'count' => 0,
            'pages' => null,
            'currency' => null,
            'message' => null,
            'reason' => $reason,
            'advice' => array_values(array_unique($advice)),
            'platform' => in_array('wordpress', $this->hints, true) ? 'wordpress' : (in_array('shopify', $this->hints, true) ? 'shopify' : null),
            'notes' => [],
            'preview' => [],
            'config' => null,
        ];
    }

    /**
     * Up to a dozen listings as the check shows them, each with the
     * compare page a new product of that name is filed under.
     *
     * @param  list<array<string, mixed>>  $listings
     * @return list<array<string, mixed>>
     */
    private function preview(array $listings): array
    {
        $ingestion = app(IngestionService::class);
        $categories = [];
        $rows = [];
        foreach (array_slice($listings, 0, self::PREVIEW_ROWS) as $listing) {
            $categoryId = $ingestion->categoryFor($listing['name'] ?? null);
            if ($categoryId !== null && !array_key_exists($categoryId, $categories)) {
                $category = ProductCategory::find($categoryId);
                $categories[$categoryId] = $category ? ['name' => $category->name, 'slug' => $category->slug] : null;
            }
            $rows[] = [
                'name' => $listing['name'] ?? null,
                'size' => $listing['dosage'] ?? null,
                'price' => isset($listing['price']) ? round((float) $listing['price'], 2) : null,
                'sale_price' => isset($listing['discount_price']) && $listing['discount_price'] !== null ? round((float) $listing['discount_price'], 2) : null,
                'in_stock' => match ($listing['stock_status'] ?? null) {
                    'in_stock', 'instock' => true,
                    'out_of_stock', 'outofstock' => false,
                    default => null,
                },
                'url' => $this->withoutKeyText($listing['source_url'] ?? null),
                'compare' => $categoryId !== null ? ($categories[$categoryId] ?? null) : null,
            ];
        }

        return $rows;
    }

    /** $text, or null when it carries the key of the list being checked. */
    private function withoutKeyText(mixed $text): ?string
    {
        if (!is_string($text) || $text === '') {
            return null;
        }
        if ($this->key !== null && (str_contains($text, $this->key) || str_contains($text, rawurlencode($this->key)))) {
            return null;
        }

        return $text;
    }

    /**
     * Plain notes on what the listings lack: links, photos, sizes, a
     * compare page.
     *
     * @param  list<array<string, mixed>>  $listings
     * @return list<string>
     */
    private function listingNotes(array $listings, string $source): array
    {
        $total = count($listings);
        if ($total === 0) {
            return [];
        }
        $noUrl = count(array_filter($listings, fn (array $l) => empty($l['source_url'])));
        $noPhoto = count(array_filter($listings, fn (array $l) => empty($l['image_url'])));
        $noSize = count(array_filter($listings, fn (array $l) => empty($l['dosage'])));

        $notes = [];
        $sample = $source === 'product_pages' ? ' in the pages we read' : '';
        if ($noUrl > 0) {
            $notes[] = ($noUrl === $total ? 'None of the products have a link to their page' : $noUrl.' of '.$total.' products have no link to their page').$sample.'. Add a "url" for each product.';
        }
        if ($noPhoto > 0) {
            $notes[] = ($noPhoto === $total ? 'None of the products have a photo' : $noPhoto.' of '.$total.' products have no photo').$sample.'. Add an "image_url" (a full https link) for each product.';
        }
        if ($noSize > 0) {
            $notes[] = ($noSize === $total ? 'None of the products show a size' : $noSize.' of '.$total.' products show no size').$sample.' (like 10mg). Put the size in the name or a "size" field.';
        }

        return $notes;
    }

    /**
     * Page addresses from the sitemaps: those robots.txt names, else
     * /sitemap.xml and /sitemap_index.xml. A sitemap index is followed one
     * level, product sitemaps first. Each address remembers its sitemap.
     *
     * @return array{0: list<string>, 1: array<string, string>}
     */
    private function sitemapUrls(string $origin, ?string $given, string $host): array
    {
        $roots = [];
        if ($given !== null) {
            $roots[] = $given;
        } else {
            $robots = $this->fetch($origin.'/robots.txt', 'text/plain');
            if ($robots !== null && $robots->successful() && preg_match_all('~^\s*sitemap:\s*(\S+)~im', $robots->body(), $m)) {
                foreach ($m[1] as $sitemap) {
                    if (self::sameHost($sitemap, $host)) {
                        $roots[] = $sitemap;
                    }
                }
            }
            $roots = array_slice(array_values(array_unique($roots)), 0, 4);
            if ($roots === []) {
                $roots = [$origin.'/sitemap.xml', $origin.'/sitemap_index.xml'];
            }
        }

        $urls = [];
        $of = [];
        foreach ($roots as $root) {
            if ($this->secondsLeft() < 8 || count($urls) >= self::MAX_SITEMAP_URLS) {
                break;
            }
            $xml = $this->fetch($root, 'application/xml,text/xml;q=0.9,*/*;q=0.8');
            if ($xml === null || !$xml->successful()) {
                continue;
            }
            [$locs, $isIndex] = RunJsonLdIngestJob::sitemapLocs($xml->body());
            if (!$isIndex) {
                foreach ($locs as $loc) {
                    if (self::sameHost($loc, $host) && !isset($of[$loc])) {
                        $urls[] = $loc;
                        $of[$loc] = $root;
                    }
                }
                if ($root === $origin.'/sitemap.xml' && $locs !== []) {
                    break; // /sitemap_index.xml would repeat it
                }

                continue;
            }

            $children = array_values(array_filter($locs, fn (string $loc) => self::sameHost($loc, $host)));
            usort($children, fn (string $a, string $b) => (stripos($b, 'product') !== false) <=> (stripos($a, 'product') !== false));
            foreach (array_slice($children, 0, self::MAX_CHILD_SITEMAPS) as $child) {
                if ($this->secondsLeft() < 8) {
                    break;
                }
                $childXml = $this->fetch($child, 'application/xml,text/xml;q=0.9,*/*;q=0.8');
                if ($childXml === null || !$childXml->successful()) {
                    continue;
                }
                [$childLocs] = RunJsonLdIngestJob::sitemapLocs($childXml->body());
                foreach ($childLocs as $loc) {
                    if (self::sameHost($loc, $host) && !isset($of[$loc])) {
                        $urls[] = $loc;
                        $of[$loc] = $child;
                    }
                }
            }
        }

        return [array_slice($urls, 0, self::MAX_SITEMAP_URLS), $of];
    }

    /**
     * An address shape: "/products/*", "/catalogue/*\/*", "/producten/*.html".
     * The first folder is kept; the rest vary. Null for the home page.
     *
     * @return array{key: string, first: string, depth: int, ext: string, pattern: string}|null
     */
    private static function shape(string $path): ?array
    {
        $trimmed = trim($path, '/');
        if ($trimmed === '') {
            return null;
        }
        $segments = explode('/', $trimmed);
        $last = (string) end($segments);
        $ext = preg_match('~\.(html?|php|aspx?)$~i', $last, $m) === 1 ? strtolower($m[1]) : '';
        $depth = count($segments);
        $first = strtolower($segments[0]);
        $extPattern = $ext !== '' ? '\.'.$ext : '';
        $extRegex = $ext !== '' ? '\.'.preg_quote($ext, '~') : '/?';

        if ($depth === 1) {
            return [
                'key' => '/*'.($ext !== '' ? '.'.$ext : ''),
                'first' => '',
                'depth' => 1,
                'ext' => $ext,
                'pattern' => '~^/[^/]+'.($ext !== '' ? $extPattern : '/?').'$~i',
            ];
        }

        $bundles = $depth >= 3 ? '(?!(?:'.self::BUNDLE_SEGMENTS.')/)' : '';

        return [
            'key' => '/'.$first.str_repeat('/*', $depth - 1).($ext !== '' ? '.'.$ext : ''),
            'first' => $first,
            'depth' => $depth,
            'ext' => $ext,
            'pattern' => '~^/'.preg_quote($segments[0], '~').'/'.$bundles.implode('/', array_fill(0, $depth - 1, '[^/]+')).$extRegex.'$~i',
        ];
    }

    /** A product-page link in a page's HTML, for the importer's link_pattern. */
    private static function linkPattern(array $shape, string $host): string
    {
        $segment = '[^/"\'?#]+';
        $hostPattern = preg_quote((string) preg_replace('~^www\.~', '', $host), '~');
        $ext = $shape['ext'] !== '' ? '\.'.preg_quote($shape['ext'], '~') : '';
        $path = $shape['depth'] === 1
            ? '/'.$segment.$ext
            : '/'.preg_quote($shape['first'], '~').str_repeat('/'.$segment, $shape['depth'] - 1).$ext;

        return '~href=["\'](?:https?://(?:www\.)?'.$hostPattern.')?('.$path.')/?["\'?#]~i';
    }

    /** Which groups to read first: product-like folders, peptide words, size. */
    private static function groupScore(array $group): float
    {
        $first = $group['shape']['first'];
        $score = 0.0;
        if (!empty($group['given'])) {
            $score += 1000;
        }
        if (in_array($first, self::PRODUCT_SEGMENTS, true)) {
            $score += 100;
        }
        if (in_array($first, self::OTHER_SEGMENTS, true)) {
            $score -= 100;
        }
        $urls = $group['urls'];
        $peptide = count(array_filter($urls, fn (string $url) => preg_match(self::PEPTIDE_WORDS, (string) parse_url($url, PHP_URL_PATH)) === 1));
        $score += 60 * ($peptide / max(1, count($urls)));
        $score += min(30, 6 * log(max(1, count($urls))));
        if (count($urls) < 2 && empty($group['given'])) {
            $score -= 40;
        }

        return $score;
    }

    /**
     * A group's addresses, peptide-looking ones first.
     *
     * @param  list<string>  $urls
     * @return list<string>
     */
    private static function likelyProducts(array $urls): array
    {
        $scored = [];
        foreach ($urls as $i => $url) {
            $scored[] = [preg_match(self::PEPTIDE_WORDS, (string) parse_url($url, PHP_URL_PATH)) === 1 ? 0 : 1, $i, $url];
        }
        sort($scored);

        return array_map(fn (array $row) => $row[2], $scored);
    }

    /**
     * Same-site links on a page, absolute, without query or fragment.
     *
     * @return list<string>
     */
    private static function sameHostLinks(string $html, string $pageUrl, string $host): array
    {
        preg_match_all('~href\s*=\s*["\']([^"\'#]+)["\'#]~i', $html, $m);
        $links = [];
        foreach ($m[1] ?? [] as $href) {
            $href = html_entity_decode(trim($href), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($href === '' || preg_match('~^(mailto|tel|javascript|data):~i', $href) === 1) {
                continue;
            }
            $absolute = PublicUrl::resolve($pageUrl, $href);
            $absolute = (string) preg_replace('~[?#].*$~', '', $absolute);
            if (self::sameHost($absolute, $host) && preg_match('~\.(css|js|png|jpe?g|webp|gif|svg|ico|pdf|xml|json|webmanifest|woff2?)$~i', $absolute) !== 1) {
                $links[] = $absolute;
            }
        }

        return array_values(array_unique($links));
    }

    private static function maxProducts(int $count): int
    {
        return max(100, min(500, $count + 50));
    }

    /** Notes the platform from the page: WordPress, Shopify, Cloudflare. */
    private function noteHints(string $body, Response $response): void
    {
        $head = strtolower(substr($body, 0, 200000));
        if (str_contains($head, 'wp-content') || str_contains($head, 'wp-json') || str_contains($head, 'woocommerce')) {
            $this->hints[] = 'wordpress';
        }
        if (str_contains($head, 'cdn.shopify.com') || str_contains($head, 'shopify.theme')) {
            $this->hints[] = 'shopify';
        }
        if (stripos((string) $response->header('Server'), 'cloudflare') !== false) {
            $this->hints[] = 'cloudflare';
        }
        $this->hints = array_values(array_unique($this->hints));
    }

    /**
     * A bot check or firewall page (Cloudflare's "Just a moment…") rather
     * than a real answer. A plain 403 on one address (Index Peptides
     * answers /wp-json with one) is not: the site may simply not have it.
     */
    private function isChallenge(Response $response): bool
    {
        if (!in_array($response->status(), [403, 429, 503], true) || self::isJson($response)) {
            return false;
        }
        $body = strtolower(substr($response->body(), 0, 20000));
        $cloudflare = stripos((string) $response->header('Server'), 'cloudflare') !== false;
        if ($cloudflare) {
            $this->hints[] = 'cloudflare';
            $this->hints = array_values(array_unique($this->hints));
        }
        $challenge = str_contains($body, 'cf-chl') || str_contains($body, 'just a moment') || str_contains($body, 'challenge-platform')
            || str_contains($body, 'attention required') || str_contains($body, 'captcha');

        return $challenge || ($cloudflare && $response->status() === 403);
    }

    /**
     * GET $url within the check's time, or null when it failed.
     *
     * @param  array<string, string>  $headers
     */
    private function fetch(string $url, string $accept, ?string &$finalUrl = null, array $headers = []): ?Response
    {
        $left = $this->secondsLeft();
        if ($left < 1.5) {
            return null;
        }
        try {
            $response = PublicUrl::get($url, ['User-Agent' => self::USER_AGENT, 'Accept' => $accept] + $headers, (int) max(2, min(12, floor($left))), $finalUrl);
        } catch (\Throwable) {
            return null; // refused (PublicUrlRefused), timed out or unreachable
        }
        if ($this->isChallenge($response)) {
            $this->blocked = true;
        }

        return $response;
    }

    private function secondsLeft(): float
    {
        return self::DEADLINE_SECONDS - (microtime(true) - $this->startedAt);
    }

    private static function isJson(Response $response): bool
    {
        if (str_contains(strtolower((string) $response->header('Content-Type')), 'json')) {
            return true;
        }
        $start = ltrim(substr($response->body(), 0, 10));

        return $start !== '' && ($start[0] === '{' || $start[0] === '[');
    }

    private static function withQuery(string $url, array $params): string
    {
        if ($params === []) {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private static function origin(string $url): ?string
    {
        $parts = parse_url($url);

        return !empty($parts['host']) ? strtolower($parts['scheme'] ?? 'https').'://'.strtolower($parts['host']) : null;
    }

    private static function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    /** The same site, with or without www. */
    private static function sameHost(string $url, string $host): bool
    {
        $strip = fn (string $h) => (string) preg_replace('~^www\.~', '', strtolower($h));

        return $strip(self::host($url)) === $strip($host);
    }
}
