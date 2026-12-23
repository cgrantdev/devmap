<?php

use Database\Seeders\EducationalFreshnessDecember18TgaSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Freshness update of two guides for the 18 Dec 2026 TGA laboratory-testing
 * advisory and The Guardian's 18 Dec 2026 report on New Zealand border
 * seizures and Medsafe warnings (the /testing-labs TGA note is Vue copy and
 * needs no migration).
 *
 * compounded-vs-ruo-peptides: one attributed paragraph on the 18 Dec 2026 TGA
 * laboratory findings and source 27 (not linked; the advisory names the
 * seller); read time stays 19 Min Read.
 * peptide-legality-fda-ruo-compounding: two dated bullets (TGA lab-testing
 * advisory and NZ/Medsafe border seizures) and sources 13a–13b; read time
 * stays 47 Min Read. FAQs, titles and SEO are unchanged.
 *
 * Each row is one row by LOWER(TRIM(slug)). Content whose sha256 is the main
 * d7d90d0b publisher render (after 2026_12_16_200000 and 2026_12_10_200000) is
 * passed to syncOnly for that guide. Content that already equals the current
 * render is left alone. Drift, a missing row, duplicate slugs or an admin
 * edit to another catalog-owned column log a guard-mismatch WARNING and are
 * not written; the other row is still checked on its own. A second migrate
 * writes nothing. down() does not restore the previous copy, matching
 * 2026_12_16_200000 and 2026_12_10_200000.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalFreshnessDecember18TgaSeeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
