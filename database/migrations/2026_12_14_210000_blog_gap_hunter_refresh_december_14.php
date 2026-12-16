<?php

use Database\Seeders\EducationalGapHunterDecember14Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Gap Hunter 14 Dec 2026 refresh of four catalog blogs (Page Author slot
 * 210000; 200000 is reserved for the sibling NDAA legality patch):
 * retatrutide-cagrilintide-blend (one rat study, animal-only),
 * selank-vs-semax (not studied together, rechecked), bpc-157-vs-tb-500-evidence
 * (Cartalax has no combination data) and eloralintide-tirzepatide-vs-retatrutide
 * (not studied together; AMPLIFY-1/-2 replace the stale "plans phase 3").
 *
 * Each row is matched by LOWER(TRIM(slug)) and its content must hash to the
 * main 1aa64105 render (the live served view matched it on 14 Dec 2026).
 * Matching rows are passed to syncOnly; rows already current are left
 * alone; drift or an admin edit logs a guard-mismatch WARNING and that row
 * is skipped. A second migrate writes nothing. down() does not restore the
 * previous copy. No encyclopedia row and no title or SEO column changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalGapHunterDecember14Seeder)->run();
    }

    public function down(): void
    {
        // The published rows stay. Previous wording is not restored.
    }
};
