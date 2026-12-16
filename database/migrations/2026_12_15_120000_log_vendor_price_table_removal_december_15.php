<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEO changelog row for 6921ff6 (PR #131): the vendor page price table
 * came off, as Advantage Collective asked on Dec 8 2026. Visible at
 * /admin/seo/changelog.
 */
return new class extends Migration
{
    private const SHA = '6921ff6';

    private const DAY = '2026-12-15';

    private const TITLE = 'Vendor pages: price table removed at the agency\'s request';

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
            'summary' => 'On every /brand/{slug} page the prices section (vendor page spec of Dec 7, section 3) is gone. Jake (Advantage Collective) wrote on Dec 8 that it could come down, because the product catalog already shows the prices. Removed: the "{Vendor} prices ..." H2 and its table (single-vial listings with price, price with code, per mg, latest lab test and a price-rank link to /compare/{slug}), the "Show more prices" button, the "See all {n} {Vendor} listings" link and the footnote. Unchanged: the product grid and its order, the trust line with its "Prices checked" date, similar vendors, reputation, titles, metas, H1s, intros, FAQs and schema. Of the 95 vendor pages, 87 had a table (2,530 rows); none showed a lab report in it. Vendor lab reports still show on /coupon/{slug}.',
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
