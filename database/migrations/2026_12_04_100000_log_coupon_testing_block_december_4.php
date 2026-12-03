<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEO changelog row for eb94305 (coupon page lab testing block shows
 * before any COA screenshots exist). Visible at /admin/seo/changelog.
 */
return new class extends Migration
{
    private const SHA = 'eb94305';

    private const DAY = '2026-12-04';

    private const TITLE = 'Coupon pages: the lab testing block shows whenever the vendor states testing';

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
            'summary' => 'The "{Vendor} lab testing and COAs" block from the mockup used to appear only once COA screenshots or testing notes were on file, so it was missing on almost every /coupon/ page. It now appears whenever the vendor states third-party lab testing or a COA with every batch, worded as the vendor\'s statement ("{Vendor} states that..."; "Peptidemap does not test products."). COA screenshots appear under it as they are uploaded. Titles, metas, H1s, intros, agency body copy, FAQs and schema are unchanged.',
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
