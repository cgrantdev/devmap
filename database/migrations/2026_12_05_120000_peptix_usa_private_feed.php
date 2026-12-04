<?php

use App\Models\ProductCategory;
use App\Models\ScrapingConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Peptix USA's product feed (sent 4 Dec 2026). Peptix's store is a
 * single-page app with no product data in its pages, so Peptix built a
 * JSON feed for us to read server to server. The feed's link carries a
 * private key, which is not in this file: it is saved on Peptix's admin
 * page (Integration tab, API Key; stored encrypted), and the importer adds
 * it to each request (selectors.key_param, RunJsonFeedIngestJob). Saving
 * the key runs the import within a minute.
 *
 * Peptix's first import config becomes the feed importer and its other
 * configs are switched off. Its platform is set to Custom API: the API Key
 * field shows for it, and a key saved under WooCommerce would turn the
 * config into a WooCommerce REST import.
 *
 * Aliases file three of Peptix's names that no compound alias matches:
 * "Tirz (GLP-2)", "Reta (GLP-3)" and "Tesamorlin" (sic). Labels are still
 * shown as Peptix wrote them (Product::VENDOR_LABEL_COMPOUNDS). An alias
 * whose compound has no compare page is skipped.
 *
 * The brand is left as it is: an inactive brand's products are not listed
 * until someone turns it on. down() restores the configs, the platform and
 * the aliases.
 */
return new class extends Migration
{
    private const BACKUP_KEY = 'peptix_usa_private_feed_2026_12_05_backup';

    private const SLUGS = ['peptix-usa-llc', 'peptix-usa', 'peptix'];

    private const FEED_URL = 'https://tkrvivuwntdhynezjzeh.supabase.co/functions/v1/partner-catalog';

    private const STORE_URL = 'https://peptixusa.com';

    private const CONFIG_COLUMNS = [
        'type', 'products_url', 'store_url', 'selectors', 'frequency',
        'auto_promote', 'enabled', 'next_run_at', 'last_error',
    ];

    /** Alias keyword => compare slug. */
    private const ALIASES = [
        'tirz (glp-2)' => 'tirzepatide',
        'reta (glp-3)' => 'retatrutide',
        'tesamorlin' => 'tesamorelin',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('brands') || ! Schema::hasTable('scraping_configs')) {
            return;
        }

        $brand = $this->brand();
        if (! $brand) {
            return;
        }

        $configs = ScrapingConfig::where('vendor_id', $brand->id)->orderBy('id')->get();
        $backup = [
            'originals' => $configs->mapWithKeys(fn (ScrapingConfig $c) => [
                $c->id => array_intersect_key($c->getRawOriginal(), array_flip(self::CONFIG_COLUMNS)),
            ])->all(),
            'created_config_id' => null,
            'settings' => null,
            'aliases' => [],
        ];

        $feed = $configs->first() ?? new ScrapingConfig(['vendor_id' => $brand->id]);
        $feed->fill([
            'vendor_name' => $brand->name,
            'type' => ScrapingConfig::TYPE_JSON_FEED,
            'products_url' => self::FEED_URL,
            'store_url' => self::STORE_URL,
            'selectors' => ['key_param' => 'key'],
            'enabled' => true,
            'frequency' => 'daily',
            'auto_promote' => true,
            'last_error' => null,
            'next_run_at' => now(),
        ])->save();
        if ($configs->isEmpty()) {
            $backup['created_config_id'] = $feed->id;
        }
        ScrapingConfig::where('vendor_id', $brand->id)->whereKeyNot($feed->id)->where('enabled', true)->update(['enabled' => false]);

        if (Schema::hasTable('vendor_settings')) {
            $settings = DB::table('vendor_settings')->where('brand_id', $brand->id)->first(['id', 'api_platform']);
            if ($settings && $settings->api_platform !== 'custom') {
                $backup['settings'] = ['id' => $settings->id, 'api_platform' => $settings->api_platform];
                DB::table('vendor_settings')->where('id', $settings->id)->update(['api_platform' => 'custom', 'updated_at' => now()]);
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

        foreach ($backup['originals'] ?? [] as $id => $original) {
            DB::table('scraping_configs')->where('id', (int) $id)->update($original);
        }
        if (! empty($backup['created_config_id'])) {
            DB::table('scraping_configs')->where('id', $backup['created_config_id'])->delete();
        }

        if (is_array($backup['settings'] ?? null) && Schema::hasTable('vendor_settings')) {
            DB::table('vendor_settings')->where('id', $backup['settings']['id'])->update([
                'api_platform' => $backup['settings']['api_platform'],
                'updated_at' => now(),
            ]);
        }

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

        DB::table('settings')->where('key', self::BACKUP_KEY)->delete();
    }

    /** Peptix's brand: by slug, else the only brand named Peptix. */
    private function brand(): ?object
    {
        foreach (self::SLUGS as $slug) {
            $brand = DB::table('brands')->where('slug', $slug)->first(['id', 'name']);
            if ($brand) {
                return $brand;
            }
        }

        $named = DB::table('brands')->where('name', 'like', 'Peptix%')->orderBy('id')->get(['id', 'name']);

        return $named->count() === 1 ? $named->first() : null;
    }
};
