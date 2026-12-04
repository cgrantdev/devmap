<?php

use App\Models\ScrapingConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * East Coast Tides, like Summit Research (2026_12_04_170000): their
 * JSON-LD gives every product one generic vial picture
 * (east-coast-tides-vial-product.png), so 11 of the 12 products on page 1
 * of their vendor page showed it. Each of their pages shows the product's
 * own vial under /product-vials/ (one per page, named after the product,
 * checked on all 35 pages on 4 Dec 2026). Their import now takes that
 * photo (selectors.image_pattern) and runs again now.
 *
 * Summit's import also runs again now: in its first run with photos, 4 of
 * its 26 pages (Kisspeptin, KPV 10mg, LL-37, MOTS-c) were skipped, likely
 * failed loads, so those products kept the share image until tomorrow.
 */
return new class extends Migration
{
    private const PATTERN = '~^/product-vials/~i';

    public function up(): void
    {
        foreach ($this->configs('east-coast-tides') as $config) {
            $selectors = is_array($config->selectors) ? $config->selectors : [];
            $config->selectors = ['image_pattern' => self::PATTERN] + $selectors;
            $config->next_run_at = now();
            $config->save();
        }
        foreach ($this->configs('summit-research') as $config) {
            $config->next_run_at = now();
            $config->save();
        }
    }

    public function down(): void
    {
        foreach ($this->configs('east-coast-tides') as $config) {
            $selectors = is_array($config->selectors) ? $config->selectors : [];
            unset($selectors['image_pattern']);
            $config->selectors = $selectors;
            $config->save();
        }
    }

    /** @return Collection<int, ScrapingConfig> */
    private function configs(string $slug): Collection
    {
        if (! Schema::hasTable('brands') || ! Schema::hasTable('scraping_configs')) {
            return collect();
        }
        $brandId = DB::table('brands')->where('slug', $slug)->value('id');
        if (! $brandId) {
            return collect();
        }

        return ScrapingConfig::where('vendor_id', $brandId)
            ->where('type', ScrapingConfig::TYPE_JSON_LD)
            ->get();
    }
};
