<?php

use Database\Seeders\EducationalEloratzpDecember14Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Publish the new blog eloratzp-eloralintide-plus-tirzepatide-what-is-published
 * (Gap Hunter brief A, 14 Dec 2026; Page Author slot 220000). Guarded: only a
 * missing row is published (syncOnly for this one slug); a row that already
 * equals the render logs "already current"; any other existing row logs a
 * guard-mismatch WARNING and nothing is written. down() removes only this slug.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EducationalEloratzpDecember14Seeder)->run();
    }

    public function down(): void
    {
        \App\Models\Blog::where('slug', EducationalEloratzpDecember14Seeder::SLUG)->delete();
    }
};
