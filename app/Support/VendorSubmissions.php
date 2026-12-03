<?php

namespace App\Support;

use App\Models\VendorCoa;
use App\Models\VendorProfileChange;
use App\Models\VendorPromotion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Sales, COAs and city/region changes a vendor submits from the vendor
 * dashboard (/vendor/coupon-page). Each waits for Julia in
 * /admin/vendor-submissions; only approved ones reach the coupon page
 * (Colin, Dec 4 2026: "Vendors submit, Julia approves").
 */
class VendorSubmissions
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const STATUSES = [self::PENDING, self::APPROVED, self::REJECTED];

    /** What a vendor may have waiting at once, per kind. */
    public const MAX_PENDING = 10;

    private const READY_CACHE_KEY = 'vendor_submissions_ready';

    /**
     * A coupon page asks several times. Only "yes" is kept: the columns
     * never go away, and a "no" kept in a long-running process (or across
     * tests) would outlive the migration.
     */
    private static bool $ready = false;

    /**
     * Whether migration 2026_12_04_140000 has run. Deploy migrations fail
     * silently, so every reader asks before touching the new columns.
     */
    public static function ready(): bool
    {
        if (self::$ready || Cache::get(self::READY_CACHE_KEY)) {
            return self::$ready = true;
        }
        $ready = Schema::hasColumn('vendor_promotions', 'status')
            && Schema::hasColumn('vendor_coas', 'status')
            && Schema::hasColumn('vendor_coas', 'file_path')
            && Schema::hasColumn('vendor_settings', 'city')
            && Schema::hasColumn('vendor_settings', 'region')
            && Schema::hasTable('vendor_profile_changes');
        if ($ready) {
            Cache::forever(self::READY_CACHE_KEY, true);
        }

        return self::$ready = $ready;
    }

    /** Everything waiting for review, for the admin sidebar badge. */
    public static function pendingCount(): int
    {
        if (! self::ready()) {
            return 0;
        }

        return VendorPromotion::where('status', self::PENDING)->count()
            + VendorCoa::where('status', self::PENDING)->count()
            + VendorProfileChange::where('status', self::PENDING)->count();
    }
}
