<?php

namespace App\Console\Commands;

use App\Services\GoAffProClient;
use Illuminate\Console\Command;

/**
 * Shows the shape of what GoAffPro returns for our key: which endpoints
 * answer, how many rows, and the field names of the first row.
 *
 * It prints names only, never values, so the output is safe to paste.
 * Run it once after setting GOAFFPRO_AFFILIATE_TOKEN, and again if the
 * sync starts reading blanks: GoAffPro does not document every field.
 */
class CheckAffiliateApi extends Command
{
    protected $signature = 'affiliates:check';

    protected $description = 'Check the GoAffPro key and print the field names each endpoint returns.';

    public function handle(GoAffProClient $client): int
    {
        if (!$client->configured()) {
            $this->error('GOAFFPRO_AFFILIATE_TOKEN is not set.');

            return self::FAILURE;
        }

        $stores = $this->probe($client, 'user/sites', [
            'fields' => 'id,name,website,status,currency,ref_code,referral_link,coupon',
            'limit' => 5,
        ]);
        if ($stores === null) {
            return self::FAILURE;
        }

        $siteId = $this->firstRow($stores)['id'] ?? null;
        if ($siteId === null) {
            $this->warn('The key works, but no store with an id came back. Nothing more to check.');

            return self::SUCCESS;
        }

        $site = ['site_ids' => $siteId];
        $this->probe($client, 'user/stats/aggregate', $site + [
            'fields' => 'total_sales,other_commission_earned,revenue_generated,sale_commission_earned,commission_paid',
        ]);
        $this->probe($client, 'user/feed/orders', $site + [
            'fields' => 'id,number,total,subtotal,line_items,commission,created_at,currency,site_id,sub_id,conversion_details',
            'limit' => 1,
        ]);
        $this->probe($client, 'user/feed/traffic', $site + ['limit' => 1]);
        $this->probe($client, 'user/feed/payouts', $site + ['limit' => 1]);
        $this->probe($client, 'user/feed/rewards', $site + ['limit' => 1]);

        return self::SUCCESS;
    }

    private function probe(GoAffProClient $client, string $path, array $query): ?array
    {
        try {
            $body = $client->raw($path, $query);
        } catch (\Throwable $e) {
            $this->error("{$path}: {$e->getMessage()}");

            return null;
        }

        $this->info($path);
        $this->line('  top level: '.$this->names($body));

        $row = $this->firstRow($body);
        if ($row) {
            $this->line('  first row: '.$this->names($row));
        }

        return $body;
    }

    /** The first row of the first list found in the answer. */
    private function firstRow(array $body): array
    {
        if (array_is_list($body)) {
            return is_array($body[0] ?? null) ? $body[0] : [];
        }

        foreach ($body as $value) {
            if (is_array($value) && array_is_list($value) && is_array($value[0] ?? null)) {
                return $value[0];
            }
        }

        return [];
    }

    private function names(array $data): string
    {
        if (array_is_list($data)) {
            return 'a list of '.count($data);
        }

        return implode(', ', array_map(
            fn ($key) => $key.(is_array($data[$key]) ? (array_is_list($data[$key]) ? '['.count($data[$key]).']' : '{}') : ''),
            array_keys($data)
        )) ?: '(empty)';
    }
}
