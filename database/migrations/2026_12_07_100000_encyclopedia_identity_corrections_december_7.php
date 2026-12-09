<?php

use Database\Seeders\EncyclopediaIdentityCorrectionsDecember7Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Encyclopedia identity corrections, 7 December 2026.
 *
 * Bronchogen, Chonluten, Livagen, PTD-DBM, Vesugen, and Cartalax.
 * Guarded, all-or-nothing per slug. updated_at (lastUpdated) is not written.
 * A second migrate writes nothing. down() restores nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaIdentityCorrectionsDecember7Seeder)->run();
    }

    public function down(): void
    {
        // Previous field values are not restored.
    }
};
