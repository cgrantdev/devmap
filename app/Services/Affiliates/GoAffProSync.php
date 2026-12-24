<?php

namespace App\Services\Affiliates;

use App\Models\AffiliateOrder;
use App\Models\AffiliatePayout;
use App\Models\AffiliateStore;
use App\Models\AffiliateVisit;
use App\Models\VendorSetting;
use App\Services\GoAffProClient;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Copies what GoAffPro reports for our affiliate account into our own
 * tables, so /admin/affiliates never waits on their API.
 *
 * Safe to run again and again: every row is matched on the store and the
 * id GoAffPro gave it. Each run re-reads a recent window, so an order
 * whose commission changed later is corrected.
 */
class GoAffProSync
{
    public const PLATFORM = 'goaffpro';

    public const DEFAULT_DAYS = 90;

    // 100 pages of 100 rows per feed, per store, per run.
    private const MAX_PAGES = 100;

    private const STAT_KEYS = [
        'total_sales',
        'revenue_generated',
        'sale_commission_earned',
        'other_commission_earned',
        'commission_paid',
        'currency',
    ];

    private ?array $brandsByHost = null;

    public function __construct(private GoAffProClient $client)
    {
    }

    public function configured(): bool
    {
        return $this->client->configured();
    }

    /** Refresh the list of stores. Returns how many the account has. */
    public function syncStores(): int
    {
        $seen = 0;

        $this->eachPage(fn (int $offset) => $this->client->stores($offset), function (array $rows) use (&$seen) {
            foreach ($rows as $row) {
                $id = $this->text($row['id'] ?? $row['site_id'] ?? null, 64);
                if ($id === null) {
                    continue;
                }

                $store = AffiliateStore::firstOrNew([
                    'platform' => self::PLATFORM,
                    'external_id' => $id,
                ]);
                $store->fill([
                    'name' => $this->text($row['name'] ?? null),
                    'website' => $this->text($row['website'] ?? null),
                    'status' => $this->text($row['status'] ?? null, 32),
                    'currency' => $this->text($row['currency'] ?? null, 8),
                    'ref_code' => $this->text($row['ref_code'] ?? null),
                    'referral_link' => $this->text($row['referral_link'] ?? null, 2000),
                    'coupon_code' => $this->couponCode($row['coupon'] ?? null),
                    'raw' => $row,
                ]);
                // A link made by hand is never replaced.
                $store->brand_id ??= $this->matchBrand($store->website);
                $store->save();
                $seen++;
            }
        });

        return $seen;
    }

    /**
     * Pull one store's totals, orders, traffic and payouts.
     *
     * $days is how far back to re-read. Null, or a store that has never
     * synced, reads everything.
     *
     * @return array{orders:int, visits:int, payouts:int, errors:array<int,string>}
     */
    public function syncStore(AffiliateStore $store, ?int $days = self::DEFAULT_DAYS): array
    {
        $since = ($days === null || $store->synced_at === null) ? null : now()->subDays($days);
        $siteId = $store->external_id;
        $result = ['orders' => 0, 'visits' => 0, 'payouts' => 0, 'errors' => []];

        $steps = [
            'totals' => function () use ($store, $siteId) {
                $stats = $this->client->stats($siteId);
                $store->stats = array_intersect_key($stats, array_flip(self::STAT_KEYS));
            },
            'orders' => function () use ($store, $siteId, $since, &$result) {
                $result['orders'] = $this->eachPage(
                    fn (int $offset) => $this->client->orders($siteId, $since, $offset),
                    fn (array $rows) => $this->saveOrders($store, $rows)
                );
            },
            'traffic' => function () use ($store, $siteId, $since, &$result) {
                $result['visits'] = $this->eachPage(
                    fn (int $offset) => $this->client->traffic($siteId, $since, $offset),
                    fn (array $rows) => $this->saveVisits($store, $rows)
                );
            },
            'payouts' => function () use ($store, $siteId, $since, &$result) {
                $result['payouts'] = $this->eachPage(
                    fn (int $offset) => $this->client->payouts($siteId, $since, $offset),
                    fn (array $rows) => $this->savePayouts($store, $rows)
                );
            },
        ];

        // One feed failing must not lose the others.
        foreach ($steps as $name => $step) {
            try {
                $step();
            } catch (Throwable $e) {
                $result['errors'][] = "{$name}: {$e->getMessage()}";
            }
        }

        if ($result['errors']) {
            $store->sync_error = implode(' ', $result['errors']);
            Log::warning('affiliates: store sync had errors', [
                'store_id' => $store->id,
                'errors' => $result['errors'],
            ]);
        } else {
            $store->sync_error = null;
            $store->synced_at = now();
        }
        $store->save();

        return $result;
    }

    /** Stores first, then every approved store. Returns totals. */
    public function syncAll(?int $days = self::DEFAULT_DAYS, ?callable $onStore = null): array
    {
        $totals = ['stores' => $this->syncStores(), 'orders' => 0, 'visits' => 0, 'payouts' => 0, 'failed' => 0];

        foreach ($this->activeStores() as $store) {
            $result = $this->syncStore($store, $days);
            $totals['orders'] += $result['orders'];
            $totals['visits'] += $result['visits'];
            $totals['payouts'] += $result['payouts'];
            $totals['failed'] += $result['errors'] ? 1 : 0;

            if ($onStore) {
                $onStore($store, $result);
            }

            // Polite pacing between stores.
            usleep(250_000);
        }

        return $totals;
    }

