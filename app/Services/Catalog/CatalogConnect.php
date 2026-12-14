<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\ScrapingConfig;
use App\Models\VendorSetting;
use App\Support\VendorSyncLimit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Points a vendor's daily import at what the store check found
 * (CatalogCheck::remember / recall): their product list, WooCommerce
 * store, Shopify store or product pages.
 *
 * The vendor's first import config is updated, so admin's Integration tab
 * (which shows the first config) shows it, and every other config of the
 * vendor is switched off, so two importers never run for one store. The
 * import runs within a minute, or when the once-a-day limit next allows
 * (VendorSyncLimit).
 */
final class CatalogConnect
{
    /**
     * @param  array{config: array<string, mixed>, source?: string|null}  $kept
     */
    public static function apply(Brand $brand, array $kept): ScrapingConfig
    {
        $found = $kept['config'];

        $config = DB::transaction(function () use ($brand, $found, $kept) {
            $config = ScrapingConfig::where('vendor_id', $brand->id)->orderBy('id')->first()
                ?? new ScrapingConfig(['vendor_id' => $brand->id]);

            $settings = VendorSetting::firstOrNew(['brand_id' => $brand->id]);
            $selectors = is_array($found['selectors'] ?? null) ? $found['selectors'] : [];
            $auth = is_array($found['auth_credentials'] ?? null) ? $found['auth_credentials'] : [];

            $config->fill([
                'vendor_name' => $brand->name,
                'type' => $found['type'],
                'products_url' => $found['products_url'],
                // A Google Sheet has no store of its own: links in it are
                // read against the vendor's store.
                'store_url' => $found['store_url'] ?? $settings->shop_url ?? null,
                'selectors' => $selectors === [] ? null : $selectors,
                'auth_credentials' => $auth === [] ? null : $auth,
                'enabled' => true,
                'frequency' => 'daily',
                'auto_promote' => true,
                'last_error' => null,
                'next_run_at' => VendorSyncLimit::nextAllowedAt(VendorSyncLimit::keyForBrand($brand->id)) ?? now(),
            ]);
            // A whole catalog is filed by product name, never under one
            // pinned compound. No migration adds this column; clear it
            // only where a database has one.
            if (Schema::hasColumn('scraping_configs', 'product_category_id')) {
                $config->setAttribute('product_category_id', null);
            }
            $config->save();

            ScrapingConfig::where('vendor_id', $brand->id)
                ->whereKeyNot($config->getKey())
                ->where('enabled', true)
                ->update(['enabled' => false]);

            $settings->api_platform = self::platform($kept['source'] ?? null);
            if (empty($settings->shop_url) && !empty($found['store_url'])) {
                $settings->shop_url = $found['store_url'];
            }
            $settings->save();

            return $config;
        });

        Log::info('Vendor catalog connected', [
            'brand_id' => $brand->id,
            'config_id' => $config->id,
            'type' => $config->type,
            'products_url' => $config->products_url,
        ]);

        return $config;
    }

    /**
     * The platform the vendor form shows. A product list or product pages
     * are "custom", so a key saved later never turns the import back into
     * the WooCommerce REST importer.
     */
    private static function platform(?string $source): string
    {
        return match ($source) {
            'woo_store' => 'woocommerce',
            'shopify' => 'shopify',
            default => 'custom',
        };
    }
}
