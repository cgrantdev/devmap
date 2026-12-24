<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * GoAffPro, affiliate side. One API key (made in the GoAffPro affiliate
 * dashboard under Settings, API Keys) reads every store our affiliate
 * account is enrolled in. It goes in the x-goaffpro-affiliate-token
 * header on the /user endpoints.
 *
 * Read only. Spec: https://api.goaffpro.com/docs/swagger.json
 *
 * The spec names the wrapper key for orders and traffic but not for the
 * other lists, so rows() accepts the likely ones. `php artisan
 * affiliates:check` prints what the live API really returns.
 */
class GoAffProClient
{
    public const PAGE_SIZE = 100;

    private const STORE_FIELDS = 'id,name,logo,website,status,currency,affiliate_portal,ref_code,referral_link,coupon';

    private const ORDER_FIELDS = 'id,number,total,subtotal,line_items,commission,created_at,currency,site_id,sub_id,conversion_details';

    private const STAT_FIELDS = 'total_sales,other_commission_earned,revenue_generated,sale_commission_earned,commission_paid';

    public function __construct(
        private ?string $token = null,
        private ?string $baseUrl = null,
    ) {
        $this->token ??= config('affiliates.goaffpro.token');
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

    /** Totals for one store. With no dates, the totals are all-time. */
    public function stats(string $siteId, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $body = $this->get('user/stats/aggregate', array_filter([
            'site_ids' => $siteId,
            'fields' => self::STAT_FIELDS,
            'start_time' => $from?->toIso8601String(),
            'end_time' => $to?->toIso8601String(),
        ]));

        $data = $body['data'] ?? $body;
        if (is_array($data) && array_is_list($data)) {
            // A list means one entry per store. Take ours.
            $data = collect($data)->first(
                fn ($row) => is_array($row) && (string) ($row['site_id'] ?? '') === $siteId,
                $data[0] ?? []
            );
        }

        return is_array($data) ? $data : [];
    }

    public function orders(string $siteId, ?CarbonInterface $since = null, int $offset = 0): array
    {
        $body = $this->get('user/feed/orders', array_filter([
            'site_ids' => $siteId,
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

    public function payouts(string $siteId, ?CarbonInterface $since = null, int $offset = 0): array
    {
        return $this->rows($this->feed('payouts', $siteId, $since, $offset), ['payouts', 'payments']);
    }

    /** The raw answer of any /user endpoint. For affiliates:check only. */
    public function raw(string $path, array $query = []): array
    {
        return $this->get($path, $query);
    }

    private function feed(string $name, string $siteId, ?CarbonInterface $since, int $offset): array
    {
        return $this->get("user/feed/{$name}", array_filter([
            'site_ids' => $siteId,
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

        $response = $this->http()->get($path, $query);

        if (!$response->successful()) {
            // Status only. The answer body and the key stay out of logs
            // and error messages.
            throw new RuntimeException("GoAffPro answered {$response->status()} for {$path}.");
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->baseUrl, '/'))
            ->withHeaders(['x-goaffpro-affiliate-token' => $this->token])
            ->acceptJson()
            ->timeout(20)
            ->retry(2, 1000, throw: false);
    }
}
