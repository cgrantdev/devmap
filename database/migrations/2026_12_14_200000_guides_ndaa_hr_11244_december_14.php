<?php

use Database\Seeders\EducationalFreshnessDecember14NdaaSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Freshness update of the legality guide for the second House FY2027 NDAA
 * bill, H.R. 11244: one dated bullet in the military section and sources
 * 11a to 11d; read time moves from 42 to 43 Min Read. FAQ, title and SEO are
 * unchanged.
 *
 * The row is one row by LOWER(TRIM(slug)). Content whose sha256 is the main
 * 1aa64105 publisher render (equal to the live content on 14 Dec 2026) is
 * passed to syncOnly. Content that already equals the current render is left
 * alone. Drift, a missing row, duplicate slugs or an admin edit to another
 * catalog-owned column log a guard-mismatch WARNING and are not written. A
 * second migrate writes nothing. down() does not restore the previous copy,
 * matching 2026_12_10_200000.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalFreshnessDecember14NdaaSeeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
