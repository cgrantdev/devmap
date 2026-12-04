<?php

use App\Models\ScrapingConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Summit Research's JSON-LD gives every product the same share image, so
 * all 26 of their products showed one site-wide picture (Colin, 4 Dec
 * 2026: "seems their products are just wallpapers?"). Their import now
 * takes each product's photo from its page (selectors.image_pattern; the
 * photos sit under /api/product-images/ or /product-images/) and runs
 * again now rather than tomorrow. A product whose image changes drops its
 * saved copy of the old one (Product::booted), so the photos show.
 */
return new class extends Migration
{
    private const PATTERN = '~^(?:/api)?/product-images/~i';

    public function up(): void
    {
        foreach ($this->configs() as $config) {
            $selectors = is_array($config->selectors) ? $config->selectors : [];
            $config->selectors = ['image_pattern' => self::PATTERN] + $selectors;
            $config->next_run_at = now();
            $config->save();
        }
    }

    public function down(): void
    {
        foreach ($this->configs() as $config) {
            $selectors = is_array($config->selectors) ? $config->selectors : [];
            unset($selectors['image_pattern']);
            $config->selectors = $selectors;
            $config->save();
        }
    }

    /** @return Collection<int, ScrapingConfig> */
    private function configs(): Collection
    {
        if (! Schema::hasTable('brands') || ! Schema::hasTable('scraping_configs')) {
            return collect();
        }
        $brandId = DB::table('brands')->where('slug', 'summit-research')->value('id');
        if (! $brandId) {
            return collect();
        }

        return ScrapingConfig::where('vendor_id', $brandId)
            ->where('type', ScrapingConfig::TYPE_JSON_LD)
            ->get();
    }
};
