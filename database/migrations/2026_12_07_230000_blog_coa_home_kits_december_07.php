<?php

use Database\Seeders\BlogCoaHomeKitsDecember07Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * 7 Dec 2026 update of /blog/how-to-verify-a-peptide-vendor-certificate-of-analysis.
 * Adds a literacy section on what home color-reaction kits can and
 * cannot show compared with HPLC and mass spectrometry, one matching
 * FAQ pair, and read time 9 to 11 Min Read.
 *
 * Slot 230000 is used because 200000, 210000 and 220000 are reserved
 * for sibling 7 Dec drafts on other rows. A separate draft (240000)
 * changes this row's title, H1 and meta fields, so this migration reads
 * and writes ONLY content, read_time, the FAQPage block inside
 * seo_schema and, when it still holds the previous five catalog pairs,
 * blogs.faqs. Title, H1, description, SEO, OG, tags, key points and the
 * other seo_schema blocks are neither checked nor written, so the two
 * migrations land in either order.
 *
 * The row is found by LOWER(TRIM(slug)). Content whose sha256 is the
 * 1487dc90 publisher render (the stored body on main) or the live
 * display body read on 7 Dec 2026 (FAQ heading already stripped) is
 * updated. Content that already equals the current render is left
 * alone. Drift in content, read_time or the FAQ columns, a missing
 * row or duplicate slugs logs a guard-mismatch WARNING and nothing is
 * written. A second migrate writes nothing. down() does not restore
 * the previous copy, matching 2026_11_30_200000.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new BlogCoaHomeKitsDecember07Seeder)->run();
    }

    public function down(): void
    {
        // The published row stays. Previous wording is not restored.
    }
};
