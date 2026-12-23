<?php

use Database\Seeders\EducationalGlemwayBlogsDecember18Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * 18 Dec 2026 update of two catalog blogs for the FDA approval of Glemway
 * (semaglutide and cagrilintide) on 17 December 2026, which Novo Nordisk's
 * release of the same date says was developed under the name CagriSema
 * (slot 210000; 200000 is the sibling TGA/NZ guides patch):
 * cagrisema-vs-tirzepatide (body, key point 5, FAQ answer and JSON-LD,
 * sources 17-18; read time 12 -> 13 Min Read) and
 * cagrilintide-vs-eloralintide (approval-status paragraph, sources 11-12;
 * read time stays 7 Min Read).
 *
 * Each row is matched by LOWER(TRIM(slug)) and its content must hash to the
 * main d7d90d0b render (the live served view matched it on 18 Dec 2026
 * after the request-time FAQ strip). Matching rows are passed to syncOnly;
 * rows already current are left alone; drift or an admin edit logs a
 * guard-mismatch WARNING and that row is skipped. A second migrate writes
 * nothing. down() does not restore the previous copy, matching
 * 2026_12_14_210000. No title or SEO column changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalGlemwayBlogsDecember18Seeder)->run();
    }

    public function down(): void
    {
        // The published rows stay. Previous wording is not restored.
    }
};
