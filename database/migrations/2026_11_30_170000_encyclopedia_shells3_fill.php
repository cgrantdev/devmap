<?php

use Database\Seeders\EncyclopediaShells3November30Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Fill three blank encyclopedia shells, 30 November 2026.
 *
 * Slots already taken or reserved on this date: 100000 (Semax),
 * 110000 (semaglutide NAION), 150000 (KLOW), 160000 (GHK-Cu + KPV),
 * 200000 (guides), 210000 (retatrutide cost). 170000 is the next free
 * slot.
 *
 * BPC-157-TB-500 (category 403), Melanotan-I (578), and
 * CJC-1295-Ipamorelin (11). Each slug is its own transaction.
 * An empty or known-blank row is filled. An unlinked row is attached
 * first. Unknown article text is left unpublished. down() restores
 * nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaShells3November30Seeder)->run();
    }

    public function down(): void
    {
        // Previous field values are not restored.
    }
};
