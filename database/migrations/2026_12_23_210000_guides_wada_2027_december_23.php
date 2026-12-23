<?php

use Database\Seeders\EducationalWada2027December23Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * 23 Dec 2026 WADA 2027 line on /guides/peptide-legality-fda-ruo-compounding:
 * adds one dated line (as of 23 December 2026) to the "WADA / sport
 * (briefly)" section on the WADA 2027 Prohibited List, which comes into
 * effect on 1 January 2027, plus source 15a. Read time stays 48 Min Read.
 *
 * The row is matched by LOWER(TRIM(slug)) and its content must hash to the
 * main daef3b08 render (legality af320380..c86b, 48 Min Read). A matching row
 * is column-drift checked and passed to syncOnly; a row already current is
 * left alone; drift or an admin edit logs a guard-mismatch WARNING and skips
 * the row. A second migrate writes nothing. down() does not restore the
 * previous copy. No title, FAQ, seo_schema or SEO title/description column
 * changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalWada2027December23Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
