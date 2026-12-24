<?php

namespace App\Jobs;

use App\Services\Affiliates\GoAffProSync;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * "Sync all" on /admin/affiliates. Every store is several API calls, so
 * the whole account takes longer than a page request is allowed to.
 */
class SyncAffiliatesJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    // Pressing the button twice must not start two runs.
    public int $uniqueFor = 900;

    public function handle(GoAffProSync $sync): void
    {
        if ($sync->configured()) {
            $sync->syncAll();
        }
    }
}
