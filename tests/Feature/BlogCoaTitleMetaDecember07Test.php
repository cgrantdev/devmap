<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use Database\Seeders\BlogCoaTitleMetaDecember07Seeder as Dec07;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_12_07_240000 title, H1, meta and OG refresh of
 * /blog/how-to-verify-a-peptide-vendor-certificate-of-analysis.
 * The guard writes only those fields so it can land before or after
 * slot 230000, which edits content, read_time and the FAQ list.
 */
class BlogCoaTitleMetaDecember07Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_07_240000_blog_coa_title_meta_december_07.php';

    private const SLUG = 'how-to-verify-a-peptide-vendor-certificate-of-analysis';

    private const BODY = '<p>STORED-BODY-FOR-GUARD-SCOPE</p>';

    private const READ_TIME = '9 Min Read';

    private const LATER_READ_TIME = '11 Min Read';

    private const LATER_BODY = '<p>HOME-KITS-BODY</p>';

    /** @var list<array{level: string, message: string}> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e): void {
            $this->logged[] = ['level' => $e->level, 'message' => $e->message];
        });
    }

    public function test_migration_slot_is_240000_and_new_strings_have_the_pinned_lengths(): void
    {
        $files = glob(database_path('migrations/2026_12_07_24*.php')) ?: [];
        $this->assertSame([self::MIGRATION], array_map('basename', $files));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('BlogCoaTitleMetaDecember07Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_07_240000', Dec07::MIGRATION);
        $this->assertSame(self::SLUG, Dec07::SLUG);
        $this->assertSame(54, mb_strlen(Dec07::NEW_TITLE));
        $this->assertSame(143, mb_strlen(Dec07::NEW_META));
        $this->assertSame(54, mb_strlen(Dec07::OLD_TITLE));
        $this->assertSame(144, mb_strlen(Dec07::OLD_META));
        $this->assertSame(
            ['title', 'description', 'seo_page_title', 'seo_description', 'seo_og_title', 'seo_og_description'],
            array_keys(Dec07::FIELDS)
        );
    }

    public function test_main_and_live_seo_fields_are_updated_and_a_second_run_writes_nothing(): void
    {
        $this->plant();
        $id = $this->row()->id;
        $beforeBody = $this->row()->content;
        $beforeRead = $this->row()->read_time;
        $beforeFaqs = $this->row()->faqs;
        $beforeSchema = $this->row()->seo_schema;

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        foreach (array_keys(Dec07::FIELDS) as $field) {
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::SLUG.'.'.$field], $field);
        }
        $row = $this->row();
        $this->assertSame($id, $row->id);
        $this->assertSame(Dec07::NEW_TITLE, $row->title);
        $this->assertSame(Dec07::NEW_TITLE, $row->seo_page_title);
        $this->assertSame(Dec07::NEW_TITLE, $row->seo_og_title);
        $this->assertSame(Dec07::NEW_META, $row->description);
        $this->assertSame(Dec07::NEW_META, $row->seo_description);
        $this->assertSame(Dec07::NEW_META, $row->seo_og_description);
        $this->assertSame($beforeBody, $row->content);
        $this->assertSame($beforeRead, $row->read_time);
        $this->assertSame($beforeFaqs, $row->faqs);
        $this->assertSame($beforeSchema, $row->seo_schema);

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Dec07;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        foreach (array_keys(Dec07::FIELDS) as $field) {
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[self::SLUG.'.'.$field], $field);
        }
    }

    public function test_a_later_body_and_read_time_still_allow_the_seo_write(): void
    {
        $this->plant([
            'content' => self::LATER_BODY,
            'read_time' => self::LATER_READ_TIME,
            'faqs' => [
                ['question' => 'Q6?', 'answer' => 'A sixth FAQ from a sibling draft.'],
            ],
        ]);

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $row = $this->row();
        $this->assertSame(Dec07::NEW_TITLE, $row->title);
        $this->assertSame(Dec07::NEW_META, $row->description);
        $this->assertSame(self::LATER_BODY, $row->content);
        $this->assertSame(self::LATER_READ_TIME, $row->read_time);
        $this->assertSame('Q6?', $row->faqs[0]['question'] ?? null);
    }

    public function test_already_updated_seo_is_left_alone_when_the_body_is_still_old(): void
    {
        $this->plant($this->newSeo());

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $row = $this->row();
        $this->assertSame(Dec07::NEW_TITLE, $row->title);
        $this->assertSame(self::BODY, $row->content);
        $this->assertSame(self::READ_TIME, $row->read_time);
        foreach (array_keys(Dec07::FIELDS) as $field) {
            $this->assertSame(GuardedFieldWriter::ALREADY, $seeder->results[self::SLUG.'.'.$field], $field);
        }
    }

    public function test_a_drifted_title_is_skipped_and_other_fields_still_update(): void
    {
        $this->plant(['title' => 'An admin-edited title']);
        $beforeTitle = $this->row()->title;
        $beforeBody = $this->row()->content;

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[self::SLUG.'.title']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::SLUG.'.description']);
        $row = $this->row();
        $this->assertSame($beforeTitle, $row->title);
        $this->assertSame(Dec07::NEW_META, $row->description);
        $this->assertSame($beforeBody, $row->content);
    }

    public function test_a_missing_row_and_duplicate_slugs_write_nothing(): void
    {
        $this->plant();
        $row = (array) DB::table('blogs')->where('slug', self::SLUG)->first();
        unset($row['id']);
        $row['slug'] = self::SLUG.' ';
        DB::table('blogs')->insert($row);
        $before = DB::table('blogs')->orderBy('id')->get(['id', 'slug', 'title', 'content', 'read_time'])->toArray();

        $seeder = new Dec07;
        $seeder->run();

        $this->assertEquals($before, DB::table('blogs')->orderBy('id')->get(['id', 'slug', 'title', 'content', 'read_time'])->toArray());
        $this->assertTrue($this->hasLog('warning', 'duplicate slugs'));

        Blog::whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])->delete();
        $this->logged = [];
        (new Dec07)->run();
        $this->assertTrue($this->hasLog('warning', 'missing row'));
        $this->assertSame(0, Blog::whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])->count());
    }

    public function test_the_migration_class_is_idempotent_when_run_twice(): void
    {
        $this->plant();
        $migration = require database_path('migrations/'.self::MIGRATION);
        $migration->up();
        $this->assertSame(Dec07::NEW_TITLE, $this->row()->title);
        $this->assertSame(self::BODY, $this->row()->content);
        $after = $this->snapshot();
        $migration->up();
        $this->assertSame($after, $this->snapshot());
    }

    public function test_the_rendered_page_uses_the_new_title_and_meta_and_leaves_the_article_headline_to_title(): void
    {
        $this->plant();
        (new Dec07)->run();

        $page = $this->get('/blog/'.self::SLUG)->assertOk();
        $html = html_entity_decode($page->getContent(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString(Dec07::NEW_TITLE, $html);
        $this->assertStringContainsString(Dec07::NEW_META, $html);
        $this->assertStringNotContainsString(Dec07::OLD_TITLE, $html);
        $this->assertMatchesRegularExpression(
            '/"headline"\s*:\s*"'.preg_quote(Dec07::NEW_TITLE, '/').'"/',
            $html
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function plant(array $overrides = []): Blog
    {
        $payload = array_merge([
            'title' => Dec07::OLD_TITLE,
            'slug' => self::SLUG,
            'blog_type' => 'Guides',
            'description' => Dec07::OLD_META,
            'content' => self::BODY,
            'read_time' => self::READ_TIME,
            'status' => 'published',
            'author_name' => 'Peptidemap',
            'published_at' => '2026-04-06',
            'is_featured' => false,
            'seo_page_title' => Dec07::OLD_TITLE,
            'seo_description' => Dec07::OLD_META,
            'seo_og_title' => Dec07::OLD_TITLE,
            'seo_og_description' => Dec07::OLD_META,
            'seo_schema' => [
                ['@type' => 'FAQPage', 'mainEntity' => []],
            ],
            'faqs' => [
                ['question' => 'Does Peptidemap endorse Janoshik?', 'answer' => 'No.'],
            ],
        ], $overrides);

        if (! Schema::hasColumn('blogs', 'faqs')) {
            unset($payload['faqs']);
        }

        // RefreshDatabase already publishes this catalog slug (and may
        // have run 240000 against the new catalog strings). Reset the
        // existing row so the seeder sees the live/main "before" values.
        $existing = Blog::query()->whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])->first();
        if ($existing) {
            $existing->forceFill($payload)->save();

            return $existing->fresh();
        }

        return Blog::create($payload);
    }

    /** @return array<string, string> */
    private function newSeo(): array
    {
        return [
            'title' => Dec07::NEW_TITLE,
            'description' => Dec07::NEW_META,
            'seo_page_title' => Dec07::NEW_TITLE,
            'seo_description' => Dec07::NEW_META,
            'seo_og_title' => Dec07::NEW_TITLE,
            'seo_og_description' => Dec07::NEW_META,
        ];
    }

    private function row(): Blog
    {
        return Blog::where('slug', self::SLUG)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        return $this->row()->getAttributes();
    }

    /** @return list<string> */
    private function warnings(): array
    {
        return array_values(array_filter(
            array_column($this->logged, 'message'),
            fn (string $message) => str_contains($message, GuardedFieldWriter::MISMATCH)
                || str_contains($message, 'nothing written')
        ));
    }

    private function hasLog(string $level, string $needle): bool
    {
        foreach ($this->logged as $entry) {
            if ($entry['level'] === $level && str_contains($entry['message'], $needle)) {
                return true;
            }
        }

        return false;
    }
}
