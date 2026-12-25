<?php

use App\Models\ProductCategory;
use App\Models\ScrapingConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Imports Bench Grade Peptides' catalog (11 Dec 2026). The vendor page
 * listed no products.
 *
 * Their store is a custom Next.js site. "Discover Products" looks for
 * /product/ and /products/ links, and theirs are
 * /catalogue/{category}/{product}, so it found nothing. The "Page Scraper"
 * only refreshes products we already list, so it had nothing to refresh.
 * Their sitemap lists every product page, and each page is a schema.org
 * Product with one offer per size (single-vial prices, USD), which the
 * JSON-LD importer reads. The stack pages (several vials sold together)
 * are left out.
 *
 * The vendor's first config becomes the JSON-LD importer, due now, daily
 * after that (once a day per vendor, VendorSyncLimit); its other configs
 * are switched off so pages are not fetched twice. Same shape as
 * 2026_12_04_150000_jupiter_summit_catalog_imports.
 *
 * New products are filed under the longest category alias inside their
 * name. Bench Grade's names for tirzepatide and retatrutide ("GLP-2 T",
 * "GLP-3 R", as their pages say) and their blends ("BPC-157 / TB-500 5/5"
 * would go under BPC-157, "KLOW Blend 80mg (GHK-Cu / BPC-157 / …)" too)
 * get aliases, specific enough to file every vendor's future imports. Same
 * shape as 2026_12_04_160000_jupiter_summit_compounds. Products already
 * filed are not changed.
 *
 * down() restores every config as it was, and the aliases.
 */
return new class extends Migration
{
    private const BACKUP_KEY = 'bench_grade_catalog_import_2026_12_11_backup';

    private const SLUG = 'bench-grade-peptides';

    private const CONFIG_COLUMNS = [
        'type', 'products_url', 'store_url', 'selectors', 'auth_credentials',
        'frequency', 'auto_promote', 'enabled', 'next_run_at', 'last_error',
    ];

    private const SPEC = [
        'type' => ScrapingConfig::TYPE_JSON_LD,
        'products_url' => 'https://www.benchgradepeptides.com/sitemap.xml',
        'store_url' => 'https://www.benchgradepeptides.com',
        'selectors' => [
            // /catalogue/{category}/{product}; not the category pages
            // (/catalogue/{category}) or the stacks.
            'url_pattern' => '~^/catalogue/(?!stacks/)[^/]+/[^/]+/?$~i',
            'max_products' => 100,
        ],
        'currency' => 'USD',
    ];

    /** Alias keyword => compare slug, for every vendor's future imports. */
    private const ALIASES = [
        'glp-2 t' => 'tirzepatide',
        'glp-3 r' => 'retatrutide',
        'bpc-157 / tb-500' => 'bpc-157-tb-500',
        'cjc-1295 (no dac) + ipamorelin' => 'cjc-1295-ipamorelin',
        'klow blend' => 'klow-blend-ghk-cu-bpc-157-tb-500-kpv',
        'glow blend' => 'glow',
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
            try {
                $credentials = is_array($config->auth_credentials) ? $config->auth_credentials : [];
            } catch (\Throwable) {
                // Unreadable under this key; this importer needs none, and a
                // failed migration would hold up every later one on deploy.
                $credentials = [];
            }
            $credentials['currency_code'] = self::SPEC['currency'];

            $config->fill([
                'vendor_name' => $brand->name,
                'type' => self::SPEC['type'],
                'products_url' => self::SPEC['products_url'],
                'store_url' => self::SPEC['store_url'],
                'selectors' => self::SPEC['selectors'],
                'auth_credentials' => $credentials,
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
