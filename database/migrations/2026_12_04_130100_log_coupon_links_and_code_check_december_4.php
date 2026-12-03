<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEO changelog row for cf94ae9 (coupon page product links and "Code last
 * verified"). Visible at /admin/seo/changelog.
 */
return new class extends Migration
{
    private const SHA = 'cf94ae9';

    private const DAY = '2026-12-04';

    private const TITLE = 'Coupon pages: internal product links and "Code last verified"';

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
            'summary' => 'On every /coupon/ page: (1) product names in "Where {CODE} saves the most" and in the price table now link to the product\'s page on Peptidemap (/product/{vendor}/{product}/{id}) instead of the outbound /go/ link (which was nofollow sponsored, new tab); the "Shop {vendor}" button still goes to the store. (2) New "Code last verified" card, first in the proof strip, from the agency spec. The agency or an admin sets the date in Coupon SEO (vendor edit page, "Code last verified") after applying the code at checkout; the list has a "Code checked" column. The card shows for 30 days, and only while the code is the one that was checked. (3) With a current check, the default answer to "Is the {vendor} coupon code {CODE} legit?" says Peptidemap last confirmed it works at checkout on that date, instead of "Peptidemap does not test codes". Agency FAQs, titles, metas, H1s and schema are unchanged.',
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
