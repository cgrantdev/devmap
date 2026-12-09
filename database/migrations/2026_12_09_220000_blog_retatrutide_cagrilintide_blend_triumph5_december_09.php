<?php

use Database\Seeders\EducationalBlendTriumph5December09Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Dated TRIUMPH-5 status update of the blog retatrutide-cagrilintide-blend
 * after Lilly's 7 Dec 2026 TRIUMPH-5 topline release (Page Author slot
 * 220000 on 9 Dec 2026; 200000 and 210000, #122 and #123, are merged
 * before it).
 *
 * Replaces the stale "HasResults was false" / "the checked record had no
 * results" / "invents no outcome percent" lines with a neutral dated note:
 * Lilly reported topline results on 7 December 2026 [company-reported];
 * not peer-reviewed; the ClinicalTrials.gov record had posted no results
 * when checked on 9 December 2026; TRIUMPH-5 compares retatrutide with
 * tirzepatide and does not test cagrilintide or any blend. One key point
 * and the "Is TRIUMPH-5 the blend trial?" FAQ answer change the same way.
 * No figures. Read time stays 6 Min Read. No title, h1, lede or SEO column
 * of the row changes.
 *
 * The row is matched by LOWER(TRIM(slug)). Content whose sha256 is the
 * served render read on 9 Dec 2026 (95bc357b, the same bytes as the main
 * render at 55eaf47c) is passed to syncOnly, and the matched state is
 * logged. Content that already equals the current render is left alone.
 * Drift, a missing row, duplicate slugs, an admin edit to another
 * catalog-owned column, or an edited key-point or FAQ list log a
 * guard-mismatch WARNING and nothing is written. A second migrate writes
 * nothing. down() does not restore the previous copy, matching
 * 2026_12_07_210000. No encyclopedia row is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalBlendTriumph5December09Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
