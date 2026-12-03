<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEO changelog rows for 05b7470 (coupon pages built from the agency's
 * BioCollex mockup). Visible at /admin/seo/changelog.
 */
return new class extends Migration
{
    private const SHA = '05b7470';

    private const DAY = '2026-12-03';

    private const ROWS = [
        [
            'title' => 'Coupon pages: the mockup\'s "Needs Colin" blocks are live on every /coupon/ page',
            'summary' => 'Each /coupon/{slug} page now shows: a sale banner while a coupon boost or storefront promotion runs; up to eight vendor facts, each naming its source (rating, approved claims, vendor-stated USPs, shipping); "Where {CODE} saves the most" plus every price with the code applied, linking out through /go; vendor-supplied COA screenshots (uploaded on the vendor\'s admin page, Policies tab); and eight other vendors\' codes. Without agency body copy, the About block now lists founded, ships to, payment, returns and catalog, with links to the vendor\'s two biggest compare pages. Titles, metas, H1s, intros, agency body copy, FAQ text and schema are unchanged.',
            'category' => 'content',
        ],
        [
            'title' => 'Coupon pages: FAQ heading is "{Vendor} coupon code FAQs" and answers are collapsible',
            'summary' => 'As in the mockup, the FAQ heading (H2) reads "{Vendor} coupon code FAQs" instead of "Frequently asked questions", and each question opens and closes, with the first one open. Questions stay H3s, every answer stays in the page HTML, and the FAQPage JSON-LD is unchanged.',
            'category' => 'content',
        ],
    ];

    public function up(): void
    {
        foreach (self::ROWS as $row) {
            $exists = DB::table('seo_changes')
                ->where('title', $row['title'])
                ->where('happened_at', self::DAY)
                ->exists();
            if ($exists) {
                continue;
            }
            DB::table('seo_changes')->insert($row + [
                'happened_at' => self::DAY,
                'actor' => 'colin',
                'commit_sha' => self::SHA,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('seo_changes')
            ->where('happened_at', self::DAY)
            ->where('commit_sha', self::SHA)
            ->delete();
    }
};