    /** Stores worth asking about: not pending and not blocked. */
    public function activeStores()
    {
        return AffiliateStore::query()
            ->where('platform', self::PLATFORM)
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['pending', 'blocked']))
            ->orderBy('name')
            ->get();
    }

    private function saveOrders(AffiliateStore $store, array $rows): void
    {
        $this->upsert(AffiliateOrder::class, $store, $rows, fn (array $row) => [
            'number' => $this->text($row['number'] ?? $row['order_number'] ?? null),
            'total' => $this->money($row['total'] ?? null),
            'subtotal' => $this->money($row['subtotal'] ?? null),
            'commission' => $this->money($row['commission'] ?? null),
            'currency' => $this->text($row['currency'] ?? $store->currency, 8),
            'status' => $this->text($row['status'] ?? null, 32),
            'sub_id' => $this->text($row['sub_id'] ?? null),
            'ordered_at' => $this->time($row['created_at'] ?? $row['created'] ?? $row['date'] ?? null),
        ]);
    }

    private function saveVisits(AffiliateStore $store, array $rows): void
    {
        $this->upsert(AffiliateVisit::class, $store, $rows, fn (array $row) => [
            'landing_url' => $this->text($row['landing_page'] ?? $row['location'] ?? $row['url'] ?? $row['page'] ?? null, 2000),
            'referrer' => $this->text($row['referrer'] ?? $row['referer'] ?? null, 2000),
            'sub_id' => $this->text($row['sub_id'] ?? null),
            'visited_at' => $this->time($row['created_at'] ?? $row['created'] ?? $row['timestamp'] ?? $row['date'] ?? null),
        ]);
    }

    private function savePayouts(AffiliateStore $store, array $rows): void
    {
        $this->upsert(AffiliatePayout::class, $store, $rows, fn (array $row) => [
            'amount' => $this->money($row['amount'] ?? $row['total'] ?? null),
            'currency' => $this->text($row['currency'] ?? $store->currency, 8),
            'payment_method' => $this->text($row['payment_method'] ?? $row['method'] ?? null),
            'paid_at' => $this->time($row['created_at'] ?? $row['created'] ?? $row['paid_at'] ?? $row['date'] ?? null),
        ]);
    }

    /**
     * @param class-string<\Illuminate\Database\Eloquent\Model> $model
     */
    private function upsert(string $model, AffiliateStore $store, array $rows, callable $map): void
    {
        $records = [];
        foreach ($rows as $row) {
            $json = json_encode($row);
            // A row with no id still gets a stable one, so a re-run
            // updates it and never doubles it.
            $id = $this->text($row['id'] ?? $row['_id'] ?? null, 64) ?? 'h'.substr(sha1((string) $json), 0, 40);

            $records[$id] = ['affiliate_store_id' => $store->id, 'external_id' => $id] + $map($row) + ['raw' => $json];
        }

        if (!$records) {
            return;
        }

        $columns = array_diff(array_keys(reset($records)), ['affiliate_store_id', 'external_id']);
        $model::upsert(array_values($records), ['affiliate_store_id', 'external_id'], array_values($columns));
    }

    /** Walk a paged list. Returns the number of rows seen. */
    private function eachPage(callable $fetch, callable $handle): int
    {
        $seen = 0;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $rows = $fetch($page * GoAffProClient::PAGE_SIZE);
            if (!$rows) {
                break;
            }

            $handle($rows);
            $seen += count($rows);

            if (count($rows) < GoAffProClient::PAGE_SIZE) {
                break;
            }
        }

        return $seen;
    }

    /** The vendor whose site is on the same domain, when exactly one is. */
    private function matchBrand(?string $website): ?int
    {
        $host = $this->host($website);
        if ($host === null) {
            return null;
        }

        if ($this->brandsByHost === null) {
            $this->brandsByHost = [];
            foreach (VendorSetting::query()->get(['brand_id', 'website', 'shop_url']) as $vs) {
                foreach ([$vs->website, $vs->shop_url] as $url) {
                    if ($h = $this->host($url)) {
                        $this->brandsByHost[$h][$vs->brand_id] = true;
                    }
                }
            }
        }

        $matches = array_keys($this->brandsByHost[$host] ?? []);

        return count($matches) === 1 ? (int) $matches[0] : null;
    }

    private function host(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        $host = parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return null;
        }

        return preg_replace('/^www\./', '', strtolower($host));
    }

    private function couponCode(mixed $coupon): ?string
    {
        if (is_array($coupon)) {
            $coupon = $coupon['code'] ?? $coupon['coupon'] ?? null;
        }

        return $this->text($coupon);
    }

    private function text(mixed $value, int $max = 255): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function money(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 2) : null;
    }

    private function time(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                // Seconds or milliseconds since 1970.
                $seconds = (float) $value > 20_000_000_000 ? (float) $value / 1000 : (float) $value;
                $time = Carbon::createFromTimestampUTC((int) $seconds);
            } else {
                $time = Carbon::parse((string) $value);
            }
        } catch (Throwable) {
            return null;
        }

        return $this->stamp($time);
    }

    private function stamp(CarbonInterface $time): string
    {
        return $time->copy()->utc()->format('Y-m-d H:i:s');
    }
}
