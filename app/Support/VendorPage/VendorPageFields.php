<?php

namespace App\Support\VendorPage;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Whether migration 2026_12_08_100000 (legal_name, returns_summary,
 * reviews_summary, and a COA's listing and batch) has run. A failed
 * migration is silent on deploy, so every reader asks before selecting
 * or saving the new columns, and the vendor page renders without them
 * until then.
 */
final class VendorPageFields
{
    private const READY_KEY = 'vendor_page_fields_ready';

    /** Only "yes" is kept, as in VendorSubmissions::ready(). */
    private static bool $ready = false;

    public static function ready(): bool
    {
        if (self::$ready || Cache::get(self::READY_KEY)) {
            return self::$ready = true;
        }
        $ready = Schema::hasColumn('vendor_settings', 'legal_name')
            && Schema::hasColumn('vendor_settings', 'returns_summary')
            && Schema::hasColumn('vendor_settings', 'reviews_summary')
            && Schema::hasColumn('vendor_coas', 'product_id')
            && Schema::hasColumn('vendor_coas', 'batch');
        if ($ready) {
            Cache::forever(self::READY_KEY, true);
        }

        return self::$ready = $ready;
    }

    /** vendor_settings columns the vendor page reads once they exist. */
    public static function settingColumns(): array
    {
        return self::ready() ? ['legal_name', 'returns_summary', 'reviews_summary'] : [];
    }

    /** For tests: forget a cached answer. */
    public static function reset(): void
    {
        self::$ready = false;
        Cache::forget(self::READY_KEY);
    }
}
