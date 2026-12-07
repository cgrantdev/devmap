<?php

namespace App\Support\VendorPage;

use App\Models\VendorSetting;

/**
 * The vendor's code as the vendor page prices it: [percent, code] while a
 * code is set with a discount between 0 and 100%, else null.
 *
 * A boost that has ended but has not been put back yet (the revert job
 * runs every 5 minutes) is never shown as a discount: its code and percent
 * give way to the vendor's own coupon (VendorSetting::standardCoupon()).
 * Needs COLUMNS loaded on the setting; without the boost state it reads the
 * live columns as they are.
 */
final class VendorCoupon
{
    public const COLUMNS = [
        'coupon_code',
        'coupon_discount_percent',
        'coupon_discount_previous_percent',
        'coupon_code_previous',
        'coupon_boost_code',
        'coupon_boost_starts_at',
        'coupon_boost_expires_at',
    ];

    /** @return array{percent: float, code: string}|null */
    public static function active(?VendorSetting $vs): ?array
    {
        if (! $vs) {
            return null;
        }
        $percent = $vs->coupon_discount_percent;
        $code = $vs->coupon_code;

        $attributes = $vs->getAttributes();
        $boostLoaded = array_key_exists('coupon_boost_starts_at', $attributes)
            && array_key_exists('coupon_boost_expires_at', $attributes);
        $boostEnded = $boostLoaded
            && $vs->coupon_boost_expires_at !== null
            && $vs->coupon_boost_starts_at === null
            && $vs->coupon_boost_expires_at->isPast();
        if ($boostEnded) {
            [$percent, $code] = $vs->standardCoupon();
        }

        $code = strtoupper(trim((string) $code));
        if ($code === '' || ! is_numeric($percent)) {
            return null;
        }
        $percent = (float) $percent;
        if ($percent <= 0 || $percent >= 100) {
            return null;
        }

        return ['percent' => $percent, 'code' => $code];
    }

    /** Price after the code, rounded like the product cards. */
    public static function apply(float $listed, ?array $coupon): float
    {
        if ($coupon === null || $listed <= 0) {
            return round($listed, 2);
        }

        return round($listed * (1 - $coupon['percent'] / 100), 2);
    }

    /** "10% off", "12.5% off". */
    public static function percentLabel(array $coupon): string
    {
        $pct = $coupon['percent'];
        $text = abs($pct - round($pct)) < 0.001 ? (string) (int) round($pct) : rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.');

        return "{$text}% off";
    }
}
