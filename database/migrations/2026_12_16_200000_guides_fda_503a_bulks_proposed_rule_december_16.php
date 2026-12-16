<?php

use Database\Seeders\EducationalFreshnessDecember16BulksSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Freshness update of the legality guide for FDA's 15 Dec 2026 proposed rule
 * on the 503A Bulks List (91 FR 82916): a dated section with a status table,
 * short-version item 6 narrowed to BPC-157 and TB-500, the "Pending vs in
 * force" table and sources 12a to 12c; read time moves from 44 to 47 Min
 * Read. FAQ, title and SEO are unchanged.
 *
 * The row is one row by LOWER(TRIM(slug)). Content whose sha256 is the
 * publisher render after 2026_12_14_200000 with the QA fixes (8537ff05..452f) is passed to
 * syncOnly. Content that already equals the current render is left alone.
 * Drift, a missing row, duplicate slugs or an admin edit to another
 * catalog-owned column log a guard-mismatch WARNING and are not written. A
 * second migrate writes nothing. down() does not restore the previous copy,
 * matching 2026_12_14_200000.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalFreshnessDecember16BulksSeeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
