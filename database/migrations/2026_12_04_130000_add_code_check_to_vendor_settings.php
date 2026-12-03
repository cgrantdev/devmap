<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Code last verified" on /coupon/{slug} (agency spec, Dec 2026). The
 * agency or Julia records the day they applied the code at checkout and
 * saw the discount, and which code that was, so a changed code never
 * borrows an old check. The page shows it for 30 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('vendor_settings', 'code_verified_at')) {
            Schema::table('vendor_settings', function (Blueprint $table) {
                $table->date('code_verified_at')->nullable();
            });
        }
        if (! Schema::hasColumn('vendor_settings', 'code_verified_code')) {
            Schema::table('vendor_settings', function (Blueprint $table) {
                $table->string('code_verified_code', 64)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['code_verified_at', 'code_verified_code'] as $column) {
            if (Schema::hasColumn('vendor_settings', $column)) {
                Schema::table('vendor_settings', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
