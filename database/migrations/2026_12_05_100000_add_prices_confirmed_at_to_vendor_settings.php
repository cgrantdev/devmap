<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Prices checked" on /coupon/{slug} for vendors whose prices are kept by
 * hand (agency spec, Dec 3 2026). Set when an admin clicks "Prices checked
 * today" on the vendor's admin page, or when an admin or the vendor changes
 * a listed price of a vendor with no import or sync record. See
 * App\Support\PriceCheck. Nothing to fill in: no hand check was recorded
 * before this.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('vendor_settings', 'prices_confirmed_at')) {
            Schema::table('vendor_settings', function (Blueprint $table) {
                $table->timestamp('prices_confirmed_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vendor_settings', 'prices_confirmed_at')) {
            Schema::table('vendor_settings', function (Blueprint $table) {
                $table->dropColumn('prices_confirmed_at');
            });
        }
    }
};
