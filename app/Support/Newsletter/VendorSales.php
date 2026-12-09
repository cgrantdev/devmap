<?php

namespace App\Support\Newsletter;

use App\Models\VendorPromotion;
use App\Models\VendorSetting;
use App\Support\CouponPageSeo;
use Illuminate\Support\Carbon;

/**
 * Sales running at vendors, for the weekly email and vendor price alerts:
 * a boosted Peptidemap code (coupon boost) or a storefront promotion. The
 * same two things the coupon page's sale banner shows.
 */
final class VendorSales
{
    /** Sale end dates are entered and shown in Eastern time. */
    private const TZ = 'America/New_York';

    /** @return array{title: string, code: string, ends: ?string, expires_at: Carbon}|null */
    public static function activeBoost(int $brandId): ?array
    {
        $setting = VendorSetting::query()->forPublic(true)->where('brand_id', $brandId)->first();

        return $setting ? self::boost($setting) : null;
    }

    /**
     * The boosted code while one runs. $setting must be loaded with
     * forPublic(true), or a scheduled boost would read as running.
     *
     * @return array{title: string, code: string, ends: ?string, expires_at: Carbon}|null
     */
    public static function boost(VendorSetting $setting): ?array
    {
        $code = strtoupper(trim((string) $setting->coupon_code));
        if ($code === '' || ! $setting->couponBoostActive()) {
            return null;
        }
        $pct = CouponPageSeo::percentOff($setting->coupon_discount_percent);

        return [
            'title' => $pct ? "{$pct}% off with code {$code}" : "Code {$code}",
            'code' => $code,
            'ends' => self::endLabel($setting->coupon_boost_expires_at),
            'expires_at' => Carbon::instance($setting->coupon_boost_expires_at),
        ];
    }

    /**
     * Promotions live now, at one vendor or all, newest first.
     *
     * @return \Illuminate\Support\Collection<int, VendorPromotion>
     */
    public static function livePromotions(?int $brandId = null)
    {
        $now = now();

        return VendorPromotion::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))
            ->whereHas('brand', fn ($q) => $q->where('is_active', true))
            ->with([
                'brand' => fn ($q) => $q->forPublic(),
                'brand.vendorSetting' => fn ($q) => $q->forPublic(),
                'category:id,name',
            ])
            ->orderByDesc('id')
            ->get()
            ->sortByDesc(fn (VendorPromotion $promotion) => self::wentLiveAt($promotion)->getTimestamp())
            ->values();
    }

    /**
     * When a promotion started showing: created, approved (vendor
     * submissions start inactive) or its start time, whichever is last.
     */
    public static function wentLiveAt(VendorPromotion $promotion): Carbon
    {
        $times = array_filter([$promotion->created_at, $promotion->starts_at, $promotion->reviewed_at]);
        $latest = Carbon::createFromTimestamp(0);
        foreach ($times as $time) {
            $time = Carbon::instance($time);
            if ($time->gt($latest)) {
                $latest = $time;
            }
        }

        return $latest;
    }

    /** @return array{title: string, code: ?string, ends: ?string, detail: ?string} */
    public static function presentPromotion(VendorPromotion $promotion): array
    {
        return [
            'title' => rtrim(trim((string) $promotion->title), '.!'),
            'code' => $promotion->code ? strtoupper(trim((string) $promotion->code)) : null,
            'ends' => self::endLabel($promotion->ends_at),
            'detail' => $promotion->category ? 'Applies to '.$promotion->category->name.'.' : null,
        ];
    }

    /** "Dec 12", in Eastern time, or null for no end date. */
    public static function endLabel(mixed $at): ?string
    {
        return $at instanceof \DateTimeInterface
            ? Carbon::instance($at)->setTimezone(self::TZ)->format('M j')
            : null;
    }

    /**
     * The coupon page while the vendor has a code (it 404s without one),
     * else the vendor page. Absolute.
     */
    public static function vendorUrl(?string $slug, ?string $couponCode): string
    {
        if (! $slug) {
            return url('/vendors');
        }

        return trim((string) $couponCode) !== '' ? url('/coupon/'.$slug) : url('/brand/'.$slug);
    }
}
