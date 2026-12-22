<?php

namespace App\Jobs;

use App\Helpers\ImageHelper;
use App\Jobs\Concerns\OnePerScrapingConfig;
use App\Models\ScrapingConfig;
use App\Models\VendorSetting;
use App\Services\Catalog\ProductListReader;
use App\Services\IngestionService;
use App\Support\PublicUrl;
use App\Support\VendorSyncLimit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Ingest a vendor's product list: JSON, CSV (a Google Sheet too) or XML,
 * in our published format or the vendor's own. ProductListReader reads
 * the list into listings, the same reader the store check previews with.
 *
 * A list that pages ({ page, total_pages, products }) is read page by
 * page with ?page=N, and a Shopify /products.json page by page while
 * pages come back full.
 *
 * The list's URL is $config->products_url. Public lists get no auth. A
 * private list takes its key in a query parameter (selectors.key_param,
 * Peptix USA, 5 Dec 2026) or a header (selectors.key_header; for
 * "Authorization" the key is sent as a Bearer token, Forge Performance,
 * Dec 2026). The key is the one entered with the store check
 * (auth_credentials.feed_key, stored encrypted) or the one saved on the
 * vendor's admin page (Integration tab, API Key: vendor_settings.api_key,
 * stored encrypted). The key goes into the request only: products_url,
 * logs, last_error and staged rows never hold it. Photo URLs that carry
 * the key are copied to our storage and the copy is listed; a photo that
 * cannot be copied is left out.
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

    /** @var array<string, true> Photos of a private feed that could not be copied in this run. */
    private array $photosLeftOut = [];

    public function __construct(public ScrapingConfig $config) {}

    public function handle(IngestionService $ingestion): void
    {
        $feedUrl = trim((string) ($this->config->products_url ?? ''));
        if ($feedUrl === '') {
            $this->recordFailure('Missing feed URL on scraping config');
            return;
        }

        $query = [];
        $headers = [
            'User-Agent' => 'PeptideMap/1.0 ingest',
            'Accept' => 'application/json, text/csv;q=0.9, application/xml;q=0.8, */*;q=0.5',
        ];
        $keyParam = $this->keyParam();
        $keyHeader = $this->keyHeader();
        if ($keyParam !== null || $keyHeader !== null) {
            $this->feedKey = $this->enteredKey() ?? $this->savedKey($keyParam);
            if ($this->feedKey === null) {
                $this->recordFailure($keyParam !== null
                    ? 'No API key saved. Paste the key for this feed on the vendor\'s admin page: Integration tab, API Key.'
                    : 'No key saved for this product list. Check the list again in admin (Integration tab, Find products) with its key.');
                return;
            }
            if ($keyParam !== null) {
                $query[$keyParam] = $this->feedKey;
            } else {
                $headers[$keyHeader] = strcasecmp($keyHeader, 'Authorization') === 0 ? 'Bearer '.$this->feedKey : $this->feedKey;
            }
        }

        // At most one fetch per vendor in 24 hours, whatever started this run.
        if (! VendorSyncLimit::claimForConfig($this->config)) {
            return;
        }

        $shopify = str_ends_with(strtolower((string) parse_url($feedUrl, PHP_URL_PATH)), '/products.json');
        $products = [];
        $pages = 1;
        for ($page = 1; $page <= $pages; $page++) {
            try {
                $response = PublicUrl::get($this->withQuery($feedUrl, $query + ($page > 1 ? ['page' => $page] : [])), $headers, 45);
            } catch (\Throwable $e) {
                $this->recordFailure('Feed request failed: '.$e->getMessage());
                return;
            }

            if (!$response->successful()) {
                // What the feed said, and the length of the key sent (never
                // the key), tell a mistyped key from a refused server.
                $said = $this->feedSaid($response);
                $refused = $this->feedKey !== null && in_array($response->status(), [400, 401, 403], true)
                    ? ' Check the API key on the vendor\'s admin page (Integration tab). The key we sent is '
                        .strlen($this->feedKey).' characters long.'
                    : '';
                $this->recordFailure('HTTP '.$response->status().' from '.$feedUrl.($page > 1 ? " (page {$page})" : '').'.'
                    .($said !== '' ? ' The feed said: "'.$said.'".' : '').$refused);
                return;
            }

            $list = ProductListReader::decode($response->body(), $response->header('Content-Type'));
            if ($list === null || $list['format'] === 'sitemap') {
                $this->recordFailure('The address answered with a web page, not a product list: '.$feedUrl);
                return;
            }
            if ($list['products'] === [] && $list['note'] !== null) {
                $this->recordFailure($list['note']);
                return;
            }
            array_push($products, ...$list['products']);

            // Paged feeds say how many pages there are on the first one.
            if ($page === 1 && $list['total_pages'] !== null) {
                $pages = max(1, min(self::MAX_PAGES, $list['total_pages']));
            }
            if ($shopify && count($list['products']) >= $this->shopifyPageSize($feedUrl)) {
                $pages = min(self::MAX_PAGES, $page + 1);
            }
        }

        $rows = [];
        foreach ((new ProductListReader($this->origin()))->listings($products) as $row) {
            $row['image_url'] = $this->listedPhoto($row['image_url'] ?? null);
            $rows[] = $this->redact($row);
        }

        // Sizes an earlier run wrote onto one listing get their own again.
        $ingestion->separateSizes($this->config, $rows);

        $stagedCount = 0;
        foreach ($rows as $row) {
            if ($ingestion->upsertStaged($this->config, $row)) {
                $stagedCount++;
            }
        }

        $leftOut = count($this->photosLeftOut);
        Log::info('JSON feed ingest complete', [
            'config_id' => $this->config->id,
            'feed_url' => $feedUrl,
            'pages' => $pages,
            'staged_count' => $stagedCount,
            'photos_left_out' => $leftOut,
        ]);

        $this->config->last_run_at = now();
        $this->config->success_count++;
        // Shown with the import status, so a listing without its photo
        // has a reason next to it.
        $this->config->last_error = $leftOut > 0
            ? $leftOut.' '.Str::plural('photo', $leftOut).' could not be copied, so '
                .($leftOut === 1 ? 'that product is' : 'those products are').' listed without one.'
            : null;
        $this->config->calculateNextRunAt();
        $this->config->save();
    }

    /**
     * The photo as we list it. A photo whose URL carries the vendor's key
     * is copied to our storage and the copy is listed. The copy is named
     * after the URL without its query (key and a token that changes per
     * request), so each photo is fetched once. One that cannot be copied is
     * left out: the key must never reach a page.
     */
    private function listedPhoto(mixed $url): ?string
    {
        if (!is_string($url) || trim($url) === '') {
            return null;
        }
        if (!$this->carriesKey($url)) {
            return $url;
        }

        $parts = parse_url($url);
        $cacheKey = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').($parts['path'] ?? '');
        $diagnostic = null;
        $copy = ImageHelper::fetchAndStoreExternal($url, 'vendor-mirror', 82, 20, $diagnostic, $cacheKey);
        if ($copy === null) {
            $this->photosLeftOut[$cacheKey] = true;
        }

        return $copy;
    }

    /** The store's https://host, for relative links and Shopify handles. */
    private function origin(): ?string
    {
        foreach ([$this->config->store_url, $this->config->products_url] as $url) {
            $parts = parse_url((string) $url);
            if (!empty($parts['host'])) {
                return ($parts['scheme'] ?? 'https').'://'.$parts['host'];
            }
        }

        return null;
    }

    /** Products per page of a Shopify /products.json (its limit, default 30). */
    private function shopifyPageSize(string $url): int
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        $limit = (int) ($params['limit'] ?? 30);

        return max(1, min(250, $limit));
    }

    /** The query parameter a private feed takes its key in, or null. */
    private function keyParam(): ?string
    {
        $param = $this->config->selectors['key_param'] ?? null;

        return is_string($param) && trim($param) !== '' ? trim($param) : null;
    }

    /** The header a private list takes its key in ("Authorization": Bearer), or null. */
    private function keyHeader(): ?string
    {
        $header = $this->config->selectors['key_header'] ?? null;
        if (!is_string($header) || trim($header) === '') {
            return null;
        }

        return strtolower(trim($header)) === 'bearer' ? 'Authorization' : trim($header);
    }

    /** The key entered with the store check (auth_credentials.feed_key). */
    private function enteredKey(): ?string
    {
        try {
            $key = trim((string) (($this->config->auth_credentials ?? [])['feed_key'] ?? ''));
        } catch (\Throwable) {
            return null; // Encrypted under another app key: it must be entered again.
        }

        return $key === '' ? null : $key;
    }

    /**
     * The key saved on the vendor's admin page (Integration tab, API Key).
     * When the whole link was pasted there, the key is read from it, also
     * when the app it was copied from wrapped it (Slack's <link>, a
     * Markdown [key](link)). Brackets and quotes around a key are dropped.
     */
    private function savedKey(?string $param): ?string
    {
        try {
            $key = VendorSetting::where('brand_id', $this->config->vendor_id)->first(['id', 'api_key'])?->api_key;
        } catch (\Throwable) {
            return null; // Encrypted under another app key: it must be pasted again.
        }
        $key = trim((string) $key);
        if ($param !== null && preg_match('~[?&]'.preg_quote($param, '~').'=([^&#\s<>()\[\]"\'|]+)~', $key, $m) === 1) {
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

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($params, '', '&', PHP_QUERY_RFC3986).$fragment;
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
        Log::error('JSON feed ingest failed: '.$message, ['config_id' => $this->config->id]);
        $this->config->error_count++;
        $this->config->last_error = $message;
        $this->config->last_run_at = now();
        $this->config->calculateNextRunAt();
        $this->config->save();
    }
}
