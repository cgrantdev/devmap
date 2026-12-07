<?php

use Database\Seeders\EducationalFreshnessDecember7Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Freshness update of one guide for the 7 Dec 2026 record.
 *
 * Slug: peptide-legality-fda-ruo-compounding. Adds the dated "China import and export
 * rules (1 December 2026)" section, one press-reported laboratory line in
 * the Australia section and sources 9a to 9d. Read time moves from 39 to
 * 42 Min Read. The FAQ is unchanged.
 *
 * The row is one row by LOWER(TRIM(slug)). Content whose sha256 is the
 * main 1487dc90 publisher render (the 2026_11_30_200000 target, equal to
 * the live content on 7 Dec 2026) is passed to syncOnly for this one
 * guide. Content that already equals the current render is left alone.
 * Drift, a missing row, duplicate slugs or an admin edit to another
 * catalog-owned column log a guard-mismatch WARNING and are not written.
 * A second migrate writes nothing. down() does not restore the previous
 * copy, matching 2026_11_30_200000.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalFreshnessDecember7Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
