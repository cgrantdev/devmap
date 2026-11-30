<?php

use Database\Seeders\EncyclopediaKlowNovember30Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * KLOW encyclopedia fill, 30 November 2026.
 *
 * Category klow-blend-ghk-cu-bpc-157-tb-500-kpv (id 113 on production)
 * is public and empty. The 5 October shell migration skipped the slug.
 * This attaches an empty unlinked or unpublished education post, or
 * creates one published post, and fills the 30 November QA text.
 *
 * A row that already holds article text is logged as drift and is not
 * published and not written. A slug owned by another category is logged
 * as slug_taken_elsewhere. One transaction, saveQuietly, sha256-pinned
 * payload. A second migrate writes nothing. down() restores nothing.
 * No other post or category is written. The featured image is the
 * existing /images/encyclopedia/klow-featured.png.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaKlowNovember30Seeder)->run();
    }

    public function down(): void
    {
        // Previous field values are not restored.
    }
};
