<?php

use Database\Seeders\BlogCoaTitleMetaDecember07Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Title, H1, meta and OG refresh of the catalog blog
 * how-to-verify-a-peptide-vendor-certificate-of-analysis for the
 * 7 Dec 2026 record (Page Author slot 240000; 200000–230000 are
 * reserved for sibling 7 Dec drafts; the retatrutide-testing
 * document-title shorten is slot 215000). The slug is unchanged.
 *
 * Guard: only title, description, seo_page_title, seo_description,
 * seo_og_title and seo_og_description are compared and written.
 * Before values are the main 10116a37 / 1487dc90 catalog strings,
 * which match the live page read on 7 Dec 2026. Content, read_time
 * and FAQs are not checked, so this lands in either order with slot
 * 230000 (home-kits). Each field skips independently. A second
 * migrate writes nothing. down() does not restore the previous
 * wording.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new BlogCoaTitleMetaDecember07Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
