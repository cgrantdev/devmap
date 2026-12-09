<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use Database\Seeders\BlogRetatrutideTestingTitleDecember07Seeder as Dec07;
use Database\Seeders\BlogRetatrutideTestingUsp905December07Seeder as Usp905;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_12_07_215000 document-title / og:title shorten of
 * /blog/retatrutide-testing-coa-limits. The guard writes only
 * seo_page_title and seo_og_title so the visible H1 and the
 * Article JSON-LD headline (blogs.title) stay on the longer form,
 * and so slot 220000 (USP <905> body, FAQ and read_time) can still
 * land: 215000 sorts first, and the row already holds the new SEO
 * titles when 220000's catalog column-drift check runs.
 */
class BlogRetatrutideTestingTitleDecember07Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_07_215000_blog_retatrutide_testing_title_december_07.php';

    private const USP_MIGRATION = '2026_12_07_220000_blog_retatrutide_testing_usp905_december_07.php';

    private const SLUG = 'retatrutide-testing-coa-limits';

    private const BODY = '<p>STORED-BODY-FOR-GUARD-SCOPE</p>';

    private const READ_TIME = '7 Min Read';

    private const LATER_READ_TIME = '10 Min Read';

    private const LATER_BODY = '<p>USP-905-BODY</p>';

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

    public function test_migration_slot_is_215000_and_new_strings_have_the_pinned_lengths(): void
    {
        $files = glob(database_path('migrations/2026_12_07_215000*.php')) ?: [];
        $this->assertSame([self::MIGRATION], array_map('basename', $files));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('BlogRetatrutideTestingTitleDecember07Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_07_215000', Dec07::MIGRATION);
        $this->assertSame(self::SLUG, Dec07::SLUG);
        $this->assertSame(90, mb_strlen(Dec07::OLD_TITLE));
        $this->assertSame(51, mb_strlen(Dec07::NEW_TITLE));
        $this->assertSame(
            ['seo_page_title', 'seo_og_title'],
            array_keys(Dec07::FIELDS)
        );
        $this->assertSame(Dec07::OLD_TITLE, Dec07::FIELDS['seo_page_title'][0]);
        $this->assertSame(Dec07::NEW_TITLE, Dec07::FIELDS['seo_page_title'][1]);
    }

    public function test_main_and_live_seo_titles_are_updated_and_the_h1_and_body_stay_put(): void
    {
        $this->plant();
        $id = $this->row()->id;
        $beforeTitle = $this->row()->title;
        $beforeBody = $this->row()->content;
        $beforeRead = $this->row()->read_time;
        $beforeFaqs = $this->row()->faqs;
        $beforeSchema = $this->row()->seo_schema;
        $beforeDescription = $this->row()->description;

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        foreach (array_keys(Dec07::FIELDS) as $field) {
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::SLUG.'.'.$field], $field);
        }
        $row = $this->row();
        $this->assertSame($id, $row->id);
        $this->assertSame(Dec07::OLD_TITLE, $row->title);
        $this->assertSame($beforeTitle, $row->title);
        $this->assertSame(Dec07::NEW_TITLE, $row->seo_page_title);
        $this->assertSame(Dec07::NEW_TITLE, $row->seo_og_title);
        $this->assertSame($beforeDescription, $row->description);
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
        $this->assertSame(Dec07::OLD_TITLE, $row->title);
        $this->assertSame(Dec07::NEW_TITLE, $row->seo_page_title);
        $this->assertSame(Dec07::NEW_TITLE, $row->seo_og_title);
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
        $this->assertSame(Dec07::OLD_TITLE, $row->title);
        $this->assertSame(Dec07::NEW_TITLE, $row->seo_page_title);
        $this->assertSame(self::BODY, $row->content);
        $this->assertSame(self::READ_TIME, $row->read_time);
        foreach (array_keys(Dec07::FIELDS) as $field) {
            $this->assertSame(GuardedFieldWriter::ALREADY, $seeder->results[self::SLUG.'.'.$field], $field);
        }
    }

    public function test_a_drifted_seo_page_title_is_skipped_and_og_title_still_updates(): void
    {
        $this->plant(['seo_page_title' => 'An admin-edited title']);
        $beforeSeoTitle = $this->row()->seo_page_title;
        $beforeTitle = $this->row()->title;
        $beforeBody = $this->row()->content;

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[self::SLUG.'.seo_page_title']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::SLUG.'.seo_og_title']);
        $row = $this->row();
        $this->assertSame($beforeSeoTitle, $row->seo_page_title);
        $this->assertSame(Dec07::NEW_TITLE, $row->seo_og_title);
        $this->assertSame($beforeTitle, $row->title);
        $this->assertSame($beforeBody, $row->content);
    }

    public function test_a_missing_row_and_duplicate_slugs_write_nothing(): void
    {
        $this->plant();
        $row = (array) DB::table('blogs')->where('slug', self::SLUG)->first();
        unset($row['id']);
        $row['slug'] = self::SLUG.' ';
        DB::table('blogs')->insert($row);
        $before = DB::table('blogs')->orderBy('id')->get(['id', 'slug', 'title', 'seo_page_title', 'seo_og_title', 'content', 'read_time'])->toArray();

        $seeder = new Dec07;
        $seeder->run();

        $this->assertEquals($before, DB::table('blogs')->orderBy('id')->get(['id', 'slug', 'title', 'seo_page_title', 'seo_og_title', 'content', 'read_time'])->toArray());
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
        $this->assertSame(Dec07::NEW_TITLE, $this->row()->seo_page_title);
        $this->assertSame(Dec07::NEW_TITLE, $this->row()->seo_og_title);
        $this->assertSame(Dec07::OLD_TITLE, $this->row()->title);
        $this->assertSame(self::BODY, $this->row()->content);
        $after = $this->snapshot();
        $migration->up();
        $this->assertSame($after, $this->snapshot());
    }

    public function test_the_rendered_page_uses_the_new_title_and_keeps_the_h1_and_article_headline(): void
    {
        $this->plant();
        (new Dec07)->run();

        $page = $this->get('/blog/'.self::SLUG)->assertOk();
        $raw = $page->getContent();
        $html = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertMatchesRegularExpression(
            '/<title>\s*'.preg_quote(Dec07::NEW_TITLE, '/').'\s*<\/title>/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/property="og:title"\s+content="'.preg_quote(Dec07::NEW_TITLE, '/').'"/',
            $html
        );
        $this->assertStringContainsString(Dec07::OLD_TITLE, $html);
        preg_match_all('#<script type="application/ld\+json">\s*(.*?)\s*</script>#s', $raw, $blocks);
        $articleHeadlines = [];
        foreach ($blocks[1] as $json) {
            $decoded = json_decode($json, true);
            if (is_array($decoded) && ($decoded['@type'] ?? '') === 'Article') {
                $articleHeadlines[] = $decoded['headline'] ?? null;
            }
        }
        $this->assertSame([Dec07::OLD_TITLE], $articleHeadlines);
        $this->assertSame(Dec07::OLD_TITLE, $this->row()->title);
        $this->assertStringContainsString($this->catalogEntry()['lede'], $html);
        $this->assertStringNotContainsString('How to Read a Peptide Vendor', $html);
    }

    /**
     * Live-state row (90-character titles + accepted old body), then
     * 215000 and 220000 in migrate order. 220000 must log "updated"
     * and write the USP body, FAQ and read_time. This is the
     * production sequence once both slots are pending.
     */
    public function test_live_state_row_gets_the_title_shorten_then_the_usp_body(): void
    {
        $old = $this->uspFixture('dec07-reta-usp905-main-render.json');
        $this->plant([
            'title' => Dec07::OLD_TITLE,
            'seo_page_title' => Dec07::OLD_TITLE,
            'seo_og_title' => Dec07::OLD_TITLE,
            'content' => $old['html'],
            'read_time' => $old['read_time'],
            'faqs' => Usp905::oldFaqPairs(),
        ]);
        $this->assertSame('7 Min Read', $this->row()->read_time);
        $this->assertSame(5, count($this->row()->faqs ?? []));

        $titles = new Dec07;
        $titles->run();
        $this->assertSame([], $this->warnings());
        foreach (array_keys(Dec07::FIELDS) as $field) {
            $this->assertSame(GuardedFieldWriter::UPDATED, $titles->results[self::SLUG.'.'.$field], $field);
        }
        $this->assertSame(Dec07::NEW_TITLE, $this->row()->seo_page_title);
        $this->assertSame(Dec07::NEW_TITLE, $this->row()->seo_og_title);
        $this->assertSame(Dec07::OLD_TITLE, $this->row()->title);
        $this->assertSame($old['html'], $this->row()->content);
        $this->assertSame('7 Min Read', $this->row()->read_time);

        $this->logged = [];
        $usp = new Usp905;
        $usp->run();

        $key = 'blog:'.self::SLUG.'.content';
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $usp->results[$key]);
        $this->assertTrue($this->hasLog('info', Usp905::MIGRATION.' '.$key.': updated'));
        $row = $this->row();
        $this->assertSame((new Usp905)->render(self::SLUG), $row->content);
        $this->assertSame('10 Min Read', $row->read_time);
        $this->assertSame($this->catalogEntry()['faq'], $row->seo_schema[0] ?? null);
        $this->assertCount(6, $this->catalogEntry()['faq']['mainEntity']);
        $this->assertSame(
            'Does a single-vial COA potency result show content uniformity under USP <905>?',
            $this->catalogEntry()['faq']['mainEntity'][4]['name']
        );
        if (Schema::hasColumn('blogs', 'faqs') && $row->faqs !== null) {
            $this->assertCount(6, $row->faqs);
            $questions = array_column($row->faqs, 'question');
            $this->assertContains(
                'Does a single-vial COA potency result show content uniformity under USP <905>?',
                $questions
            );
        }
        $this->assertSame(Dec07::NEW_TITLE, $row->seo_page_title);
        $this->assertSame(Dec07::NEW_TITLE, $row->seo_og_title);
        $this->assertSame(Dec07::OLD_TITLE, $row->title);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function plant(array $overrides = []): Blog
    {
        $payload = array_merge([
            'title' => Dec07::OLD_TITLE,
            'slug' => self::SLUG,
            'blog_type' => 'Research',
            'content' => self::BODY,
            'read_time' => self::READ_TIME,
            'status' => 'published',
            'seo_page_title' => Dec07::OLD_TITLE,
            'seo_og_title' => Dec07::OLD_TITLE,
        ], $overrides);

        if (! Schema::hasColumn('blogs', 'faqs')) {
            unset($payload['faqs']);
        }

        // RefreshDatabase already publishes this catalog slug (and may
        // have run 215000 and 220000 against the new catalog strings).
        // Reset the existing row so the seeder sees the live/main
        // "before" values. Leave description, tags and key_points on
        // the current catalog so 220000's column-drift check can pass
        // after the title write.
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
            'seo_page_title' => Dec07::NEW_TITLE,
            'seo_og_title' => Dec07::NEW_TITLE,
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

    /** @return array<string, mixed> */
    private function catalogEntry(): array
    {
        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
        $entry = collect($catalog)->firstWhere('slug', self::SLUG);
        $this->assertIsArray($entry);

        return $entry;
    }

    /** @return array{html: string, read_time: string, sha256: string} */
    private function uspFixture(string $file): array
    {
        $decoded = json_decode((string) file_get_contents(base_path('tests/fixtures/'.$file)), true);
        $this->assertIsArray($decoded);
        $entry = $decoded[self::SLUG];
        $this->assertIsArray($entry);

        return $entry;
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
