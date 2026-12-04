<?php

namespace App\Support;

use App\Models\Product;
use App\Models\VendorSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * "Prices checked" on /coupon/{slug}: the last time this vendor's prices
 * were actually checked (agency spec, Dec 3 2026). The newest of three
 * records:
 *
 * - import: products.last_scraped_at. Every catalog import (page scrapes,
 *   store APIs, feeds, file imports, the push API) stamps it on each
 *   product it reads, whether or not the price changed.
 * - sync: vendor_settings.feed_last_synced_at, stamped on each successful
 *   run of a vendor's own sync command (vistara:sync and the like), which
 *   writes products directly.
 * - hand: vendor_settings.prices_confirmed_at, for prices kept by hand. Set
 *   when an admin clicks "Prices checked today" on the vendor's admin page,
 *   or when an admin or the vendor changes a listed price of a vendor that
 *   has no import or sync record.
 *
 * Never a created date or updated_at: the image mirror and category fixes
 * save product rows without reading prices. No record, no date.
 */
final class PriceCheck
{
    public const IMPORT = 'import';

    public const SYNC = 'sync';

    public const HAND = 'hand';

    /** An import or sync this recent means the prices update automatically. */
    public const AUTO_DAYS = 30;

    private const SOURCE_LABELS = [
        self::IMPORT => 'the last catalog import',
        self::SYNC => 'the last run of the vendor\'s own sync',
        self::HAND => 'the last check by hand',
    ];

    private const READY_KEY = 'vendor_settings_prices_confirmed_ready';

    /** Only "yes" is kept, as in VendorSubmissions::ready(). */
    private static bool $ready = false;

    /**
     * Whether prices_confirmed_at exists (2026_12_05_100000). A failed
     * migration is silent on deploy, so readers ask before selecting it.
     */
    public static function ready(): bool
    {
        if (self::$ready || Cache::get(self::READY_KEY)) {
            return self::$ready = true;
        }
        $ready = Schema::hasColumn('vendor_settings', 'prices_confirmed_at');
        if ($ready) {
            Cache::forever(self::READY_KEY, true);
        }

        return self::$ready = $ready;
    }

    /** The newest import stamp on the products the coupon page lists. */
    public static function importedAt(int $brandId): ?Carbon
    {
        $newest = Product::visible()
            ->where('brand_id', $brandId)
            ->where('status', 'active')
            ->max('last_scraped_at');

        return $newest ? Carbon::parse($newest) : null;
    }

    /**
     * The date the page shows and which record it comes from, and the
     * newest import or sync on its own, which decides "Prices update
     * automatically". A check by hand dates the prices but never makes
     * that claim.
     *
     * @return array{checked: ?Carbon, source: ?string, automatic: ?Carbon}
     */
    public static function latest(?\DateTimeInterface $imported, ?VendorSetting $vs): array
    {
        $records = [
            self::IMPORT => $imported,
            self::SYNC => $vs?->feed_last_synced_at,
            self::HAND => self::ready() ? $vs?->prices_confirmed_at : null,
        ];

        $checked = null;
        $source = null;
        $automatic = null;
        foreach ($records as $kind => $at) {
            if (! $at instanceof \DateTimeInterface) {
                continue;
            }
            $at = Carbon::instance($at);
            if ($kind !== self::HAND && ($automatic === null || $at->gt($automatic))) {
                $automatic = $at;
            }
            if ($checked === null || $at->gt($checked)) {
                $checked = $at;
                $source = $kind;
            }
        }

        return ['checked' => $checked, 'source' => $source, 'automatic' => $automatic];
    }

    /** Whether an import or sync this recent keeps the prices up to date. */
    public static function automatic(?Carbon $automatic): bool
    {
        return $automatic !== null && $automatic->gte(now()->subDays(self::AUTO_DAYS));
    }

    /**
     * For the admin vendor page and the agency's coupon editor: what the
     * coupon page shows, where it comes from, and each record on its own.
     *
     * @return array{ready: bool, shown: ?string, source: ?string, imported: ?string, synced: ?string, hand: ?string}
     */
    public static function stateFor(int $brandId): array
    {
        $vs = VendorSetting::where('brand_id', $brandId)->first();
        $imported = self::importedAt($brandId);
        $latest = self::latest($imported, $vs);
        $label = fn ($at) => $at instanceof \DateTimeInterface ? Carbon::instance($at)->format('M j, Y') : null;

        return [
            'ready' => self::ready(),
            'shown' => $label($latest['checked']),
            'source' => $latest['source'] ? self::SOURCE_LABELS[$latest['source']] : null,
            'imported' => $label($imported),
            'synced' => $label($vs?->feed_last_synced_at),
            'hand' => self::ready() ? $label($vs?->prices_confirmed_at) : null,
        ];
    }

    /** Someone checked every listed price against the vendor's site now. */
    public static function confirm(int $brandId): bool
    {
        if (! self::ready()) {
            return false;
        }

        return VendorSetting::where('brand_id', $brandId)->update(['prices_confirmed_at' => now()]) > 0;
    }

    /** Removes the check by hand, for one recorded by mistake. */
    public static function clear(int $brandId): void
    {
        if (self::ready()) {
            VendorSetting::where('brand_id', $brandId)->update(['prices_confirmed_at' => null]);
        }
    }

    /**
     * An admin or the vendor changed this product's price. For a vendor
     * kept by hand (no import or sync record) that is a price check, as long
     * as the coupon page lists the product. A vendor with an import keeps
     * the import's date, so a fix to one price never makes a stale catalog
     * look checked.
     */
    public static function priceChangedByHand(Product $product): void
    {
        $brandId = (int) $product->brand_id;
        if (! self::ready() || $brandId === 0) {
            return;
        }
        $listed = Product::visible()
            ->where('status', 'active')
            ->whereKey($product->getKey())
            ->exists();
        if (! $listed) {
            return;
        }
        $vs = VendorSetting::where('brand_id', $brandId)->first(['id', 'brand_id', 'feed_last_synced_at']);
        if (! $vs || $vs->feed_last_synced_at !== null || self::importedAt($brandId) !== null) {
            return;
        }

        VendorSetting::whereKey($vs->id)->update(['prices_confirmed_at' => now()]);
    }
}
