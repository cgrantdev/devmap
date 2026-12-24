<?php

namespace App\Console\Commands;

use App\Models\AffiliateStore;
use App\Services\Affiliates\GoAffProSync;
use Illuminate\Console\Command;

/**
 * Copies what our GoAffPro affiliate account reports (stores, totals,
 * orders, traffic, payouts) into the affiliate_* tables that
 * /admin/affiliates reads.
 *
 * Scheduled daily in routes/console.php. Safe to run by hand.
 * It prints counts only, never money, because scheduler output is logged.
 */
class SyncAffiliateStats extends Command
{
    protected $signature = 'affiliates:sync
                            {--days=90 : How many days back to re-read}
                            {--full : Re-read everything, not just the recent window}
                            {--store= : Only this store (our affiliate_stores id)}';

    protected $description = 'Pull stores, orders, traffic and payouts from our GoAffPro affiliate account.';

    public function handle(GoAffProSync $sync): int
    {
        if (!$sync->configured()) {
            $this->warn('GOAFFPRO_AFFILIATE_TOKEN is not set. Nothing to sync.');

            return self::SUCCESS;
        }

        $days = $this->option('full') ? null : max(1, (int) $this->option('days'));

        if ($id = $this->option('store')) {
            $store = AffiliateStore::find($id);
            if (!$store) {
                $this->error("No store with id {$id}.");

                return self::FAILURE;
            }

            $this->report($store, $sync->syncStore($store, $days));

            return self::SUCCESS;
        }

        try {
            $totals = $sync->syncAll($days, fn ($store, $result) => $this->report($store, $result));
        } catch (\Throwable $e) {
            // The store list itself failed: a bad key, or GoAffPro is down.
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info("Done. {$totals['stores']} stores, {$totals['orders']} orders, {$totals['visits']} visits, {$totals['payouts']} payouts read. {$totals['failed']} stores had errors.");

        return self::SUCCESS;
    }

    private function report(AffiliateStore $store, array $result): void
    {
        $label = $store->name ?: "store {$store->external_id}";

        if ($result['errors']) {
            $this->warn("  ! {$label}: ".implode(' ', $result['errors']));

            return;
        }

        $this->line("  ok {$label}: {$result['orders']} orders, {$result['visits']} visits, {$result['payouts']} payouts");
    }
}
