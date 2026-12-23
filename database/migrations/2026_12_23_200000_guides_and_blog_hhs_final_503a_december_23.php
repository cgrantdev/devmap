<?php

use Database\Seeders\EducationalHhsFinal503aDecember23Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * 23 Dec 2026 freshness update for the HHS final 503A enforcement-discretion
 * policy notice (FR Doc. 2026-26219, filed 22 Dec 2026, scheduled for
 * publication 23 Dec 2026):
 *
 * - /guides/peptide-legality-fda-ruo-compounding: replaces "draft interim
 *   policy" / "Draft HHS policy; not finalized." wording, adds a short dated
 *   23 Dec 2026 update and source 14a, updates the October 2026 FAQ answer
 *   (markdown, catalog faq(), and stored FAQPage JSON-LD), and moves read time
 *   from 47 Min Read to 48 Min Read.
 * - /blog/bpc-157-vs-tb-500-evidence: updates the October 2026 HHS draft
 *   bullet to note the final policy notice and adds source 27. Read time stays
 *   20 Min Read. FAQ and FAQPage schema are unchanged.
 *
 * Each row is matched by LOWER(TRIM(slug)) and its content must hash to the
 * main 73835ff0 render (legality 648c665d..4053, bpc 75064f44..e675). Matching
 * rows are column-drift checked and passed to syncOnly; rows already current
 * are left alone; drift or an admin edit logs a guard-mismatch WARNING and
 * skips only that row. A second migrate writes nothing. down() does not
 * restore the previous copy. No title or SEO title/description column changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalHhsFinal503aDecember23Seeder)->run();
    }

    public function down(): void
    {
        // The published rows stay. Previous wording is not restored.
    }
};
