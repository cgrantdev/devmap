<?php

namespace App\Support\Newsletter;

use App\Models\Brand;
use App\Models\VendorPromotion;
use App\Models\VendorSetting;
use App\Support\CouponPageSeo;
use Illuminate\Support\Carbon;

/**
 * What goes in the weekly email: the week's biggest price drops, sales
 * running now, and vendors listed this week. Every figure comes from data
 * the site already shows; a week with nothing in it sends no email.
 */
final class WeeklyDigest
{
    /** A drop must be at least this many percent. */
    public const DROP_MIN_PCT = 5.0;

    /** Listings that cost less than this before the drop are left out. */
    public const DROP_MIN_OLD_PRICE = 20.0;

    public const MAX_DROPS = 8;

    public const MAX_DROPS_PER_VENDOR = 2;

    public const MAX_SALES = 6;

    public const MAX_NEW_VENDORS = 4;

    /** The src tag on /go/ links in the weekly email. */
    public const SRC = 'email-weekly';

    /**
     * @return array{drops: list<array<string, mixed>>, sales: list<array<string, mixed>>, new_vendors: list<array<string, mixed>>}
     */
    public static function build(?Carbon $now = null): array
    {
        $now = $now ? $now->copy() : Carbon::now();
        $since = $now->copy()->subDays(7);

        return [
            'drops' => self::drops($since),
            'sales' => self::sales(),
            'new_vendors' => self::newVendors($since),
        ];
    }

    /** @param  array<string, list<mixed>>  $digest */
    public static function isEmpty(array $digest): bool
    {
        return ($digest['drops'] ?? []) === []
            && ($digest['sales'] ?? []) === []
            && ($digest['new_vendors'] ?? []) === [];
    }

    /** @param  array<string, list<array<string, mixed>>>  $digest */
    public static function subject(array $digest): string
    {
        $drops = $digest['drops'] ?? [];
        if ($drops !== []) {
            $top = $drops[0];
            $lead = sprintf('%s down %s%% at %s', $top['name'], self::pct($top['drop_pct']), $top['vendor']);
            $more = count($drops) - 1;

            return $more > 0
                ? $lead.', plus '.$more.' more price drop'.($more === 1 ? '' : 's')
                : $lead;
        }
        $sales = count($digest['sales'] ?? []);
        if ($sales > 0) {
            return $sales === 1
                ? '1 peptide vendor sale running this week'
                : "{$sales} peptide vendor sales running this week";
        }

        return 'New peptide vendors on Peptidemap this week';
    }

    /**
     * Email-ready fields for one price drop (PriceDrops row). Also used by
     * vendor price alerts, with their own src tag.
     *
     * @param  array<string, mixed>  $drop
     * @return array<string, mixed>
     */
    public static function presentDrop(array $drop, string $src): array
    {
        $product = $drop['product'];
        $brand = $product->brand;
        $setting = $brand?->vendorSetting;
        $code = strtoupper(trim((string) ($setting?->coupon_code ?? '')));

        return [
            'name' => (string) ($product->display_name ?: $product->name),
            'vendor' => (string) ($brand?->name ?? ''),
            'symbol' => $drop['currency_symbol'] ?: '$',
            'old_price' => $drop['old_price'],
            'new_price' => $drop['new_price'],
            'drop_pct' => $drop['drop_pct'],
            'drop_label' => self::pct($drop['drop_pct']),
            'product_url' => url('/product/'.($brand?->slug ?? 'unknown').'/'.$product->slug.'/'.$product->id),
            'go_url' => Newsletter::goUrl((int) $product->id, $src),
            'coupon_code' => $code !== '' ? $code : null,
            'coupon_pct' => CouponPageSeo::percentOff($setting?->coupon_discount_percent),
        ];
    }

    /** "12" for 12.0, "12.5" otherwise. */
    public static function pct(float|int $value): string
    {
        $rounded = round((float) $value, 1);

        return floor($rounded) == $rounded ? (string) (int) $rounded : number_format($rounded, 1);
    }

