<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use Database\Seeders\BlogCoaHomeKitsDecember07Seeder as Dec07;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_07_230000 update of /blog/how-to-verify-a-peptide-vendor-certificate-of-analysis.
 * tests/fixtures holds the 1487dc90 publisher render
 * (dec07-coa-kits-main-render.json) and the live display body
 * (dec07-coa-kits-live-display.json). Both are accepted old states.
 *
 * The migration reads and writes only content, read_time, the FAQPage
 * block in seo_schema and (when old) blogs.faqs. Another 7 Dec draft
 * changes this row's title and meta, so no test here pins title or SEO
 * values; they only assert those columns are left exactly as found.
 */
class BlogCoaHomeKitsDecember07Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_07_230000_blog_coa_home_kits_december_07.php';

    private const SLUG = 'how-to-verify-a-peptide-vendor-certificate-of-analysis';

    private const WORDS = 2476;

    private const READ_TIME = '11 Min Read';

    private const FAQ_QUESTION = 'Can a home color-reaction kit show which peptide is in a vial or how pure it is?';

    private const FAQ_ANSWER = 'Generally not. A color reaction is a presumptive, class-level observation. It does not name one peptide sequence, measure purity or content, or detect related-substance impurities, endotoxin or sterility. Identity by mass spectrometry and purity by HPLC are separate laboratory measurements, and each describes only the sample that was tested.';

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
        $files = glob(database_path('migrations/2026_12_07_23*.php')) ?: [];
        $this->assertSame([self::MIGRATION], array_map('basename', $files));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('BlogCoaHomeKitsDecember07Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_07_230000', Dec07::MIGRATION);
        $this->assertSame(self::SLUG, Dec07::SLUG);

        foreach (['dec07-coa-kits-main-render.json', 'dec07-coa-kits-live-display.json'] as $file) {
            $entry = $this->fixture($file)[self::SLUG];
            $sha = hash('sha256', $entry['html']);
            $this->assertSame($entry['sha256'], $sha, $file);
            $this->assertArrayHasKey($sha, Dec07::OLD_CONTENT, $file);
            $this->assertSame($entry['read_time'], Dec07::OLD_CONTENT[$sha], $file);
            $this->assertNotSame($sha, hash('sha256', (new Dec07)->render()), $file);
        }
    }

    public function test_seeder_never_calls_sync_only_and_names_no_title_or_meta_column(): void
    {
        $source = (string) file_get_contents(database_path('seeders/BlogCoaHomeKitsDecember07Seeder.php'));
        $code = preg_replace('~/\*.*?\*/~s', '', $source) ?? $source;
        $this->assertStringNotContainsString('syncOnly', $code);
        $this->assertStringNotContainsString('EducationalContentPublisher::sync', $code);
        foreach (['seo_page_title', 'seo_description', 'seo_og', "'title'", "'description'", "'tags'", "'key_points'", "'blog_type'"] as $needle) {
            $this->assertStringNotContainsString($needle, $code, $needle);
        }
    }

    public function test_main_state_row_is_updated_and_a_second_run_writes_nothing(): void
    {
        $this->plant('dec07-coa-kits-main-render.json');
        $id = $this->row()->id;

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $key = $this->key();
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key]);
        $this->assertTrue($this->hasLog('info', Dec07::MIGRATION.' '.$key.': updated'));
        $row = $this->row();
        $this->assertSame($id, $row->id);
        $this->assertSame((new Dec07)->render(), $row->content);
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
        $this->plant('dec07-coa-kits-live-display.json');

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key()]);
        $this->assertSame((new Dec07)->render(), $this->row()->content);
        $this->assertSame(self::READ_TIME, $this->row()->read_time);
    }

    public function test_title_and_meta_edits_do_not_block_and_are_never_overwritten(): void
    {
        $this->plant('dec07-coa-kits-main-render.json');
        $edits = [
            'title' => 'OTHER-DRAFT TITLE',
            'description' => 'OTHER-DRAFT DESCRIPTION',
            'seo_page_title' => 'OTHER-DRAFT SEO TITLE',
            'seo_description' => 'OTHER-DRAFT SEO DESCRIPTION',
            'seo_og_title' => 'OTHER-DRAFT OG TITLE',
            'seo_og_description' => 'OTHER-DRAFT OG DESCRIPTION',
        ];
        $article = ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => 'OTHER-DRAFT HEADLINE'];
        $faq = $this->row()->seo_schema[0] ?? null;
        $this->assertIsArray($faq);
        $this->row()->forceFill($edits + [
            'tags' => ['OTHER', 'TAGS'],
            'key_points' => ['OTHER-DRAFT KEY POINT'],
            'seo_schema' => [$article, $faq],
        ])->saveQuietly();

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key()]);
        $row = $this->row();
        foreach ($edits as $column => $value) {
            $this->assertSame($value, $row->getAttribute($column), $column);
        }
        $this->assertSame(['OTHER', 'TAGS'], $row->tags);
        $this->assertSame(['OTHER-DRAFT KEY POINT'], $row->key_points);
        $this->assertSame($article, $row->seo_schema[0]);
        $this->assertSame($this->catalogEntry()['faq'], $row->seo_schema[1]);
        $this->assertCount(2, $row->seo_schema);
        $this->assertSame((new Dec07)->render(), $row->content);
        $this->assertSame(self::READ_TIME, $row->read_time);

        // The other draft landing after this one still finds nothing to redo here.
        $this->row()->forceFill(['title' => 'OTHER-DRAFT TITLE 2'])->saveQuietly();
        $this->logged = [];
        $again = new Dec07;
        $again->run();
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$this->key()]);
        $this->assertSame('OTHER-DRAFT TITLE 2', $this->row()->title);
    }

    public function test_a_drifted_row_is_skipped_and_left_byte_identical(): void
    {
        $this->plant('dec07-coa-kits-main-render.json');
        $blog = $this->row();
        $blog->forceFill(['content' => $blog->content.'<p>ADMIN-EDIT</p>'])->saveQuietly();
        $before = $this->row()->getAttributes();

        $seeder = new Dec07;
        $seeder->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame('9 Min Read', $after['read_time']);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key()]);
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (content drift)'));
    }

    public function test_an_edited_read_time_skips_the_row(): void
    {
        $this->plant('dec07-coa-kits-main-render.json');
        $this->row()->forceFill(['read_time' => '3 Min Read'])->saveQuietly();
        $before = $this->row()->getAttributes();

        (new Dec07)->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (column drift: read_time)'));
    }

    public function test_an_edited_faqs_column_skips_the_row(): void
    {
        $this->plant('dec07-coa-kits-main-render.json');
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

    public function test_an_edited_faq_schema_block_skips_the_row(): void
    {
        $this->plant('dec07-coa-kits-main-render.json');
        $faq = $this->row()->seo_schema[0] ?? null;
        $this->assertIsArray($faq);
        $faq['mainEntity'][0]['acceptedAnswer']['text'] = 'ADMIN-EDIT';
        $this->row()->forceFill(['seo_schema' => [$faq]])->saveQuietly();
        $before = $this->row()->getAttributes();

        (new Dec07)->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (column drift: seo_schema)'));
    }

    public function test_old_schema_key_order_is_accepted(): void
    {
        $this->plant('dec07-coa-kits-main-render.json');
        $old = [];
        foreach (Dec07::oldFaqPairs() as $pair) {
            $old[] = ['acceptedAnswer' => ['text' => $pair['answer'], '@type' => 'Answer'], 'name' => $pair['question'], '@type' => 'Question'];
        }
        $block = ['mainEntity' => $old, '@id' => 'https://peptidemap.com/blog/'.self::SLUG.'#faq', '@type' => 'FAQPage', '@context' => 'https://schema.org'];
        $this->row()->forceFill(['seo_schema' => [$block]])->saveQuietly();

        (new Dec07)->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame($this->catalogEntry()['faq'], $this->row()->seo_schema[0] ?? null);
    }

    public function test_old_faqs_column_is_updated_to_the_new_pairs(): void
    {
        $this->plant('dec07-coa-kits-main-render.json');
        $this->row()->forceFill(['faqs' => Dec07::oldFaqPairs()])->saveQuietly();

        (new Dec07)->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame((new Dec07)->newFaqPairs(), $this->row()->faqs);
        $this->assertSame(self::FAQ_QUESTION, $this->row()->faqs[5]['question']);
    }

    public function test_null_faqs_column_is_left_null(): void
    {
        $this->plant('dec07-coa-kits-main-render.json');
        $this->row()->forceFill(['faqs' => null])->saveQuietly();

        (new Dec07)->run();

        $this->assertSame([], $this->warnings());
        $this->assertNull($this->row()->faqs);
        $this->assertSame($this->catalogEntry()['faq'], $this->row()->seo_schema[0] ?? null);
    }

    public function test_missing_and_duplicate_slugs_are_warned_and_skipped(): void
    {
        $this->plant('dec07-coa-kits-main-render.json');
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
        $this->plant('dec07-coa-kits-main-render.json');
        $guides = DB::table('educational_guides')->orderBy('id')->get()->toArray();
        $blogs = DB::table('blogs')->where('slug', '!=', self::SLUG)->orderBy('id')->get()->toArray();
        $posts = DB::table('education_posts')->orderBy('id')->get()->toArray();

        (new Dec07)->run();

        $this->assertEquals($guides, DB::table('educational_guides')->orderBy('id')->get()->toArray());
        $this->assertEquals($blogs, DB::table('blogs')->where('slug', '!=', self::SLUG)->orderBy('id')->get()->toArray());
        $this->assertEquals($posts, DB::table('education_posts')->orderBy('id')->get()->toArray());
        $this->assertStringNotContainsString('education_posts', (string) file_get_contents(database_path('seeders/BlogCoaHomeKitsDecember07Seeder.php')));
    }

    public function test_word_count_and_read_time_match(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/how-to-verify-a-peptide-vendor-certificate-of-analysis.md'));
        $this->assertSame(self::WORDS, $this->renderedWordCount($markdown));
        $this->assertSame(self::READ_TIME, ((int) ceil(self::WORDS / 230)).' Min Read');
        $this->assertSame(self::READ_TIME, $this->catalogEntry()['read_time']);
        $this->assertSame(self::READ_TIME, Dec07::NEW_READ_TIME);
    }

    public function test_faqs_match_the_publisher_and_json_ld(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/how-to-verify-a-peptide-vendor-certificate-of-analysis.md'));
        $entry = $this->catalogEntry();
        $faq = substr($markdown, (int) strpos($markdown, "\n## FAQ"));
        $faq = substr($faq, 0, (int) strpos($faq, "\n## Bottom line"));
        preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
        $pairs = array_map(fn ($x) => [$x[1], strip_tags(str_replace('**', '', $x[2]))], $m);
        $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $entry['faq']['mainEntity']);
        $this->assertSame($schema, $pairs);
        $this->assertStringContainsString('### '.self::FAQ_QUESTION."\n\n".self::FAQ_ANSWER, $markdown);
        $this->assertStringContainsString("['".self::FAQ_QUESTION."', '".self::FAQ_ANSWER."'],", (string) file_get_contents(app_path('Content/EducationalContentPublisher.php')));
        $this->assertCount(6, $entry['faq']['mainEntity']);
        $this->assertSame(self::FAQ_QUESTION, $entry['faq']['mainEntity'][5]['name']);
        $this->assertSame(Dec07::oldFaqPairs(), array_slice((new Dec07)->newFaqPairs(), 0, 5));
    }

    public function test_new_section_is_literacy_only_and_cites_authoritative_sources(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/how-to-verify-a-peptide-vendor-certificate-of-analysis.md'));
        $heading = "\n## What home color-reaction kits can and cannot show\n";
        $this->assertSame(1, substr_count($markdown, $heading));
        $start = (int) strpos($markdown, $heading);
        $section = substr($markdown, $start, (int) strpos($markdown, "\n## Purity figures", $start) - $start);
        $plain = html_entity_decode(strip_tags(\App\Support\SimpleMarkdown::toHtml($section)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        foreach ([
            '"presumptive"',
            '"achieve a low level of selectivity but provide general or class information"',
            '"the highest level of selectivity through structural information"',
            '"may give similar colours with the test reagents"',
            '"measured as a % of the total detected area"',
            '"measured on a weight/weight basis"',
            '"may require additional techniques"',
            '"does not provide sufficient discrimination, a combination of two or more procedures is recommended"',
        ] as $quote) {
            $this->assertStringContainsString($quote, $plain, $quote);
        }

        $this->assertDoesNotMatchRegularExpression('/\d\s?(mg|mcg|µg|iu)\b/i', $plain);
        $this->assertDoesNotMatchRegularExpression('/\b(verif\w*|best|better|superior|recipe|dose|dosing|reconstitut\w*|buy|discount|coupon)\b/i', $plain);
        $this->assertDoesNotMatchRegularExpression('/\b(janoshik|labowned|peptigrity|compoundreview)\b/i', $plain);

        preg_match_all('~\]\((https?://[^)\s]+)\)~', $section, $links);
        $this->assertNotEmpty($links[1]);
        $allowed = ['www.unodc.org', 'swgdrug.org', 'pubmed.ncbi.nlm.nih.gov', 'pmc.ncbi.nlm.nih.gov', 'www.fda.gov', 'doi.org', 'database.ich.org'];
        foreach ($links[1] as $url) {
            $this->assertContains(parse_url($url, PHP_URL_HOST), $allowed, $url);
        }
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $section);
        }

        $this->plant('dec07-coa-kits-main-render.json');
        (new Dec07)->run();
        $page = $this->get('/blog/'.self::SLUG)->assertOk();
        $page->assertSee('What home color-reaction kits can and cannot show', false);
        $page->assertSee(self::FAQ_QUESTION, false);
        $page->assertSee('11 Min Read', false);
        $page->assertDontSee('/workspace/', false);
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
            'seo_schema' => [$this->oldFaqBlock()],
        ])->saveQuietly();
    }

    /** @return array<string, mixed> */
    private function oldFaqBlock(): array
    {
        $main = [];
        foreach (Dec07::oldFaqPairs() as $pair) {
            $main[] = ['@type' => 'Question', 'name' => $pair['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $pair['answer']]];
        }

        return ['@context' => 'https://schema.org', '@type' => 'FAQPage', '@id' => 'https://peptidemap.com/blog/'.self::SLUG.'#faq', 'mainEntity' => $main];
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

        return $row === null ? '' : $row->content.'|'.$row->read_time.'|'.json_encode($row->seo_schema).'|'.json_encode($row->faqs).'|'.$row->title.'|'.$row->seo_page_title;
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
        $html = \App\Support\SimpleMarkdown::toHtml(EducationalContentPublisher::prepare($markdown));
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
