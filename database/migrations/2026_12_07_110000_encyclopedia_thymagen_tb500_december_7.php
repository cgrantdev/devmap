<?php

use Database\Seeders\EncyclopediaThymagenTb500December7Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Thymagen alias note and one TB-500 FAQ, 7 December 2026.
 *
 * Guarded, all-or-nothing per slug. The three existing TB-500 FAQs are
 * not edited. updated_at (lastUpdated) is not written.
 * A second migrate writes nothing. down() restores nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaThymagenTb500December7Seeder)->run();
    }

    public function down(): void
    {
        // Previous field values are not restored.
    }
};
