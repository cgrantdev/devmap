<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEO changelog row for 4d0cce8 (compare pages date prices by the last
 * price import, not by the last time a product row was saved). Visible at
 * /admin/seo/changelog.
 */
return new class extends Migration
{
    private const SHA = '4d0cce8';

    private const DAY = '2026-12-04';

    private const TITLE = 'Compare pages: "Prices checked" is the date of the last price import';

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
            'summary' => 'The price check time on compare pages now comes from the last price import (a catalog scrape or feed import, or the vendor\'s own sync run), the same rule as the coupon pages. Before, it also counted any save of a product row, and the hourly image mirror and category fixes save rows without reading prices, so the hub could say "Prices checked 9 minutes ago" when no price had been read. Where the date shows: the "Prices checked" pill on /compare; on /compare/retatrutide, the summary footnote, the per-mg table footer, and the answer to "How current are the retatrutide prices on this page?" (on the page and in the FAQPage schema). Times can read older than before. If no listing has an import date, the date is left out: the pill hides, the footnotes drop "Prices last checked", and that FAQ answer drops its sentence about the check time instead of saying "not yet recorded". Titles, metas, H1s, intros and the other FAQs are unchanged; other compare pages show no check time.',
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
