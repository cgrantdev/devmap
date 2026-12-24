<?php

namespace App\Services;

use App\Models\AffiliateConnection;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * GoAffPro, affiliate side. One API key (made in the GoAffPro affiliate
 * dashboard under Settings, API Keys) reads every store our affiliate
 * account is enrolled in. It goes in the x-goaffpro-affiliate-token
 * header on the /user endpoints. The key is saved on /admin/affiliates
 * (AffiliateConnection).
 *
 * Read only. Spec: https://api.goaffpro.com/docs/swagger.json
 *
 * The spec leaves a lot out. Checked against the live API on 24 Dec 2026:
 *   - 60 calls a minute (x-ratelimit-limit), then 429s. get() paces itself.
 *   - Every feed takes a comma list of site_ids. Order, payout and total
 *     rows carry a site_id, so one call covers every store. Traffic rows
 *     do not, so traffic is asked for one store at a time.
 *   - A page can hold at least 1,000 rows.
 * `php artisan affiliates:check` prints what the API returns today.
 */
class GoAffProClient
{
    public const PAGE_SIZE = 500;

    // GoAffPro allows 60 a minute. Stay under it.
    private const CALLS_PER_MINUTE = 50;

    // How many times to wait out a 429 before giving up.
    private const LIMIT_RETRIES = 3;

    /** When each recent call was sent, to pace the next one. */
    private array $sent = [];

    private bool $patient = true;

    private const STORE_FIELDS = 'id,name,logo,website,status,currency,affiliate_portal,ref_code,referral_link,coupon';

    private const ORDER_FIELDS = 'id,number,total,subtotal,line_items,commission,created_at,currency,site_id,sub_id,conversion_details';

    private const STAT_FIELDS = 'total_sales,other_commission_earned,revenue_generated,sale_commission_earned,commission_paid';

    public function __construct(
        private ?string $token = null,
        private ?string $baseUrl = null,
    ) {
        // The key saved on /admin/affiliates, else the .env fallback.
        $this->token ??= AffiliateConnection::tokenFor('goaffpro') ?? config('affiliates.goaffpro.token');
        $this->baseUrl ??= config('affiliates.goaffpro.base_url');
    }

    public function configured(): bool
    {
        return filled($this->token);
    }

    /** One page of the stores the account is enrolled in. */
    public function stores(int $offset = 0): array
    {
        $body = $this->get('user/sites', [
            'fields' => self::STORE_FIELDS,
            'limit' => self::PAGE_SIZE,
            'offset' => $offset,
        ]);

        return $this->rows($body, ['sites', 'stores']);
    }

    /**
     * A web request must not sit waiting on GoAffPro's limit. Call this
     * there and a 429 fails at once. Commands and jobs wait it out.
     */
    public function failFast(): static
    {
        $this->patient = false;

        return $this;
    }

    /**
     * All-time totals, one row per store, each with its site_id. A store
     * with no sales has no row. total_sales is a count of orders;
     * revenue_generated is the money.
     */
    public function stats(string $siteIds): array
    {
        $body = $this->get('user/stats/aggregate', [
            'site_ids' => $siteIds,
            'fields' => self::STAT_FIELDS,
        ]);

        $data = $body['data'] ?? [];
        if (is_array($data) && !array_is_list($data)) {
            $data = [$data];
        }

        return is_array($data) ? array_values(array_filter($data, 'is_array')) : [];
    }

    public function orders(string $siteIds, ?CarbonInterface $since = null, int $offset = 0): array
    {
        $body = $this->get('user/feed/orders', array_filter([
            'site_ids' => $siteIds,
            'fields' => self::ORDER_FIELDS,
            'created_at_min' => $since?->toIso8601String(),
            'limit' => self::PAGE_SIZE,
            'offset' => $offset,
        ], fn ($v) => $v !== null));

        return $this->rows($body, ['orders']);
    }

    public function traffic(string $siteId, ?CarbonInterface $since = null, int $offset = 0): array
    {
        return $this->rows($this->feed('traffic', $siteId, $since, $offset), ['traffic', 'visits']);
    }

    public function payouts(string $siteIds, ?CarbonInterface $since = null, int $offset = 0): array
    {
        return $this->rows($this->feed('payouts', $siteIds, $since, $offset), ['payouts', 'payments']);
    }

    /** The raw answer of any /user endpoint. For affiliates:check only. */
    public function raw(string $path, array $query = []): array
    {
        return $this->get($path, $query);
    }

    private function feed(string $name, string $siteIds, ?CarbonInterface $since, int $offset): array
    {
        return $this->get("user/feed/{$name}", array_filter([
            'site_ids' => $siteIds,
            'start_time' => $since?->toIso8601String(),
            'limit' => self::PAGE_SIZE,
            'offset' => $offset,
        ], fn ($v) => $v !== null));
    }

    /** Pull the list of rows out of an answer, whatever key wraps it. */
    private function rows(array $body, array $keys): array
    {
        foreach ([...$keys, 'data', 'results', 'items'] as $key) {
            if (isset($body[$key]) && is_array($body[$key])) {
                $body = $body[$key];
                break;
            }
        }

        if (!array_is_list($body)) {
            return [];
        }

        return array_values(array_filter($body, 'is_array'));
    }

    private function get(string $path, array $query): array
    {
        if (!$this->configured()) {
            throw new RuntimeException('GoAffPro key is not set.');
        }

        for ($attempt = 0; ; $attempt++) {
            $this->pace();
            try {
                $response = $this->http()->get($path, $query);
            } catch (ConnectionException) {
                // The raw error carries the whole request address. Keep
                // it short for the page and the sync notes.
                throw new RuntimeException('Could not reach GoAffPro.');
            }

            if ($response->status() !== 429 || !$this->patient || $attempt >= self::LIMIT_RETRIES) {
                break;
            }

            // Over the limit. Wait as long as they ask, or 20 seconds.
            $wait = (int) $response->header('Retry-After');
            Sleep::for(min(max($wait, 20), 90))->seconds();
        }

        if (!$response->successful()) {
            // Status only. The answer body and the key stay out of logs
            // and error messages.
            throw new RuntimeException("GoAffPro answered {$response->status()} for {$path}.");
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /** Hold the next call back when the last minute is nearly full. */
    private function pace(): void
    {
        $now = microtime(true);
        $this->sent = array_values(array_filter($this->sent, fn (float $t) => $t > $now - 60));

        if ($this->patient && count($this->sent) >= self::CALLS_PER_MINUTE) {
            Sleep::for((int) ceil(60 - ($now - $this->sent[0])) + 1)->seconds();
        }

        $this->sent[] = microtime(true);
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->baseUrl, '/'))
            ->withHeaders(['x-goaffpro-affiliate-token' => $this->token])
            ->acceptJson()
            ->timeout(30)
            // One more try when the connection drops. Not for a 429:
            // get() handles that with a proper wait.
            ->retry(2, 1000, fn ($e) => $e instanceof ConnectionException, throw: false);
    }
}
