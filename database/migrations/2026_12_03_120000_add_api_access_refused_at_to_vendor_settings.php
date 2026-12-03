<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When an applicant ticks "refuse API access" on /become-a-vendor,
 * BecomeVendorController used to append "[Refused API access — manual
 * updates only]" to vendor_settings.description so staff saw it in
 * /admin/applicants. description is the public storefront copy, so the
 * note showed on /brand/{slug} and /coupon/{slug} (the agency's Oct 2026
 * audit found about 12). This column holds the refusal privately: set at
 * signup, shown on /admin/applicants and the admin vendor edit page,
 * hidden from every serialization (VendorSetting::SECRET_COLUMNS).
 *
 * 2026_12_03_120100 moves the existing notes into it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vendor_settings') || Schema::hasColumn('vendor_settings', 'api_access_refused_at')) {
            return;
        }

        Schema::table('vendor_settings', function (Blueprint $table) {
            $table->timestamp('api_access_refused_at')->nullable()->after('api_key');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('vendor_settings', 'api_access_refused_at')) {
            return;
        }

        Schema::table('vendor_settings', function (Blueprint $table) {
            $table->dropColumn('api_access_refused_at');
        });
    }
};
