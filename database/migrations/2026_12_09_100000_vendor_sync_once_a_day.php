<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each vendor is synced at most once in 24 hours (Colin, Dec 9 2026:
 * "make sure 100% that the API call is once a day, for everyone").
 *
 * - vendor_sync_slots: one row per vendor ("brand:{id}"), the last time
 *   any importer fetched it and which one. App\Support\VendorSyncLimit
 *   claims it before every fetch.
 * - scraping_configs set to hourly (or nothing) are set to daily, the
 *   rule ScrapingConfig::calculateNextRunAt now follows anyway.
 *
 * Safe to run again. down() drops the table; frequencies stay daily.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vendor_sync_slots')) {
            Schema::create('vendor_sync_slots', function (Blueprint $table) {
                $table->id();
                $table->string('vendor_key', 64)->unique();
                $table->timestamp('synced_at')->nullable();
                $table->string('synced_by', 120)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('scraping_configs') && Schema::hasColumn('scraping_configs', 'frequency')) {
            DB::table('scraping_configs')
                ->where(fn ($q) => $q->whereNull('frequency')->orWhereNotIn('frequency', ['daily', 'weekly']))
                ->update(['frequency' => 'daily']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_sync_slots');
    }
};
