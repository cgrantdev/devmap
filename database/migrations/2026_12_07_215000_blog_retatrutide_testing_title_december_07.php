<?php

use Database\Seeders\BlogRetatrutideTestingTitleDecember07Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Document-title / og:title shorten of the catalog blog
 * retatrutide-testing-coa-limits for the 7 Dec 2026 record
 * (Page Author slot 215000). This slot sorts before 220000
 * (USP <905> body) so that seeder's catalog column-drift check
 * sees the new seo_page_title and seo_og_title already in place.
 * The COA how-to refresh stays in slot 240000. The slug is
 * unchanged.
 *
 * Guard: only seo_page_title and seo_og_title are compared and
 * written. Before = the live/main 90-character title. blogs.title
 * (visible H1 and Article JSON-LD headline) is not written.
 * Content, read_time and FAQs are not checked, so a later body
 * edit does not block the title write. Each field skips
 * independently. A second migrate writes nothing. down() does
 * not restore the previous wording.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new BlogRetatrutideTestingTitleDecember07Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
