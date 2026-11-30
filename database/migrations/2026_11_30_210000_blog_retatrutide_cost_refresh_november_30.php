<?php

use Database\Seeders\BlogRetatrutideCostNovember30Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Price refresh of the blog-editor post retatrutide-cost-price-per-mg
 * for the 30 Nov 2026 record (Page Author slot 210000; 200000 is left for
 * the parallel 30 Nov guide freshness batch).
 *
 * Table rows re-read from /compare/retatrutide on 30 Nov 2026, with 15mg,
 * 40mg and 100mg rows added; twelve FAQs (eight per vial size) written to
 * the body, blogs.faqs and the FAQPage block of seo_schema; read time
 * 7 to 10. Title, slug, meta and OG fields are unchanged.
 *
 * Guard: content sha256 of the live 30 Nov content plus a column-drift
 * check (title, SEO fields, tags, image, faqs, read time, updated_at and
 * the rest). Drift, a missing row or duplicate slugs log a guard-mismatch
 * WARNING and nothing is written. A second migrate writes nothing. down()
 * does not restore the previous copy, matching 2026_11_23_200000.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new BlogRetatrutideCostNovember30Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
