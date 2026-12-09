<?php

use Database\Seeders\EncyclopediaDec9RefreshSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Encyclopedia regulatory refresh, 9 December 2026.
 *
 * Appends regulatory subsections and references at the end of those
 * columns on the retatrutide, survodutide, mazdutide, semaglutide,
 * tirzepatide, and BPC-157 category posts. Existing entries are not
 * edited. regulatory_important_note is not written.
 *
 * Guarded, all-or-nothing per slug: both columns must hold the live
 * 9 Dec 2026 value (or already the target), and regulatory_important_note
 * must be unchanged, otherwise the entry is logged as a WARNING and
 * nothing is written. lastUpdated is not bumped. A second migrate writes
 * nothing. down() restores nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaDec9RefreshSeeder)->run();
    }

    public function down(): void
    {
        // Previous field values are not restored.
    }
};
