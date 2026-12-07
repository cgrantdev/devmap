<?php

use Database\Seeders\BlogRetatrutideTestingUsp905December07Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * 7 Dec 2026 freshness update of /blog/retatrutide-testing-coa-limits.
 * Adds a publisher-voice section on content uniformity and USP <905>
 * Uniformity of Dosage Units, plus a matching FAQ pair.
 *
 * Slot 220000 is used because 200000 and 210000 are reserved for
 * sibling 7 Dec drafts. This migration touches only this blog row.
 *
 * Each slug is one row by LOWER(TRIM(slug)). Content whose sha256 is
 * the 1487dc90 publisher render (the stored body on main, and the
 * inferred stored live body on 7 Dec 2026) or the live display body
 * (FAQ heading already stripped) is passed to syncOnly. Content that
 * already equals the current render is left alone. Drift, a missing
 * row, duplicate slugs, or an admin edit to another catalog-owned
 * column logs a guard-mismatch WARNING and is not written. A second
 * migrate writes nothing. down() does not restore the previous copy,
 * matching 2026_11_30_200000.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new BlogRetatrutideTestingUsp905December07Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
