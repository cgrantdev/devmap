<?php

use App\Models\ScrapingConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Runs East Coast Tides' import again now. The run after
 * 2026_12_04_170100 likely used the first version of the page-photo rule,
 * which clears the image of a product whose page has no vial photo (their
 * Genetek bacteriostatic water, whose JSON-LD image is its own). Such a
 * product now keeps its JSON-LD image (RunJsonLdIngestJob::withPagePhoto),
 * and this run puts it back.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('brands') || ! Schema::hasTable('scraping_configs')) {
            return;
        }
        $brandId = DB::table('brands')->where('slug', 'east-coast-tides')->value('id');
        if (! $brandId) {
            return;
        }

        ScrapingConfig::where('vendor_id', $brandId)
            ->where('type', ScrapingConfig::TYPE_JSON_LD)
            ->update(['next_run_at' => now()]);
    }

    public function down(): void
    {
        // Nothing to undo: the next run time moves on by itself.
    }
};
