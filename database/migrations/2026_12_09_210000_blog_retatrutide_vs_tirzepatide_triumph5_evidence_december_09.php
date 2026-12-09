<?php

use Database\Seeders\EducationalRetatrutideTirzepatideDecember09Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Evidence-note update of the blog retatrutide-vs-tirzepatide for Lilly's
 * 7 Dec 2026 TRIUMPH-5 topline release (Page Author slot 210000 on
 * 9 Dec 2026; 200000 is left for the parallel compounded-guide draft).
 *
 * Adds Lilly's company-reported TRIUMPH-5 figures by arm with their
 * limits, the refreshed registry line and Lilly source, one updated key
 * point and a refreshed TRIUMPH-5 FAQ answer. Read time 7 to 11.
 * No title, h1, lede or SEO column of the row changes.
 *
 * The row is matched by LOWER(TRIM(slug)). Content whose sha256 is the
 * served render read on 9 Dec 2026 (ab316710, the same bytes as the main
 * render at b79a934e) is passed to syncOnly, and the matched state is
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
        (new EducationalRetatrutideTirzepatideDecember09Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
