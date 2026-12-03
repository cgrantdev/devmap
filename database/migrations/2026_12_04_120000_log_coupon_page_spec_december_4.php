<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEO changelog row for 921fcd3 (coupon pages aligned with Advantage
 * Collective's Dec 2 coupon page spec). Visible at /admin/seo/changelog.
 */
return new class extends Migration
{
    private const SHA = '921fcd3';

    private const DAY = '2026-12-04';

    private const TITLE = 'Coupon pages: aligned with the agency\'s Dec 2 coupon page spec';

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
            'summary' => 'On every /coupon/ page: (1) the lab testing and COAs section shows only once at least one COA is uploaded, which undoes the earlier Dec 4 change; (2) every price row is in the page from the start, and rows past the first eight stay hidden until "Show all"; (3) "Prices checked" is the date of the vendor\'s last price import and is hidden for vendors whose prices are entered by hand; the line under the table says prices update automatically only after an import in the last 30 days; (4) the proof strip shows only the spec\'s cards: Peptidemap rating (approved Peptidemap reviews only), third-party lab tested, COA with every batch, 99%+ purity, and one shipping card ("Same-day shipping" when the vendor\'s shipping policy says so, otherwise "Ships to {countries}"); (5) "More peptide vendor coupon codes" lists four vendors and links to /deals ("See all vendor coupon codes"). Titles, metas, H1s, intros, About copy, FAQs and schema are unchanged.',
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
