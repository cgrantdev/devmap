<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEO changelog row for 30c67f3 (vendor submissions for coupon pages).
 * Visible at /admin/seo/changelog.
 */
return new class extends Migration
{
    private const SHA = '30c67f3';

    private const DAY = '2026-12-04';

    private const TITLE = 'Coupon pages: vendor-submitted sales, COAs and city, approved by Peptidemap';

    public function up(): void
    {
        $exists = DB::table('seo_changes')
            ->where('title', self::TITLE)
            ->where('happened_at', self::DAY)
            ->exists();
        if ($exists) {
            return;
        }

        DB::table('seo_changes')->insert([
            'happened_at' => self::DAY,
            'title' => self::TITLE,
            'summary' => 'From the agency\'s Dec 2 coupon page spec. Vendors can now send sales, COAs and their city and state/region from their dashboard; nothing shows on /coupon/ pages until the Peptidemap team approves it. Once approved: (1) a sale shows in the existing "Current {vendor} sale: ... until {date}" banner while it runs; (2) COAs show in the "{vendor} lab testing and COAs" section, which still appears only when a vendor has at least one COA; COAs can now be PDFs, shown with a picture of the first page or an "Open PDF" card; (3) with a city, the shipping card reads "Ships from {city}, {region} to {countries}" (same-day shippers) or "Based in {city}, {region}", and the default About block reads "Based in {city}, {region}, {country}". The Peptidemap team can also set city and region on the vendor\'s admin page. Titles, metas, H1s, intros, agency copy, FAQs and schema are unchanged.',
            'category' => 'content',
            'actor' => 'colin',
            'commit_sha' => self::SHA,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('seo_changes')
            ->where('happened_at', self::DAY)
            ->where('commit_sha', self::SHA)
            ->delete();
    }
};
