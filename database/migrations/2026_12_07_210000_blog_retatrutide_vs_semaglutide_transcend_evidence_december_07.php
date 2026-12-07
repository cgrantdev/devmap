<?php

use Database\Seeders\EducationalRetatrutideSemaglutideDecember07Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Evidence-note update of the blog retatrutide-vs-semaglutide for the
 * 7 Dec 2026 record (Page Author slot 210000; 200000 is left for the
 * parallel China-export legality batch).
 *
 * Adds Lilly's company-reported TRANSCEND-T2D-2 figures by dose arm
 * (28 Oct 2026 release), the scoped Q1 2027 plan line, the registry
 * summary and a refreshed FDA-status FAQ answer. Read time 19 to 22.
 *
 * The row is matched by LOWER(TRIM(slug)). Content whose sha256 is the
 * live-state render (0bccc1c4) or the main render (b7d8521e) is passed to
 * syncOnly, and the matched state is logged. Content that already equals
 * the current render is left alone. Drift, a missing row, duplicate slugs
 * or an admin edit to another catalog-owned column log a guard-mismatch
 * WARNING and nothing is written. A second migrate writes nothing. down()
 * does not restore the previous copy, matching 2026_11_30_200000.
 * No encyclopedia row is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalRetatrutideSemaglutideDecember07Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