    /** @return list<array<string, mixed>> */
    private static function drops(Carbon $since): array
    {
        $out = [];
        $perVendor = [];
        foreach (PriceDrops::since($since, self::DROP_MIN_PCT, null, self::DROP_MIN_OLD_PRICE) as $drop) {
            // Ranked by dollars saved, so other currencies would rank wrong.
            if ($drop['currency_code'] !== 'USD') {
                continue;
            }
            $brandId = (int) $drop['product']->brand_id;
            if (($perVendor[$brandId] ?? 0) >= self::MAX_DROPS_PER_VENDOR) {
                continue;
            }
            $perVendor[$brandId] = ($perVendor[$brandId] ?? 0) + 1;
            $out[] = self::presentDrop($drop, self::SRC);
            if (count($out) >= self::MAX_DROPS) {
                break;
            }
        }

        return $out;
    }

    /**
     * Boosted codes first (they end soonest), then storefront promotions,
     * newest first. One line per vendor.
     *
     * @return list<array<string, mixed>>
     */
    private static function sales(): array
    {
        $sales = [];
        $vendors = [];

        $boosted = VendorSetting::query()
            ->forPublic(true)
            ->whereNotNull('coupon_boost_expires_at')
            ->where('coupon_boost_expires_at', '>', now())
            ->whereHas('brand', fn ($q) => $q->where('is_active', true))
            ->with(['brand' => fn ($q) => $q->forPublic()])
            ->orderBy('coupon_boost_expires_at')
            ->get();
        foreach ($boosted as $setting) {
            $boost = VendorSales::boost($setting);
            if (! $boost || ! $setting->brand || isset($vendors[$setting->brand_id])) {
                continue;
            }
            $vendors[$setting->brand_id] = true;
            $sales[] = [
                'vendor' => $setting->brand->name,
                'url' => VendorSales::vendorUrl($setting->brand->slug, $setting->coupon_code),
                'title' => $boost['title'],
                'code' => null,
                'ends' => $boost['ends'],
                'detail' => null,
            ];
        }

        foreach (VendorSales::livePromotions() as $promotion) {
            /** @var VendorPromotion $promotion */
            if (count($sales) >= self::MAX_SALES) {
                break;
            }
            if (! $promotion->brand || isset($vendors[$promotion->brand_id])) {
                continue;
            }
            $vendors[$promotion->brand_id] = true;
            $sales[] = [
                'vendor' => $promotion->brand->name,
                'url' => VendorSales::vendorUrl($promotion->brand->slug, $promotion->brand->vendorSetting?->coupon_code),
            ] + VendorSales::presentPromotion($promotion);
        }

        return array_slice($sales, 0, self::MAX_SALES);
    }

    /**
     * Approved, active vendors added in the last week.
     *
     * @return list<array<string, mixed>>
     */
    private static function newVendors(Carbon $since): array
    {
        return Brand::query()
            ->where('is_active', true)
            ->where('created_at', '>=', $since)
            ->whereHas('vendorSetting', fn ($q) => $q->where('approval_status', 'approved'))
            ->with(['vendorSetting' => fn ($q) => $q->forPublic()])
            ->orderByDesc('created_at')
            ->limit(self::MAX_NEW_VENDORS)
            ->get(['id', 'name', 'slug', 'created_at'])
            ->map(function (Brand $brand) {
                $setting = $brand->vendorSetting;
                $code = strtoupper(trim((string) ($setting?->coupon_code ?? '')));

                return [
                    'vendor' => $brand->name,
                    'url' => url('/brand/'.$brand->slug),
                    'code' => $code !== '' ? $code : null,
                    'code_pct' => CouponPageSeo::percentOff($setting?->coupon_discount_percent),
                ];
            })
            ->values()
            ->all();
    }
}
