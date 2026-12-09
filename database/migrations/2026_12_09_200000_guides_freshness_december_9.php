<?php

use Database\Seeders\EducationalFreshnessDecember9Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Freshness update of one guide for the 9 Dec 2026 record.
 *
 * Slug: compounded-vs-ruo-peptides. Adds the dated "FDA on retatrutide in
 * compounding and research-labelled products: as of 9 December 2026"
 * section and sources 23 to 25. Read time moves from 17 to 18 Min Read.
 * The FAQ is unchanged.
 *
 * The row is one row by LOWER(TRIM(slug)). Content whose sha256 is the
 * main b79a934e publisher render (the 2026_11_30_200000 target, equal to
 * the live content on 9 Dec 2026) is passed to syncOnly for this one
 * guide. Content that already equals the current render is left alone.
 * Drift, a missing row, duplicate slugs or an admin edit to another
 * catalog-owned column log a guard-mismatch WARNING and are not written.
 * A second migrate writes nothing. down() does not restore the previous
 * copy, matching 2026_12_07_200000.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalFreshnessDecember9Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
