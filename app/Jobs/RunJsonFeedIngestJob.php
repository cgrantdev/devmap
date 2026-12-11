<?php

namespace App\Jobs;

use App\Helpers\ImageHelper;
use App\Jobs\Concerns\OnePerScrapingConfig;
use App\Models\ScrapedProduct;
use App\Models\ScrapingConfig;
use App\Models\VendorSetting;
use App\Services\IngestionService;
use App\Support\VendorSyncLimit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Ingest products from a generic JSON feed.
 *
 * Two shapes are accepted out of the box so vendors don't have to refactor
 * their endpoint to match a single canonical schema before we wire them up:
 *
 *   Canonical:
 *     { "products": [ { name, url, image_url, price, sale_price, ... } ] }
 *
 *   Variant-keyed (Instant Peptides style):
 *     { "products": [ { name, url, variants: [ { size, unit, price,
 *                                                  pack_qty, in_stock, form } ] } ] }
 *     Each variant becomes its own staged product, with name suffixed by
 *     the pack quantity ("BPC-157 500mcg Capsules — 3 pack").
 *
 *   Own field names (ThePeptide.ca's catalogue.json, Dec 2026):
 *     { "products": [ { title, url, variants: [ { title, mg, priceCad,
 *                                                  inStock, sku } ] } ] }
 *     selectors.fields names the feed's field for each of ours, and each
 *     size is read as one canonical row (see rowsFromMappedFeed()).
 *
 * A feed that pages ({ page, total_pages, products }) is read page by
 * page with ?page=N.
 *
 * The feed URL is read from $config->products_url. Public feeds get no
 * auth. A private feed (Peptix USA, 5 Dec 2026) names a query parameter
 * in selectors.key_param, and each request carries the key saved on the
 * vendor's admin page (Integration tab, API Key: vendor_settings.api_key,
 * stored encrypted). The key goes into the request only: products_url,
 * logs, last_error and staged rows never hold it. That feed's photo URLs
 * carry the key too, so each photo is copied to our storage and the copy
 * is listed; a photo that cannot be copied is left out.
 */
class RunJsonFeedIngestJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, OnePerScrapingConfig, Queueable, SerializesModels;

    // One attempt per scheduled run: the schedule is the retry, so a failed
    // or killed run does not hit the vendor again minutes later.
    public int $tries = 1;

    public int $timeout = 600;
    public int $backoff = 30;

    /** Most pages read from a paged feed in one run. */
    private const MAX_PAGES = 40;

    /** The vendor's key while a private feed runs. Never stored or logged. */
    private ?string $feedKey = null;

    /** Photos of a private feed that could not be copied in this run. */
    private int $photosLeftOut = 0;

    public function __construct(public ScrapingConfig $config) {}

    public function handle(IngestionService $ingestion): void
    {
        $feedUrl = trim((string) ($this->config->products_url ?? ''));
        if ($feedUrl === '') {
            $this->recordFailure('Missing feed URL on scraping config');
            return;
        }

        $query = [];
        $keyParam = $this->keyParam();
        if ($keyParam !== null) {
            $this->feedKey = $this->savedKey($keyParam);
            if ($this->feedKey === null) {
                $this->recordFailure('No API key saved. Paste the key for this feed on the vendor\'s admin page: Integration tab, API Key.');
                return;
            }
            $query[$keyParam] = $this->feedKey;
        }

        // At most one fetch per vendor in 24 hours, whatever started this run.
        if (! VendorSyncLimit::claimForConfig($this->config)) {
            return;
        }

        $products = [];
        $pages = 1;
        for ($page = 1; $page <= $pages; $page++) {
            try {
                $response = Http::timeout(45)
                    ->acceptJson()
                    ->withHeaders(['User-Agent' => 'PeptideMap/1.0 ingest'])
                    ->get($this->withQuery($feedUrl, $query + ($page > 1 ? ['page' => $page] : [])));
            } catch (\Throwable $e) {
                $this->recordFailure('Feed request failed: ' . $e->getMessage());
                return;
            }

            if (!$response->successful()) {
                // What the feed said, and the length of the key sent (never
                // the key), tell a mistyped key from a refused server.
                $said = $this->feedSaid($response);
                $refused = $this->feedKey !== null && in_array($response->status(), [400, 401, 403], true)
                    ? ' Check the API key on the vendor\'s admin page (Integration tab). The key we sent is '
                        . strlen($this->feedKey) . ' characters long.'
                    : '';
                $this->recordFailure('HTTP ' . $response->status() . ' from ' . $feedUrl . ($page > 1 ? " (page {$page})" : '') . '.'
                    . ($said !== '' ? ' The feed said: "' . $said . '".' : '') . $refused);
                return;
            }

            $payload = $response->json();
            $rows = is_array($payload['products'] ?? null) ? $payload['products'] : null;
            if (!is_array($rows)) {
                // Some feeds put products at the top level rather than under a key.
                $rows = is_array($payload) ? $payload : null;
            }
            if (!is_array($rows)) {
                $this->recordFailure('Feed response did not contain a products array');
                return;
            }
            array_push($products, ...array_values($rows));

            // Paged feeds say how many pages there are on the first one.
            if ($page === 1 && is_numeric($payload['total_pages'] ?? null)) {
                $pages = max(1, min(self::MAX_PAGES, (int) $payload['total_pages']));
            }
        }

        // A feed with its own field names: one canonical row per size.
        $fields = $this->fieldMap();
        if ($fields !== null) {
            $products = $this->rowsFromMappedFeed($products, $fields);
        }

        $stagedCount = 0;
        foreach ($products as $p) {
            if (!is_array($p)) continue;

            // Variant-keyed feeds: emit one staged row per variant.
            if (!empty($p['variants']) && is_array($p['variants'])) {
                $imageUrl = $this->photo($p);
                foreach ($p['variants'] as $v) {
                    if (!is_array($v)) continue;

                    $variantName = $this->buildVariantName($p, $v);
                    $size = $this->buildSizeString($v);
                    $price = $v['price'] ?? null;
                    $salePrice = $v['sale_price'] ?? null;

                    if (!$price && !$salePrice) continue;

                    // Each variant needs its own URL: promote() matches an
                    // unlinked row to a product by URL, so variants sharing
                    // the product's URL all landed on the first variant's
                    // listing and overwrote its price. The vendor's variant
                    // URL when given, else a fragment per variant.
                    $variantUrl = is_string($v['url'] ?? null) && $v['url'] !== '' ? $v['url'] : ($p['url'] ?? null);
                    if (is_string($variantUrl) && count($p['variants']) > 1 && $variantUrl === ($p['url'] ?? null)) {
                        $fragment = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) ($size ?: $variantName))), '-');
                        $variantUrl .= (str_contains($variantUrl, '#') ? '-' : '#') . $fragment;
                    }

                    $staged = $ingestion->upsertStaged($this->config, $this->redact([
                        'source_type' => ScrapedProduct::SOURCE_JSON_FEED,
                        'external_id' => $this->variantExternalId($p, $v),
                        'source_url' => $variantUrl,
                        'name' => $variantName,
                        'description' => $p['description'] ?? null,
                        'price' => $price,
                        'discount_price' => $salePrice,
                        'image_url' => $imageUrl,
                        'stock_status' => $this->stockStatus($v['in_stock'] ?? null),
                        'raw_data' => ['parent' => $p['name'] ?? null, 'variant' => $v, 'size' => $size],
                    ]));

                    if ($staged) $stagedCount++;
                }
                continue;
            }

            // Canonical: one row per product. Accepts several common field
            // aliases so vendors don't have to reshape their existing feeds:
            //   image / thumbnail / images[0].src → image_url
            //   product_url / permalink → url. product_url first: Peptix
            //     USA's permalink is its WordPress back end, which 404s.
            //   regular_price / sale_price + on_sale
            //   product_id + variation_id → external_id (Certa's flat variants)
            //   dose / size / mg_per_vial + unit / a Dosage attribute → size
            $sourceUrl = $p['url'] ?? $p['product_url'] ?? $p['permalink'] ?? null;
            $onSale = !empty($p['on_sale']);
            $regularPrice = $p['regular_price'] ?? null;
            $price = $p['price'] ?? $regularPrice;
            // Sale price = discount_price, sale_price, OR (when on_sale=true)
            // the current price if it's below regular_price.
            $salePrice = $p['sale_price'] ?? $p['discount_price'] ?? null;
            if (!$salePrice && $onSale && $regularPrice && $price && $price < $regularPrice) {
                $salePrice = $price;
                $price = $regularPrice; // present retail as the higher figure
            }
            if (!$price && !$salePrice) continue;

            // Prefer variation_id when present (a WooCommerce variant flattened
            // into the feed) so re-runs stably match the same staged row.
            $externalId = (string) (
                ($p['variation_id'] ?? null)
                    ? ($p['product_id'] ?? '') . '-v' . $p['variation_id']
                    : ($p['id'] ?? $p['product_id'] ?? $p['sku'] ?? $sourceUrl ?? $p['name'] ?? '')
            );

            $staged = $ingestion->upsertStaged($this->config, $this->redact([
                'source_type' => ScrapedProduct::SOURCE_JSON_FEED,
                'external_id' => $externalId,
                'source_url' => $sourceUrl,
                'name' => $this->addDoseToName($p),
                'description' => is_string($p['description'] ?? null) ? strip_tags($p['description']) : null,
                'price' => $price,
                'discount_price' => $salePrice,
                'image_url' => $this->photo($p),
                'stock_status' => $this->stockStatus($p['in_stock'] ?? $p['stock_status'] ?? null),
                'dosage' => $this->doseOf($p),
                'raw_data' => $p,
            ]));

            if ($staged) $stagedCount++;
        }

        Log::info('JSON feed ingest complete', [
            'config_id' => $this->config->id,
            'feed_url' => $feedUrl,
            'pages' => $pages,
            'staged_count' => $stagedCount,
            'photos_left_out' => $this->photosLeftOut,
        ]);

        $this->config->last_run_at = now();
        $this->config->success_count++;
        // Shown with the import status, so a listing without its photo
        // has a reason next to it.
        $this->config->last_error = $this->photosLeftOut > 0
            ? $this->photosLeftOut . ' ' . Str::plural('photo', $this->photosLeftOut) . ' could not be copied, so '
                . ($this->photosLeftOut === 1 ? 'that product is' : 'those products are') . ' listed without one.'
            : null;
        $this->config->calculateNextRunAt();
        $this->config->save();
    }

    /** Format size + unit into a single string like "500mcg" or "5mg/5mg". */
    protected function buildSizeString(array $variant): ?string
    {
        $size = $variant['size'] ?? null;
        $unit = $variant['unit'] ?? null;
        if (!$size) return null;
        return $unit ? trim($size . $unit) : (string) $size;
    }

    /** "Parent — 5mg Capsule × 3 pack" for variant rows so the public name
     *  carries enough info to disambiguate between vendor SKUs. */
    protected function buildVariantName(array $product, array $variant): ?string
    {
        $base = $product['name'] ?? '';
        $size = $this->buildSizeString($variant);
        $form = $variant['form'] ?? null;
        $packQty = (int) ($variant['pack_qty'] ?? 1);

        $parts = array_filter([
            $size,
            $form && strtolower($form) !== 'peptide' ? ucfirst($form) : null,
            $packQty > 1 ? "× {$packQty} pack" : null,
        ]);

        if (empty($parts)) return $base;
        return trim($base . ' — ' . implode(' · ', $parts));
    }

    protected function variantExternalId(array $product, array $variant): string
    {
        $parts = [
            $product['id'] ?? $product['url'] ?? $product['name'] ?? 'p',
            $variant['size'] ?? '',
            $variant['unit'] ?? '',
            $variant['form'] ?? '',
            $variant['pack_qty'] ?? 1,
        ];
        return (string) implode('|', $parts);
    }

    /** Map various truthy/falsy in_stock representations to a canonical string. */
    protected function stockStatus($raw): ?string
    {
        if ($raw === null) return null;
        if (is_bool($raw)) return $raw ? 'in_stock' : 'out_of_stock';
        if (is_string($raw)) {
            $l = strtolower($raw);
            if (in_array($l, ['true', 'yes', 'in_stock', 'instock', 'available'], true)) return 'in_stock';
            if (in_array($l, ['false', 'no', 'out_of_stock', 'outofstock', 'unavailable'], true)) return 'out_of_stock';
        }
        return null;
    }

    /** Certa Peptides publishes one row per dose with the dose in a separate
     *  `dose` field rather than baked into `name`, and Peptix USA its amount
     *  and unit. Fold it in so downstream display / dedup logic sees a
     *  distinct name per variant. */
    protected function addDoseToName(array $product): ?string
    {
        $name = $product['name'] ?? null;
        if (!$name) return null;
        $dose = $this->doseOf($product);
        if ($dose === null) return $name;
        // Skip if the dose is already in the name ("BPC-157 10 mg" and
        // "10mg"): guards against vendors who put it in both places.
        $squash = fn (string $text) => strtolower(str_replace(' ', '', $text));
        if (str_contains($squash((string) $name), $squash($dose))) return $name;
        return trim($name) . ' — ' . $dose;
    }

    /**
     * The product's size: a dose or size field (Certa Peptides), else an
     * amount and unit (Peptix USA: "mg_per_vial": 100, "unit": "mg"), else
     * a Dosage, Size or Strength attribute with one option ("100 MG"). An
     * attribute with several options lists every size of the product.
     */
    protected function doseOf(array $product): ?string
    {
        $dose = $product['dose'] ?? $product['size'] ?? null;
        if (is_scalar($dose) && trim((string) $dose) !== '') {
            return trim((string) $dose);
        }

        $amount = $product['mg_per_vial'] ?? null;
        if (is_numeric($amount) && (float) $amount > 0) {
            $unit = strtolower(trim((string) ($product['unit'] ?? '')));
            $number = rtrim(rtrim(number_format((float) $amount, 3, '.', ''), '0'), '.');
            return $number . ($unit !== '' ? $unit : 'mg');
        }

        $attributes = is_array($product['attributes'] ?? null) ? $product['attributes'] : [];
        foreach ($attributes as $attribute) {
            if (!is_array($attribute) || !is_array($attribute['options'] ?? null) || count($attribute['options']) !== 1) continue;
            $label = strtolower(trim((string) ($attribute['name'] ?? '')));
            $option = reset($attribute['options']);
            if (in_array($label, ['dosage', 'size', 'strength'], true) && is_string($option)
                && preg_match('~^\s*(\d+(?:\.\d+)?)\s*(mcg|mg|g|iu|ml)\s*$~i', $option, $m) === 1) {
                return $m[1] . strtolower($m[2]);
            }
        }

        return null;
    }

    /**
     * selectors.fields: the feed's own name for each of our fields. "name"
     * is read from the product; "price", "size" (a size label), "amount"
     * (mg), "in_stock" and "sku" from each of its variants. ThePeptide.ca:
     * name "title", price "priceCad", size "title", amount "mg", in_stock
     * "inStock", sku "sku". Null unless the config names at least the name
     * and the price.
     *
     * @return array<string, string>|null
     */
    private function fieldMap(): ?array
    {
        $fields = $this->config->selectors['fields'] ?? null;
        if (!is_array($fields)) {
            return null;
        }
        $fields = array_filter($fields, fn ($field) => is_string($field) && trim($field) !== '');

        return isset($fields['name'], $fields['price']) ? $fields : null;
    }

    /**
     * One canonical row per size of each product: the product's name, url
     * and photo with the size's price, stock, SKU and size, so the rest of
     * the run reads it like any flat feed (the size is added to a name
     * that lacks it, the SKU keys the listing). Sizes that share the
     * product's page each get their own link (#5mg-5mg), so promote()
     * keeps them apart. A product without variants is one size.
     *
     * @param  list<mixed>  $products
     * @param  array<string, string>  $fields
     * @return list<array<string, mixed>>
     */
    private function rowsFromMappedFeed(array $products, array $fields): array
    {
        $rows = [];
        foreach ($products as $p) {
            if (!is_array($p)) continue;
            $name = is_scalar($p[$fields['name']] ?? null) ? trim((string) $p[$fields['name']]) : '';
            if ($name === '') continue;

            $variants = is_array($p['variants'] ?? null) && $p['variants'] !== [] ? array_values($p['variants']) : [$p];
            $url = is_string($p['url'] ?? null) && $p['url'] !== '' ? $p['url'] : null;
            foreach ($variants as $v) {
                if (!is_array($v)) continue;
                $size = $this->mappedSize($v, $fields);
                $sku = isset($fields['sku']) && is_scalar($v[$fields['sku']] ?? null) ? (string) $v[$fields['sku']] : null;

                $variantUrl = $url;
                $fragment = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) ($size ?? $sku))), '-');
                if ($url !== null && count($variants) > 1 && $fragment !== '') {
                    $variantUrl .= (str_contains($url, '#') ? '-' : '#') . $fragment;
                }

                $rows[] = array_filter([
                    'name' => $name,
                    'url' => $variantUrl,
                    'price' => $v[$fields['price']] ?? null,
                    'sku' => $sku,
                    'size' => $size,
                    'in_stock' => isset($fields['in_stock']) ? ($v[$fields['in_stock']] ?? null) : null,
                    // Whichever photo field the feed has; photo() picks one.
                    'image_url' => $p['image_url'] ?? null,
                    'image' => $p['image'] ?? null,
                    'thumbnail' => $p['thumbnail'] ?? null,
                    'images' => $p['images'] ?? null,
                    'description' => $p['description'] ?? null,
                ], fn ($value) => $value !== null);
            }
        }

        return $rows;
    }

    /**
     * A variant's size: its size label ("10mg", "3mL"; a blend's parts,
     * "10mg (5mg+5mg)" or "5mg + 5mg", as "5mg/5mg"), else its amount in
     * mg, else the end of its SKU ("GLOW-70MG"). Shopify's "Default Title"
     * names no size.
     *
     * @param  array<string, mixed>  $variant
     * @param  array<string, string>  $fields
     */
    private function mappedSize(array $variant, array $fields): ?string
    {
        $label = isset($fields['size']) && is_scalar($variant[$fields['size']] ?? null)
            ? trim((string) $variant[$fields['size']])
            : '';
        if ($label !== '') {
            // "10mg (5mg+5mg)": the blend's parts, in brackets after its total.
            if (preg_match('~\(([^()]*\d[^()]*)\)\s*$~', $label, $m) === 1) {
                $parts = RunJsonLdIngestJob::sizeFromName($m[1]);
                if ($parts !== null && str_contains($parts, '/')) {
                    return $parts;
                }
            }
            $size = RunJsonLdIngestJob::sizeFromName($label);
            if ($size !== null) {
                return $size;
            }
        }

        $amount = isset($fields['amount']) ? ($variant[$fields['amount']] ?? null) : null;
        if (is_numeric($amount) && (float) $amount > 0) {
            return rtrim(rtrim(number_format((float) $amount, 3, '.', ''), '0'), '.') . 'mg';
        }

        $sku = isset($fields['sku']) && is_string($variant[$fields['sku']] ?? null) ? $variant[$fields['sku']] : null;

        return $sku !== null ? RunJsonLdIngestJob::sizeFromUrl('/' . $sku) : null;
    }

    /**
     * The product's photo as we list it: image_url, image, thumbnail or the
     * first of images[] ({src}, the WooCommerce shape). A photo whose URL
     * carries the vendor's key is copied to our storage and the copy is
     * listed. The copy is named after the URL without its query (key and a
     * token that changes per request), so each photo is fetched once. One
     * that cannot be copied is left out: the key must never reach a page.
     */
    protected function photo(array $product): ?string
    {
        $images = is_array($product['images'] ?? null) ? array_values($product['images']) : [];
        $first = $images[0] ?? null;
        $url = null;
        foreach ([$product['image_url'] ?? null, $product['image'] ?? null, $product['thumbnail'] ?? null,
                  is_array($first) ? ($first['src'] ?? null) : $first] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $url = trim($candidate);
                break;
            }
        }
        if ($url === null || !$this->carriesKey($url)) {
            return $url;
        }

        $parts = parse_url($url);
        $cacheKey = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . ($parts['path'] ?? '');
        $diagnostic = null;
        $copy = ImageHelper::fetchAndStoreExternal($url, 'vendor-mirror', 82, 20, $diagnostic, $cacheKey);
        if ($copy === null) {
            $this->photosLeftOut++;
        }

        return $copy;
    }

    /** The query parameter a private feed takes its key in, or null. */
    private function keyParam(): ?string
    {
        $param = $this->config->selectors['key_param'] ?? null;

        return is_string($param) && trim($param) !== '' ? trim($param) : null;
    }

    /**
     * The key saved on the vendor's admin page (Integration tab, API Key).
     * When the whole link was pasted there, the key is read from it, also
     * when the app it was copied from wrapped it (Slack's <link>, a
     * Markdown [key](link)). Brackets and quotes around a key are dropped.
     */
    private function savedKey(string $param): ?string
    {
        try {
            $key = VendorSetting::where('brand_id', $this->config->vendor_id)->first(['id', 'api_key'])?->api_key;
        } catch (\Throwable) {
            return null; // Encrypted under another app key: it must be pasted again.
        }
        $key = trim((string) $key);
        if (preg_match('~[?&]' . preg_quote($param, '~') . '=([^&#\s<>()\[\]"\'|]+)~', $key, $m) === 1) {
            $key = rawurldecode($m[1]);
        }
        $key = trim($key, " \t\n\r\0\x0B<>()[]\"'`");

        return $key === '' ? null : $key;
    }

    /** What the feed answered, shortened, for the error shown in admin. */
    private function feedSaid(Response $response): string
    {
        $json = $response->json();
        $text = is_array($json)
            ? ($json['message'] ?? $json['error_description'] ?? $json['error'] ?? $json['msg'] ?? null)
            : null;
        if (!is_string($text)) {
            $text = is_array($json) ? (string) json_encode($json) : $response->body();
        }
        $text = trim((string) preg_replace('~\s+~', ' ', strip_tags($text)));

        return Str::limit((string) $this->redact($text), 160);
    }

    /** $url with $params added to its query string. */
    private function withQuery(string $url, array $params): string
    {
        if ($params === []) {
            return $url;
        }
        $fragment = '';
        $hash = strpos($url, '#');
        if ($hash !== false) {
            $fragment = substr($url, $hash);
            $url = substr($url, 0, $hash);
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986) . $fragment;
    }

    private function carriesKey(string $text): bool
    {
        return $this->feedKey !== null && $this->redact($text) !== $text;
    }

    /** $value with the vendor's key blanked out, for anything kept or logged. */
    private function redact(mixed $value): mixed
    {
        if ($this->feedKey === null) {
            return $value;
        }
        if (is_array($value)) {
            return array_map(fn ($item) => $this->redact($item), $value);
        }
        if (!is_string($value)) {
            return $value;
        }

        $forms = array_values(array_unique([$this->feedKey, rawurlencode($this->feedKey), urlencode($this->feedKey)]));

        return str_replace($forms, '[key]', $value);
    }

    protected function recordFailure(string $message): void
    {
        $message = (string) $this->redact($message);
        Log::error('JSON feed ingest failed: ' . $message, ['config_id' => $this->config->id]);
        $this->config->error_count++;
        $this->config->last_error = $message;
        $this->config->last_run_at = now();
        $this->config->calculateNextRunAt();
        $this->config->save();
    }
}
