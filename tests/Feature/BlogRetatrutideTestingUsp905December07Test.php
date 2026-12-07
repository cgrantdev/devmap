<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use Database\Seeders\BlogRetatrutideTestingUsp905December07Seeder as Dec07;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_07_220000 freshness update of /blog/retatrutide-testing-coa-limits.
 * tests/fixtures holds the 1487dc90 publisher render
 * (dec07-reta-usp905-main-render.json) and the live display body
 * (dec07-reta-usp905-live-display.json). Both are accepted old states.
 */
class BlogRetatrutideTestingUsp905December07Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_07_220000_blog_retatrutide_testing_usp905_december_07.php';

    private const SLUG = 'retatrutide-testing-coa-limits';

    private const WORDS = 2300;

    private const READ_TIME = '10 Min Read';

    private const FAQ_QUESTION = 'Does a single-vial COA potency result show content uniformity under USP <905>?';

    private const FAQ_ANSWER = 'No. A typical research-peptide COA reports an identity or potency result for one submitted sample. USP <905> Uniformity of Dosage Units is a different test: it evaluates individual contents across a set of dosage units and an acceptance value. One vial result does not show uniformity across other vials in the same lot, or across lots.';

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

    public function test_migration_slot_and_both_old_render_hashes_are_pinned(): void
    {
        $files = glob(database_path('migrations/2026_12_07_22*.php')) ?: [];
        $this->assertSame([self::MIGRATION], array_map('basename', $files));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('BlogRetatrutideTestingUsp905December07Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_07_220000', Dec07::MIGRATION);
        $this->assertSame([self::SLUG], array_keys(Dec07::PAGES));

        foreach (['dec07-reta-usp905-main-render.json', 'dec07-reta-usp905-live-display.json'] as $file) {
            $entry = $this->fixture($file)[self::SLUG];
            $sha = hash('sha256', $entry['html']);
            $this->assertSame($entry['sha256'], $sha, $file);
            $this->assertArrayHasKey($sha, Dec07::PAGES[self::SLUG]['old'], $file);
            $this->assertSame($entry['read_time'], Dec07::PAGES[self::SLUG]['old'][$sha], $file);
            $this->assertNotSame($sha, hash('sha256', (new Dec07)->render(self::SLUG)), $file);
        }
    }

    public function test_main_state_row_is_updated_and_a_second_run_writes_nothing(): void
    {
        $this->plant('dec07-reta-usp905-main-render.json');
        $id = $this->row()->id;

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $key = $this->key();
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key]);
        $this->assertTrue($this->hasLog('info', Dec07::MIGRATION.' '.$key.': updated'));
        $row = $this->row();
        $this->assertSame($id, $row->id);
        $this->assertSame((new Dec07)->render(self::SLUG), $row->content);
        $this->assertSame(self::READ_TIME, $row->read_time);
        $this->assertSame($this->catalogEntry()['faq'], $row->seo_schema[0] ?? null);

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Dec07;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key]);
        $this->assertTrue($this->hasLog('info', Dec07::MIGRATION.' '.$key.': already current'));
    }

    public function test_live_display_body_is_also_accepted(): void
    {
        $this->plant('dec07-reta-usp905-live-display.json');

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key()]);
        $this->assertSame((new Dec07)->render(self::SLUG), $this->row()->content);
        $this->assertSame(self::READ_TIME, $this->row()->read_time);
    }

    public function test_a_drifted_row_is_skipped_and_left_byte_identical(): void
    {
        $this->plant('dec07-reta-usp905-main-render.json');
        $blog = $this->row();
        $blog->forceFill(['content' => $blog->content.'<p>ADMIN-EDIT</p>'])->saveQuietly();
        $before = $this->row()->getAttributes();

        $seeder = new Dec07;
        $seeder->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame('7 Min Read', $after['read_time']);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key()]);
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (content drift)'));
    }

    public function test_an_admin_edit_outside_content_skips_the_row(): void
    {
        $this->plant('dec07-reta-usp905-main-render.json');
        $this->row()->forceFill(['seo_page_title' => 'ADMIN-SEO'])->saveQuietly();
        $before = $this->row()->getAttributes();

        (new Dec07)->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (column drift: seo_page_title)'));
    }

    public function test_an_edited_faqs_column_skips_the_row(): void
    {
        $this->plant('dec07-reta-usp905-main-render.json');
        $this->row()->forceFill([
            'faqs' => [['question' => 'ADMIN-Q', 'answer' => 'ADMIN-A']],
        ])->saveQuietly();
        $before = $this->row()->getAttributes();

        (new Dec07)->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (column drift: faqs)'));
    }

    public function test_old_faqs_column_is_updated_to_the_new_pairs(): void
    {
        $this->plant('dec07-reta-usp905-main-render.json');
        $this->row()->forceFill(['faqs' => Dec07::oldFaqPairs()])->saveQuietly();

        (new Dec07)->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame((new Dec07)->newFaqPairs(), $this->row()->faqs);
        $this->assertSame(self::FAQ_QUESTION, $this->row()->faqs[4]['question']);
    }

    public function test_null_faqs_column_is_left_null(): void
    {
        $this->plant('dec07-reta-usp905-main-render.json');
        $this->row()->forceFill(['faqs' => null])->saveQuietly();

        (new Dec07)->run();

        $this->assertSame([], $this->warnings());
        $this->assertNull($this->row()->faqs);
        $this->assertSame($this->catalogEntry()['faq'], $this->row()->seo_schema[0] ?? null);
    }

    public function test_missing_and_duplicate_slugs_are_warned_and_skipped(): void
    {
        $this->plant('dec07-reta-usp905-main-render.json');
        $this->duplicate();
        $before = DB::table('blogs')->orderBy('id')->get(['id', 'slug', 'content', 'read_time'])->toArray();

        (new Dec07)->run();

        $this->assertEquals($before, DB::table('blogs')->orderBy('id')->get(['id', 'slug', 'content', 'read_time'])->toArray());
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)'));

        Blog::whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])->delete();
        $this->logged = [];
        (new Dec07)->run();
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (missing row)'));
    }

    public function test_unlisted_rows_guides_and_encyclopedia_entries_are_untouched(): void
    {
        $this->plant('dec07-reta-usp905-main-render.json');
        $guides = DB::table('educational_guides')->orderBy('id')->get()->toArray();
        $blogs = DB::table('blogs')->where('slug', '!=', self::SLUG)->orderBy('id')->get()->toArray();
        $posts = DB::table('education_posts')->orderBy('id')->get()->toArray();

        (new Dec07)->run();

        $this->assertEquals($guides, DB::table('educational_guides')->orderBy('id')->get()->toArray());
        $this->assertEquals($blogs, DB::table('blogs')->where('slug', '!=', self::SLUG)->orderBy('id')->get()->toArray());
        $this->assertEquals($posts, DB::table('education_posts')->orderBy('id')->get()->toArray());
        $this->assertStringNotContainsString('education_posts', (string) file_get_contents(database_path('seeders/BlogRetatrutideTestingUsp905December07Seeder.php')));
    }

    public function test_word_count_and_read_time_match(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::SLUG.'.md'));
        $this->assertSame(self::WORDS, $this->renderedWordCount($markdown));
        $this->assertSame(self::READ_TIME, ((int) ceil(self::WORDS / 230)).' Min Read');
        $this->assertSame(self::READ_TIME, $this->catalogEntry()['read_time']);
        $this->assertSame(self::READ_TIME, $this->row()->read_time);
    }

    public function test_faqs_match_the_publisher_and_json_ld(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::SLUG.'.md'));
        $entry = $this->catalogEntry();
        $faq = substr($markdown, (int) strpos($markdown, "\n## FAQ"));
        $faq = substr($faq, 0, (int) strpos($faq, "\n## Bottom line"));
        preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
        $pairs = array_map(fn ($x) => [$x[1], $x[2]], $m);
        $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $entry['faq']['mainEntity']);
        $this->assertSame($schema, $pairs);
        $this->assertSame($entry['faq'], $this->row()->seo_schema[0] ?? null);
        $this->assertStringContainsString("### ".self::FAQ_QUESTION."\n\n".self::FAQ_ANSWER, $markdown);
        $this->assertStringContainsString("['".self::FAQ_QUESTION."', '".self::FAQ_ANSWER."'],", (string) file_get_contents(app_path('Content/EducationalContentPublisher.php')));
        $this->assertCount(6, $entry['faq']['mainEntity']);
        $this->assertSame(self::FAQ_QUESTION, $entry['faq']['mainEntity'][4]['name']);
    }

    public function test_new_section_quotes_usp_criteria_and_avoids_gates(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::SLUG.'.md'));
        $html = (string) $this->row()->content;
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $heading = "\n## Content uniformity and USP <905> Uniformity of Dosage Units\n";
        $this->assertSame(1, substr_count($markdown, $heading));
        $this->assertStringContainsString('The Content Uniformity method may be applied in all cases.', $plain);
        $this->assertStringContainsString('The limit for the Acceptance Value is 15.0% at both levels of the test.', $plain);
        $this->assertStringContainsString('Unless otherwise specified, L1 is 15.0 and L2 is 25.0.', $plain);
        $this->assertStringContainsString('not fewer than 30 units', $plain);
        $this->assertStringContainsString('The Assay is a separate test from <905>', $plain);
        $this->assertStringContainsString('A single-vial potency figure is not a USP <905> content-uniformity result.', $plain);
        $this->assertStringContainsString('a dose-and-ratio threshold set in the chapter', $plain);
        $this->assertStringContainsString('/blog/how-to-verify-a-peptide-vendor-certificate-of-analysis', $html);
        $this->assertStringNotContainsString('long-term', $plain);
        $this->assertStringNotContainsString('greypeptides.com', $html);
        $this->assertStringNotContainsString('Grey Peptides', $plain);
        $this->assertDoesNotMatchRegularExpression('/\d\s?mg\b/i', $plain);

        $page = $this->get('/blog/'.self::SLUG)->assertOk();
        $pagePlain = html_entity_decode((string) $page->getContent(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('Content uniformity and USP', $pagePlain);
        $this->assertStringContainsString(self::FAQ_QUESTION, $pagePlain);
        $this->assertStringContainsString('10 Min Read', $pagePlain);
        $this->assertStringNotContainsString('/workspace/', $pagePlain);
    }

    public function test_reversed_tag_list_is_treated_as_column_drift(): void
    {
        $this->plant('dec07-reta-usp905-main-render.json');
        $tags = $this->row()->tags;
        $this->assertIsArray($tags);
        $this->assertNotSame($tags, array_reverse($tags));
        $this->row()->forceFill(['tags' => array_reverse($tags)])->saveQuietly();
        $before = $this->row()->getAttributes();

        (new Dec07)->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (column drift: tags)'));
    }

    /** @return array<string, array{html: string, read_time: string, sha256: string}> */
    private function fixture(string $file): array
    {
        $decoded = json_decode((string) file_get_contents(base_path('tests/fixtures/'.$file)), true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function plant(string $file): void
    {
        $entry = $this->fixture($file)[self::SLUG];
        $this->row()->forceFill([
            'content' => $entry['html'],
            'read_time' => $entry['read_time'],
        ])->saveQuietly();
    }

    /** @return array<string, mixed> */
    private function catalogEntry(): array
    {
        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
        $entry = collect($catalog)->firstWhere('slug', self::SLUG);
        $this->assertIsArray($entry);

        return $entry;
    }

    private function row(): Blog
    {
        return Blog::query()->where('slug', self::SLUG)->firstOrFail();
    }

    private function key(): string
    {
        return 'blog:'.self::SLUG.'.content';
    }

    private function snapshot(): string
    {
        $row = Blog::query()->where('slug', self::SLUG)->first();

        return $row === null ? '' : $row->content.'|'.$row->read_time.'|'.json_encode($row->seo_schema).'|'.json_encode($row->faqs);
    }

    private function duplicate(): void
    {
        $row = (array) DB::table('blogs')->where('slug', self::SLUG)->first();
        unset($row['id']);
        $row['slug'] = self::SLUG.' ';
        DB::table('blogs')->insert($row);
    }

    private function renderedWordCount(string $markdown): int
    {
        $html = \App\Support\SimpleMarkdown::toHtml($markdown);
        $text = html_entity_decode(preg_replace('/<[^>]+>/', ' ', $html) ?? $html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match_all('/\S+/', $text);
    }

    private function hasLog(string $level, string $message): bool
    {
        foreach ($this->logged as $entry) {
            if ($entry['level'] === $level && $entry['message'] === $message) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function warnings(): array
    {
        return array_values(array_map(
            fn ($entry) => $entry['message'],
            array_filter($this->logged, fn ($entry) => $entry['level'] === 'warning')
        ));
    }
}
