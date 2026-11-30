<?php

use Database\Seeders\EncyclopediaSemaxFillNovember30Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Fills the Semax encyclopedia post for ProductCategory id 539.
 *
 * Writes only empty or known-blank fields. Attaches an unlinked or
 * unpublished Semax/semax row when one exists. Skips on drift. Stops
 * when the slug is linked to a different category. Idempotent.
 * One transaction, saveQuietly(), sha256-pinned payload. down() is a no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaSemaxFillNovember30Seeder)->run();
    }

    public function down(): void
    {
        // Previous field values are not restored.
    }
};
