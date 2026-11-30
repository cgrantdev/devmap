<?php

use Database\Seeders\EncyclopediaSemaglutideNaionNovember30Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Semaglutide encyclopedia, 30 November 2026.
 *
 * Appends one "NAION safety reviews (Health Canada, 25 November 2026; EMA)"
 * subsection at the end of regulatory_subsections, and the Health Canada
 * RA-83010 and EMA PRAC references at the end of references, on the single
 * semaglutide category post.
 *
 * Guarded, all-or-nothing: both columns must hold the live 30 Nov 2026
 * value (or already the target), and regulatory_important_note must be
 * unchanged, otherwise the entry is logged as a WARNING and nothing is
 * written. featuredImage, seo title, and lastUpdated are not written.
 * A second migrate writes nothing. down() restores nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaSemaglutideNaionNovember30Seeder)->run();
    }

    public function down(): void
    {
        // Previous field values are not restored.
    }
};
