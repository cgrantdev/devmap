<?php

use Database\Seeders\EducationalFreshnessDecember10Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Freshness update of two guides for the ABC News reports of 9 Dec 2026.
 *
 * compounded-vs-ruo-peptides: two attributed sentences and source 26; read
 * time moves from 18 to 19 Min Read. peptide-legality-fda-ruo-compounding:
 * a dated bullet with the CBP seizure figures ABC reported and source 10a;
 * read time stays 42 Min Read. FAQs, titles and SEO are unchanged.
 *
 * Each row is one row by LOWER(TRIM(slug)). Content whose sha256 is the main
 * b6732fb2 publisher render (equal to the live content on 10 Dec 2026) is
 * passed to syncOnly for that guide. Content that already equals the current
 * render is left alone. Drift, a missing row, duplicate slugs or an admin
 * edit to another catalog-owned column log a guard-mismatch WARNING and are
 * not written; the other row is still checked on its own. A second migrate
 * writes nothing. down() does not restore the previous copy, matching
 * 2026_12_09_200000.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalFreshnessDecember10Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
