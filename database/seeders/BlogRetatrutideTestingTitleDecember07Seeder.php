<?php

namespace Database\Seeders;

use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 7 Dec 2026 document-title / og:title shorten of the catalog blog
 * retatrutide-testing-coa-limits (Page Author slot 215000). This
 * slot sorts before 220000 (USP <905> body / FAQ / read_time) so
 * that seeder's column-drift check sees seo_page_title and
 * seo_og_title already matching the deployed catalog. The COA
 * how-to title/meta refresh stays in slot 240000. The slug is
 * unchanged.
 *
 * Before values are the live/main 90-character title and og:title
 * on 10116a37, which match the live HTML read on 7 Dec 2026
 * (09:03–09:06 Asia/Bangkok). The guard checks and writes only
 * seo_page_title and seo_og_title. blogs.title (the visible H1
 * and the Article JSON-LD headline, rendered from blogs.title at
 * request time), description, content, read_time, faqs and
 * seo_schema are not listed and are never read as a guard or
 * written, so 220000 and this seeder can land in either order
 * once this slot has already run, and a later body edit does not
 * block the title write. Comparison is key-order-insensitive via
 * GuardedFieldWriter::comparable(). Each field skips independently.
 * A row already on the new strings is logged "already current"
 * and not written. A second run writes nothing. down() does not
 * restore the previous wording.
 */
class BlogRetatrutideTestingTitleDecember07Seeder extends Seeder
{
    public const MIGRATION = '2026_12_07_215000';

    public const SLUG = 'retatrutide-testing-coa-limits';

    /**
     * Live/main document title and og:title (and the unchanged H1 /
     * blogs.title). Typographic apostrophe in "Victoria’s".
     */
    public const OLD_TITLE = 'Retatrutide Testing and COA Limits: Research-Use Labels, Buyer Tests, and Victoria’s Alert';

    public const NEW_TITLE = 'Retatrutide Testing: What a COA Can and Cannot Show';

    /**
     * Columns this seeder may write, with the live/main value and the
     * new value. title, description, content, read_time, faqs and
     * seo_schema are not listed and are never read as a guard or written.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const FIELDS = [
        'seo_page_title' => [self::OLD_TITLE, self::NEW_TITLE],
        'seo_og_title' => [self::OLD_TITLE, self::NEW_TITLE],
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
