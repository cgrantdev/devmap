<?php

namespace App\Support;

use App\Models\ScrapingConfig;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Each vendor's catalog is fetched at most once in any 24 hours (Colin,
 * Dec 9 2026: "make sure 100% that the API call is once a day, for
 * everyone").
 *
 * Every importer asks here right before its first request to the vendor:
 * the scheduled imports, the admin "Run now" and "Update Products"
 * buttons, a vendor's "Sync now", saving keys, the WooCommerce connect
 * callback, and the daily sync commands (feeds, Purgo, ARP, Zenith,
 * Vistara, My Peptides). The first to ask in a 24-hour window gets the
 * slot; the rest send nothing. Slots are per vendor, so two importers
 * for one vendor share one fetch a day.
 *
 * Times are kept to the minute: a daily job that starts a few seconds
 * earlier than yesterday is not refused, and two fetches on the same
 * calendar day can never both get through.
 *
 * Why: Southern Aminos revoked our API key on Nov 23 2026 over about
 * 1,300 requests an hour (see ScrapingConfig::claimScheduledRun).
 */
final class VendorSyncLimit
{
    public const HOURS = 24;

    private const TABLE = 'vendor_sync_slots';

    private const CACHE_PREFIX = 'vendor-sync-slot:';

    private static bool $tableReady = false;

    public static function keyForBrand(int $brandId): string
    {
        return 'brand:'.$brandId;
    }

    public static function keyForConfig(ScrapingConfig $config): string
    {
        return $config->vendor_id ? self::keyForBrand((int) $config->vendor_id) : 'config:'.$config->id;
    }

    /**
     * Take the vendor's slot for the next 24 hours. True: fetch. False:
     * the vendor was fetched less than 24 hours ago, so fetch nothing.
     */
    public static function claim(string $key, string $by): bool
    {
        $now = Carbon::now()->startOfMinute();
        $by = mb_substr($by, 0, 120);

        if (! self::tableReady()) {
            // The migration has not run yet: the cache keeps the same rule.
            return Cache::add(self::CACHE_PREFIX.$key, ['at' => $now->toIso8601String(), 'by' => $by], $now->copy()->addHours(self::HOURS));
        }

        $taken = DB::table(self::TABLE)
            ->where('vendor_key', $key)
            ->where(fn ($q) => $q->whereNull('synced_at')->orWhere('synced_at', '<=', $now->copy()->subHours(self::HOURS)))
            ->update(['synced_at' => $now, 'synced_by' => $by, 'updated_at' => Carbon::now()]);
        if ($taken === 1) {
            return true;
        }

        try {
            DB::table(self::TABLE)->insert([
                'vendor_key' => $key,
                'synced_at' => $now,
                'synced_by' => $by,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            // A row exists and is less than 24 hours old.
            return false;
        }
    }

    /**
     * The last fetch: when and by which importer.
     *
     * @return array{at: Carbon, by: string}|null
     */
    public static function last(string $key): ?array
    {
        if (! self::tableReady()) {
            $cached = Cache::get(self::CACHE_PREFIX.$key);

            return is_array($cached) && ! empty($cached['at'])
                ? ['at' => Carbon::parse($cached['at']), 'by' => (string) ($cached['by'] ?? '')]
                : null;
        }

        $row = DB::table(self::TABLE)->where('vendor_key', $key)->first(['synced_at', 'synced_by']);

        return $row && $row->synced_at
            ? ['at' => Carbon::parse($row->synced_at), 'by' => (string) $row->synced_by]
            : null;
    }

    /** When this vendor may next be fetched; null if it may be now. */
    public static function nextAllowedAt(string $key): ?Carbon
    {
        $last = self::last($key);
        if ($last === null) {
            return null;
        }
        $next = $last['at']->copy()->addHours(self::HOURS);

        return $next->greaterThan(Carbon::now()) ? $next : null;
    }

    /**
     * For import jobs: take the slot, or leave the config a note and move
     * its next run to the first minute it may run. True: fetch.
     */
    public static function claimForConfig(ScrapingConfig $config): bool
    {
        $key = self::keyForConfig($config);
        if (self::claim($key, self::describe($config))) {
            return true;
        }

        $last = self::last($key);
        $next = self::nextAllowedAt($key);

        $changes = ['last_error' => self::skipNote($key, $config->vendor_name ?: 'This vendor')];
        if ($next && $config->enabled && ($config->next_run_at === null || $config->next_run_at->greaterThan($next))) {
            $changes['next_run_at'] = $next;
        }
        ScrapingConfig::query()->whereKey($config->getKey())->update($changes);
        foreach ($changes as $attribute => $value) {
            $config->setAttribute($attribute, $value);
            $config->syncOriginalAttribute($attribute);
        }

        Log::info('Vendor sync skipped: once a day', [
            'config_id' => $config->id,
            'vendor_key' => $key,
            'last_synced_at' => $last['at'] ?? null,
            'next_allowed_at' => $next,
        ]);

        return false;
    }

    /** Why a fetch was refused, for the admin and the sync logs. */
    public static function skipNote(string $key, string $vendorName): string
    {
        $last = self::last($key);
        $next = self::nextAllowedAt($key);
        if (! $last || ! $next) {
            return "Not run: {$vendorName} was already synced in the last 24 hours.";
        }

        return "Not run: {$vendorName} was already synced at ".self::when($last['at'])
            .($last['by'] !== '' ? " ({$last['by']})" : '')
            .'. Each vendor is synced at most once in 24 hours. Next run after '.self::when($next).'.';
    }

    /** For "sync now" buttons: null when a sync may start now. */
    public static function waitMessage(string $key, string $vendorName, bool $forVendor = false): ?string
    {
        $next = self::nextAllowedAt($key);
        if ($next === null) {
            return null;
        }

        return $forVendor
            ? 'Your catalog was already synced in the last 24 hours. We sync each store at most once a day, so the next sync can run after '.self::when($next).'.'
            : "{$vendorName} was already synced in the last 24 hours. Each vendor is synced at most once a day; the next sync can run after ".self::when($next).'.';
    }

    /** "Dec 9, 5:12 AM ET" */
    public static function when(Carbon $time): string
    {
        return $time->copy()->setTimezone('America/New_York')->format('M j, g:i A').' ET';
    }

    /** Recheck the table next time (tests that roll the migration back). */
    public static function resetReady(): void
    {
        self::$tableReady = false;
    }

    private static function describe(ScrapingConfig $config): string
    {
        return ($config->type ?: ScrapingConfig::TYPE_CSS_SCRAPE).' import, config #'.$config->id;
    }

    private static function tableReady(): bool
    {
        // Only "yes" is kept: the table never goes away once it exists.
        return self::$tableReady || (self::$tableReady = Schema::hasTable(self::TABLE));
    }
}
