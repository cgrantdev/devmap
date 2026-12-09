<?php

namespace Database\Seeders;

use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 7 Dec 2026 title, H1, meta and OG refresh of the catalog blog
 * how-to-verify-a-peptide-vendor-certificate-of-analysis (Page Author
 * slot 240000). 200000–230000 are reserved for sibling 7 Dec drafts
 * (the retatrutide-testing document-title shorten is slot 215000).
 * Slot 230000 (home-kits) edits only this row's content, read_time and
 * FAQ, so this seeder checks and writes only title, description, and
 * the SEO/OG title and description columns. The two land in either
 * order. The slug is unchanged.
 *
 * Before values are the catalog strings on main 10116a37 (and
 * 1487dc90), which match the live HTML read on 7 Dec 2026 (09:03
 * Asia/Bangkok). Comparison is key-order-insensitive via
 * GuardedFieldWriter::comparable(). Each field skips independently.
 * A row already on the new strings is logged "already current" and
 * not written. A second run writes nothing. down() does not restore
 * the previous wording.
 *
 * Stored seo_schema is only the FAQPage block (no headline). The
 * rendered Article JSON-LD headline comes from blogs.title at request
 * time, so this seeder does not touch seo_schema.
 */
class BlogCoaTitleMetaDecember07Seeder extends Seeder
{
    public const MIGRATION = '2026_12_07_240000';

    public const SLUG = 'how-to-verify-a-peptide-vendor-certificate-of-analysis';

    public const OLD_TITLE = 'How to Verify a Peptide Vendor Certificate of Analysis';

    public const NEW_TITLE = 'How to Read a Peptide Vendor\'s Certificate of Analysis';

    public const OLD_META = 'How to read a peptide COA, spot shared-lot reuse, verify a report on the lab site, and understand what purity paperwork does and does not prove.';

    public const NEW_META = 'How to read a peptide COA, spot shared-lot reuse, check a report on the lab site, and understand what purity paperwork does and does not prove.';

    /**
     * Columns this seeder may write, with the live/main value and the
     * new value. Content, read_time, faqs and seo_schema are not listed
     * and are never read as a guard or written.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const FIELDS = [
        'title' => [self::OLD_TITLE, self::NEW_TITLE],
        'description' => [self::OLD_META, self::NEW_META],
        'seo_page_title' => [self::OLD_TITLE, self::NEW_TITLE],
        'seo_description' => [self::OLD_META, self::NEW_META],
        'seo_og_title' => [self::OLD_TITLE, self::NEW_TITLE],
        'seo_og_description' => [self::OLD_META, self::NEW_META],
    ];

    /** @var array<string, string> */
    public array $results = [];

    /** @var list<string> */
    public array $lines = [];

    public function run(): void
    {
        $this->results = [];
        $this->lines = [];
        $writer = new GuardedFieldWriter(self::MIGRATION, $this->command);

        $rows = Blog::query()
            ->whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])
            ->orderBy('id')
            ->get();
        if ($rows->count() !== 1) {
            $writer->skip(self::SLUG, 'seo', $rows->count() === 0 ? 'missing row' : 'duplicate slugs');
            $this->results = $writer->results;
            $this->lines = $writer->lines;

            return;
        }

        /** @var Blog $row */
        $row = $rows->first();
        if ((string) $row->slug !== self::SLUG) {
            $writer->skip(self::SLUG, 'seo', 'slug form');
            $this->results = $writer->results;
            $this->lines = $writer->lines;

            return;
        }

        DB::transaction(function () use ($row, $writer): void {
            $updated = false;
            foreach (self::FIELDS as $column => [$old, $new]) {
                $status = $writer->apply($row, self::SLUG, $column, $new, [$old], $column);
                if ($status === GuardedFieldWriter::UPDATED) {
                    $updated = true;
                }
            }
            if ($updated) {
                $row->save();
            }
        });

        $this->results = $writer->results;
        $this->lines = $writer->lines;
    }
}
