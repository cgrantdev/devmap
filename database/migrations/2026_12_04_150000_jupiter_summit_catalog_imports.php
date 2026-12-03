<?php

use App\Models\ScrapingConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Imports the catalogs of Jupiter Peptides and Summit Research (4 Dec
 * 2026). Both listed no products.
 *
 *   Jupiter Peptides   40 product pages in the sitemap (the gift card page
 *                      left out). Each page is a schema.org ProductGroup
 *                      whose variants are a single vial and a 10-pack of
 *                      each size, about 83 listings (CAD).
 *   Summit Research    26 products, a schema.org Product per page (USD).
 *                      The four kit-case pages (a storage case) are left out.
 *
 * Each vendor's first config becomes the JSON-LD importer, due now (the
 * scheduler runs it a minute after deploy), daily after that; its other
 * configs are switched off so pages are not fetched twice. Same shape as
 * 2026_11_25_100000_vendor_catalog_imports.
 *
 * down() restores every config as it was.
 */
return new class extends Migration
{
    private const BACKUP_KEY = 'vendor_catalog_imports_2026_12_04_backup';

    private const CONFIG_COLUMNS = [
        'type', 'products_url', 'store_url', 'selectors', 'auth_credentials',
        'frequency', 'auto_promote', 'enabled', 'next_run_at', 'last_error',
    ];

    private const VENDORS = [
        'jupiter-peptides' => [
            'type' => ScrapingConfig::TYPE_JSON_LD,
            'products_url' => 'https://jupiter-peptides.com/sitemap.xml',
            'store_url' => 'https://jupiter-peptides.com',
            'selectors' => [
                'url_pattern' => '~^/catalog/item-details/product/(?!gift-cards/?$)[^/]+/?$~i',
                'max_products' => 100,
            ],
            'currency' => 'CAD',
        ],
        'summit-research' => [
            'type' => ScrapingConfig::TYPE_JSON_LD,
            'products_url' => 'https://summitpep.com/sitemap.xml',
            'store_url' => 'https://summitpep.com',
            'selectors' => [
                'url_pattern' => '~^/products/(?!summit-kit-case)[^/]+/?$~i',
                'max_products' => 100,
            ],
            'currency' => 'USD',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('brands') || ! Schema::hasTable('scraping_configs')) {
            return;
        }

        $backup = ['configs' => []];

        foreach (self::VENDORS as $slug => $spec) {
            $brand = DB::table('brands')->where('slug', $slug)->first(['id', 'name']);
            if (! $brand) {
                continue;
            }

            $configs = ScrapingConfig::where('vendor_id', $brand->id)->orderBy('id')->get();
            $config = $configs->first();
            $others = $configs->slice(1)->filter(fn (ScrapingConfig $c) => (bool) $c->enabled);
            $backup['configs'][$slug] = [
                'config_id' => $config?->id,
                'original' => $config ? array_intersect_key($config->getRawOriginal(), array_flip(self::CONFIG_COLUMNS)) : null,
                'disabled_config_ids' => $others->pluck('id')->values()->all(),
            ];

            $config ??= new ScrapingConfig(['vendor_id' => $brand->id]);
            try {
                $credentials = is_array($config->auth_credentials) ? $config->auth_credentials : [];
            } catch (\Throwable) {
                // Unreadable under this key; this importer needs none, and a
                // failed migration would hold up every later one on deploy.
                $credentials = [];
            }
            $credentials['currency_code'] = $spec['currency'];

            $config->fill([
                'vendor_name' => $brand->name,
                'type' => $spec['type'],
                'products_url' => $spec['products_url'],
                'store_url' => $spec['store_url'],
                'selectors' => $spec['selectors'],
                'auth_credentials' => $credentials,
                'enabled' => true,
                'frequency' => 'daily',
                'auto_promote' => true,
                'last_error' => null,
                'next_run_at' => now(),
            ])->save();

            if ($configs->isEmpty()) {
                $backup['configs'][$slug]['created_config_id'] = $config->id;
            }
            if ($others->isNotEmpty()) {
                ScrapingConfig::whereKey($others->pluck('id'))->update(['enabled' => false]);
            }
        }

        if (Schema::hasTable('settings')) {
            DB::table('settings')->updateOrInsert(
                ['key' => self::BACKUP_KEY],
                ['value' => json_encode($backup), 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('settings') || ! Schema::hasTable('scraping_configs')) {
            return;
        }

        $backup = json_decode((string) DB::table('settings')->where('key', self::BACKUP_KEY)->value('value'), true);
        if (! is_array($backup)) {
            return;
        }

        foreach ($backup['configs'] ?? [] as $entry) {
            if (! empty($entry['config_id']) && is_array($entry['original'] ?? null)) {
                DB::table('scraping_configs')->where('id', $entry['config_id'])->update($entry['original']);
            } elseif (! empty($entry['created_config_id'])) {
                DB::table('scraping_configs')->where('id', $entry['created_config_id'])->delete();
            }
            if (! empty($entry['disabled_config_ids'])) {
                DB::table('scraping_configs')->whereIn('id', $entry['disabled_config_ids'])->update(['enabled' => true]);
            }
        }

        DB::table('settings')->where('key', self::BACKUP_KEY)->delete();
    }
};
