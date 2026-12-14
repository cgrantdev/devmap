<?php

use Database\Seeders\EncyclopediaEloralintideDecember14Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Eloralintide encyclopedia expansion, 14 December 2026.
 *
 * Replaces the listed body columns on the Eloralintide category post.
 * Sibling columns (including faqs) are drift guards and are not written.
 * human_use_* is not written. lastUpdated is not bumped. A second migrate
 * writes nothing. down() restores nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaEloralintideDecember14Seeder)->run();
    }

    public function down(): void
    {
        // Previous field values are not restored.
    }
};
