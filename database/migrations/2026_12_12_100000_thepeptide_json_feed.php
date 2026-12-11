<?php

use App\Models\ProductCategory;
use App\Models\ScrapingConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Imports ThePeptide.ca's catalog from the JSON feed they sent (12 Dec
 * 2026, via Julia): https://thepeptide.ca/catalogue.json, public, no key.
 * The vendor page (/brand/thepeptide) listed no products.
 *
 * The feed lists every product with its sizes: "title", and per size
 * "title" (a size label, "10mg (5mg+5mg)" or Shopify's "Default Title"),
 * "mg", "priceCad", "inStock" and "sku". selectors.fields maps those names
 * onto ours (RunJsonFeedIngestJob::rowsFromMappedFeed). Prices are CAD;
 * the vendor's country (Canada) sets the currency. One request a day reads
 * the whole catalog.
 *
 * The vendor's first config becomes the JSON feed importer, due now, daily
 * after that (once a day per vendor, VendorSyncLimit); its other configs
 * are switched off. Same shape as
 * 2026_12_04_150000_jupiter_summit_catalog_imports.
 *
 * New products are filed under the longest category alias inside their
 * name, and some of ThePeptide's names would land on the wrong compare
 * page: GLOW and KLOW name their parts ("GHK-Cu + BPC-157 + TB-500"), so
 * the "bpc-157 + tb-500" alias would take them to the BPC-157 / TB-500
 * page; "Tesamorelin + Ipamorelin Blend" would go to Tesamorelin and
 * "CJC-1295 (no DAC) + Ipamorelin" to Ipamorelin. Aliases by composition
 * fix that for every vendor's future imports. Products already filed are
 * not changed.
 *
 * down() restores every config as it was, and the aliases.
 */
return new class extends Migration
{
    private const BACKUP_KEY = 'thepeptide_json_feed_2026_12_12_backup';

    private const SLUG = 'thepeptide';

    private const CONFIG_COLUMNS = [
        'type', 'products_url', 'store_url', 'selectors',
        'frequency', 'auto_promote', 'enabled', 'next_run_at', 'last_error',
    ];

    private const FEED_URL = 'https://thepeptide.ca/catalogue.json';

    private const STORE_URL = 'https://thepeptide.ca';

    private const FIELDS = [
        'name' => 'title',
        'price' => 'priceCad',
        'size' => 'title',
        'amount' => 'mg',
        'in_stock' => 'inStock',
        'sku' => 'sku',
    ];

    /** Alias keyword => compare slug, for every vendor's future imports. */
    private const ALIASES = [
        'ghk-cu + bpc-157 + tb-500 + kpv' => 'klow-blend-ghk-cu-bpc-157-tb-500-kpv',
        'ghk-cu + bpc-157 + tb-500' => 'glow',
        'tesamorelin + ipamorelin' => 'tesamorelin-ipamorelin',
        'cjc-1295 (no dac) + ipamorelin' => 'cjc-1295-ipamorelin',
        'epithalon' => 'epitalon',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('brands') || ! Schema::hasTable('scraping_configs')) {
            return;
        }

        $backup = ['config' => null, 'aliases' => []];

        $brand = DB::table('brands')->where('slug', self::SLUG)->first(['id', 'name']);
        if ($brand) {
            $configs = ScrapingConfig::where('vendor_id', $brand->id)->orderBy('id')->get();
            $config = $configs->first();
            $others = $configs->slice(1)->filter(fn (ScrapingConfig $c) => (bool) $c->enabled);
            $backup['config'] = [
                'config_id' => $config?->id,
                'original' => $config ? array_intersect_key($config->getRawOriginal(), array_flip(self::CONFIG_COLUMNS)) : null,
                'disabled_config_ids' => $others->pluck('id')->values()->all(),
            ];

            $config ??= new ScrapingConfig(['vendor_id' => $brand->id]);
            $config->fill([
                'vendor_name' => $brand->name,
                'type' => ScrapingConfig::TYPE_JSON_FEED,
                'products_url' => self::FEED_URL,
                'store_url' => self::STORE_URL,
                'selectors' => ['fields' => self::FIELDS],
                'enabled' => true,
                'frequency' => 'daily',
                'auto_promote' => true,
                'last_error' => null,
                'next_run_at' => now(),
            ])->save();

            if ($configs->isEmpty()) {
                $backup['config']['created_config_id'] = $config->id;
            }
            if ($others->isNotEmpty()) {
                ScrapingConfig::whereKey($others->pluck('id'))->update(['enabled' => false]);
            }
        }

        if (Schema::hasTable('category_aliases') && Schema::hasTable('product_categories')) {
            foreach (self::ALIASES as $keyword => $slug) {
                $categoryId = ProductCategory::findForCompareSlug($slug)?->id;
                if ($categoryId === null) {
                    continue;
                }
                $previous = DB::table('category_aliases')->where('keyword', $keyword)->value('product_category_id');
                if ($previous !== null && (int) $previous === (int) $categoryId) {
                    continue;
                }
                $backup['aliases'][$keyword] = $previous === null ? null : (int) $previous;
                DB::table('category_aliases')->updateOrInsert(
                    ['keyword' => $keyword],
                    ['product_category_id' => $categoryId, 'updated_at' => now(), 'created_at' => now()]
                );
            }
        }

        if (Schema::hasTable('settings') && ($backup['config'] !== null || $backup['aliases'] !== [])) {
            DB::table('settings')->updateOrInsert(
                ['key' => self::BACKUP_KEY],
                ['value' => json_encode($backup), 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $backup = json_decode((string) DB::table('settings')->where('key', self::BACKUP_KEY)->value('value'), true);
        if (! is_array($backup)) {
            return;
        }

        $entry = $backup['config'] ?? null;
        if (is_array($entry) && Schema::hasTable('scraping_configs')) {
            if (! empty($entry['config_id']) && is_array($entry['original'] ?? null)) {
                DB::table('scraping_configs')->where('id', $entry['config_id'])->update($entry['original']);
            } elseif (! empty($entry['created_config_id'])) {
                DB::table('scraping_configs')->where('id', $entry['created_config_id'])->delete();
            }
            if (! empty($entry['disabled_config_ids'])) {
                DB::table('scraping_configs')->whereIn('id', $entry['disabled_config_ids'])->update(['enabled' => true]);
            }
        }

        if (Schema::hasTable('category_aliases')) {
            foreach ($backup['aliases'] ?? [] as $keyword => $previous) {
                if ($previous === null) {
                    DB::table('category_aliases')->where('keyword', $keyword)->delete();
                } else {
                    DB::table('category_aliases')->where('keyword', $keyword)->update([
                        'product_category_id' => (int) $previous,
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        DB::table('settings')->where('key', self::BACKUP_KEY)->delete();
    }
};
