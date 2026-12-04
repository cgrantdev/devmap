<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEO changelog row for 7b9ddb8 (the agency's coupon page follow-up fixes
 * of Dec 3 2026). Visible at /admin/seo/changelog.
 */
return new class extends Migration
{
    private const SHA = '7b9ddb8';

    private const DAY = '2026-12-05';

    private const TITLE = 'Coupon pages: exact "Prices checked", four fixed "More coupon codes" links, price table capped at 50 rows';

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
            'summary' => 'The agency\'s follow-up spec of Dec 3, on every /coupon/ page. (1) "Prices checked" is the newest of three records: the last catalog import (products.last_scraped_at, written on every product an import reads, even when no price changed), the last run of the vendor\'s own sync (vendor_settings.feed_last_synced_at), and a new check by hand (vendor_settings.prices_confirmed_at), set when the Peptidemap team clicks "Prices checked today" on the vendor\'s admin page, or when an admin or the vendor changes a listed price of a vendor with no import or sync. Created dates and updated_at are never used; with no record the date stays hidden. "Prices update automatically" still needs an import or sync in the last 30 days. The agency coupon editor now shows each page\'s date and where it comes from. Optima Supply shows Aug 24, 2026 because that was its last successful import: its site has blocked our importer since then, so its prices are stale and the date is right. BioCollex and Amino Club show no date: their prices are kept by hand and no check had been recorded. (2) "More peptide vendor coupon codes" shows four other vendors, the same four on every visit. Every vendor with a coupon page sits on a ring in a fixed shuffled order, and each page links the vendors 1, 2, 5 and 11 places on, so every coupon page is linked from exactly four others and no two pages share more than one link. Biggest discount first; "{percent}% off" and "See all vendor coupon codes" are unchanged. (3) The price table puts at most 50 rows in the page (8 visible, up to 42 behind the button), in the same order as before. A vendor with more than 50 products gets a "Show more prices" button and a "See all {n} {Vendor} prices" link to /brand/{slug}; the others keep "Show all {n} prices". "Where {CODE} saves the most" and the About catalog line still count every product. Titles, metas, H1s, intros, FAQs and schema are unchanged.',
            'category' => 'interlinks',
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
