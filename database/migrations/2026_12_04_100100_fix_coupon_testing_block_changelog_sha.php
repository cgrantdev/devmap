<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The 2026_12_04_100000 changelog row names eb94305, the pre-rebase hash
 * of the coupon testing block commit. On main it is bf7b8a6.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('seo_changes')
            ->where('happened_at', '2026-12-04')
            ->where('commit_sha', 'eb94305')
            ->update(['commit_sha' => 'bf7b8a6', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('seo_changes')
            ->where('happened_at', '2026-12-04')
            ->where('commit_sha', 'bf7b8a6')
            ->update(['commit_sha' => 'eb94305', 'updated_at' => now()]);
    }
};
