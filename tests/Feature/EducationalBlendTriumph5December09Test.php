<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EducationalBlendTriumph5December09Seeder as Dec09;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_09_220000 dated TRIUMPH-5 status update of the blog
 * retatrutide-cagrilintide-blend after Lilly's 7 Dec 2026 TRIUMPH-5 topline
 * release. tests/fixtures holds the accepted old state twice
 * (dec09-blend-live-render.json: the page served on 9 Dec 2026;
 * dec09-blend-main-render.json: the publisher render on main 55eaf47c). The
 * two are the same bytes. They are guard values only, not page copy.
 */
class EducationalBlendTriumph5December09Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_09_220000_blog_retatrutide_cagrilintide_blend_triumph5_december_09.php';

    private const SLUG = 'retatrutide-cagrilintide-blend';

    private const OLD_SHA = '95bc357b5840a21fe7cbd8370cdded7a0145d87b6256c958f52738b818a4bbf2';

    private const WORDS = 1533; // 14 Dec 2026 rat-study section (2026_12_14_210000)

    private const READ_TIME = '7 Min Read'; // 14 Dec 2026 (2026_12_14_210000)

    private const KEY = 'blog:retatrutide-cagrilintide-blend.content';

    private const KEY_POINT = 'TRIUMPH-5 compares retatrutide with tirzepatide and does not test cagrilintide or any blend. Lilly reported topline results on 7 December 2026 [company-reported]; they are not peer-reviewed.';

    private const FAQ_ANSWER = 'No. TRIUMPH-5 (NCT06662383) compares retatrutide with tirzepatide and does not test cagrilintide or any blend. On 7 December 2026, Lilly reported topline results from TRIUMPH-5 [company-reported]. Those results have not been peer-reviewed, and the ClinicalTrials.gov record had posted no results when checked on 9 December 2026.';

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

    public function test_migration_slot_and_the_old_hash_are_pinned(): void
    {
        $files = array_map('basename', glob(database_path('migrations/2026_12_09_220000*.php')) ?: []);
        $this->assertSame([self::MIGRATION], $files);
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('EducationalBlendTriumph5December09Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_09_220000', Dec09::MIGRATION);
        $this->assertSame([self::SLUG], array_keys(Dec09::PAGES));
        $this->assertSame([self::OLD_SHA], array_keys(Dec09::PAGES[self::SLUG]['old']));
        $this->assertSame('6 Min Read', Dec09::PAGES[self::SLUG]['old'][self::OLD_SHA]);

        foreach (['dec09-blend-live-render.json', 'dec09-blend-main-render.json'] as $file) {
            $entry = $this->fixture($file)[self::SLUG];
            $this->assertSame(self::OLD_SHA, $entry['sha256'], $file);
            $this->assertSame(self::OLD_SHA, hash('sha256', $entry['html']), $file);
            $this->assertSame('6 Min Read', $entry['read_time'], $file);
            $this->assertSame(Dec09::OLD_KEY_POINTS_SHA, $this->jsonSha($entry['key_points']), $file);
            $this->assertSame(Dec09::OLD_FAQ_SHA, $this->jsonSha($entry['faq_pairs']), $file);
        }
        $live = $this->fixture('dec09-blend-live-render.json');
        $main = $this->fixture('dec09-blend-main-render.json');
        unset($live[self::SLUG]['source'], $main[self::SLUG]['source']);
        $this->assertSame($live, $main, 'live and main are the same bytes except the source label');
        $new = hash('sha256', (new Dec09)->render(self::SLUG));
        $this->assertNotSame(self::OLD_SHA, $new);
    }

    public function test_no_title_seo_or_other_migration_guard_is_involved(): void
    {
        // The 220000 trap: a guard elsewhere that compares this row's title or SEO
        // columns with the catalog would skip if this PR changed them. It does not.
        $entry = $this->entry();
        $this->assertSame('Retatrutide–Cagrilintide Blend: Catalog Name, Not a Published Trial', $entry['h1']);
        $this->assertSame('Retatrutide–Cagrilintide Blend: Catalog Name, Not a Published Trial', $entry['seo_title']);
        $this->assertSame('Retatrutide–Cagrilintide Blend: Catalog Name, Not a Published Trial', $entry['og_title']);
        $lede = 'A research blend named retatrutide plus cagrilintide is not a published trial. This note separates TRIUMPH, REDEFINE/CagriSema evidence from that label.';
        $this->assertSame($lede, $entry['lede']);
        $this->assertSame($lede, $entry['seo_description']);
        $this->assertSame($lede, $entry['og_description']);
        $this->assertSame(['Retatrutide', 'Cagrilintide', 'RUO', 'TRIUMPH', 'REDEFINE'], $entry['tags']);

        $hits = [];
        foreach (['migrations', 'seeders'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(database_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), "'".self::SLUG."'")) {
                    $hits[] = $file->getFilename();
                }
            }
        }
        sort($hits);
        $this->assertSame([
            '2026_10_06_120000_publish_six_evidence_blog_notes.php',
            '2026_11_13_160000_clean_route_unsafe_category_slugs.php',
            '2026_11_24_120000_capital_precision_labs_compounds.php',
            'EducationalBlendTriumph5December09Seeder.php',
            'EducationalGapHunterDecember14Seeder.php',
        ], $hits, 'the two November files name the product-category slug, not the blog row; only the 6 Oct publish migration and this batch\'s own seeder touch the blog');
        foreach (['2026_11_13_160000_clean_route_unsafe_category_slugs.php', '2026_11_24_120000_capital_precision_labs_compounds.php'] as $category) {
            $source = (string) file_get_contents(database_path('migrations/'.$category));
            $this->assertStringNotContainsString("DB::table('blogs')", $source, $category);
            $this->assertStringNotContainsString('EducationalContentPublisher', $source, $category);
        }
    }

    public function test_old_state_row_is_updated_logs_the_match_and_a_second_run_writes_nothing(): void
    {
        $this->plant('dec09-blend-live-render.json');
        $id = $this->row()->id;

        $seeder = new Dec09;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::KEY]);
        $this->assertTrue($this->hasLog('info', Dec09::MIGRATION.' '.self::KEY.': matched old state: live and main render (95bc357b)'));
        $this->assertTrue($this->hasLog('info', Dec09::MIGRATION.' '.self::KEY.': updated'));
        $row = $this->row();
        $this->assertSame($id, $row->id);
        $this->assertSame((new Dec09)->render(self::SLUG), $row->content);
        $this->assertSame(self::READ_TIME, $row->read_time);
        $this->assertSame($this->entry()['key_points'], $row->key_points);
        $this->assertSame($this->entry()['faq'], $row->seo_schema[0] ?? null);

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Dec09;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[self::KEY]);
        $this->assertTrue($this->hasLog('info', Dec09::MIGRATION.' '.self::KEY.': already current'));
        $this->assertFalse($this->hasLog('info', Dec09::MIGRATION.' '.self::KEY.': updated'));
    }

    public function test_main_render_state_is_also_accepted(): void
    {
        $this->plant('dec09-blend-main-render.json');

        $seeder = new Dec09;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::KEY]);
        $this->assertSame((new Dec09)->render(self::SLUG), $this->row()->content);
        $this->assertSame(self::READ_TIME, $this->row()->read_time);
    }

    public function test_title_and_seo_columns_are_byte_identical_after_the_update(): void
    {
        $this->plant('dec09-blend-live-render.json');
        $cols = ['title', 'slug', 'description', 'seo_page_title', 'seo_description', 'seo_og_title', 'seo_og_description', 'seo_og_image', 'tags', 'blog_type', 'status', 'image', 'author_name', 'published_at', 'is_featured'];
        $before = $this->row()->only($cols);

        (new Dec09)->run();

        $this->assertEquals($before, $this->row()->only($cols));
    }

    public function test_a_database_that_already_has_the_new_render_is_a_no_op(): void
    {
        $before = $this->snapshot();
        $seeder = new Dec09;
        $seeder->run();

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(GuardedFieldWriter::ALREADY, $seeder->results[self::KEY]);
        $this->assertSame([], $this->warnings());
    }

    public function test_a_drifted_row_is_skipped_and_left_byte_identical(): void
    {
        $this->plant('dec09-blend-live-render.json');
        $blog = $this->row();
        $blog->forceFill(['content' => $blog->content.'<p>ADMIN-EDIT</p>'])->saveQuietly();
        $before = $this->row()->getAttributes();

        $seeder = new Dec09;
        $seeder->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame('6 Min Read', $after['read_time']);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[self::KEY]);
        $this->assertTrue($this->hasLog('warning', Dec09::MIGRATION.' '.self::KEY.': '.GuardedFieldWriter::MISMATCH.' (content drift)'));
    }

    public function test_an_admin_edit_outside_content_skips_the_row(): void
    {
        // Each column is tested on its own row: undo the previous admin edit first,
        // because the drift check reports the first drifted column it meets.
        $restore = [];
        foreach ([
            'seo_description' => 'ADMIN-SEO',
            'seo_page_title' => 'ADMIN-TITLE',
            'key_points' => ['ADMIN key point'],
        ] as $column => $value) {
            $this->plant('dec09-blend-live-render.json');
            if ($restore !== []) {
                $this->row()->forceFill($restore)->saveQuietly();
            }
            $restore[$column] = $this->row()->getAttribute($column);
            $this->row()->forceFill([$column => $value])->saveQuietly();
            $before = $this->row()->getAttributes();
            $this->logged = [];

            (new Dec09)->run();

            $after = $this->row()->getAttributes();
            unset($before['updated_at'], $after['updated_at']);
            $this->assertSame($before, $after, $column);
            $this->assertTrue($this->hasLog('warning', Dec09::MIGRATION.' '.self::KEY.': '.GuardedFieldWriter::MISMATCH.' (column drift: '.$column.')'), $column);
        }
    }

    public function test_an_edited_faq_list_skips_the_row_but_key_order_does_not_matter(): void
    {
        $this->plant('dec09-blend-live-render.json');
        $schema = $this->row()->seo_schema;
        $schema[0]['mainEntity'][3]['acceptedAnswer']['text'] = 'ADMIN answer';
        $this->row()->forceFill(['seo_schema' => $schema])->saveQuietly();
        $before = $this->row()->getAttributes();

        (new Dec09)->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec09::MIGRATION.' '.self::KEY.': '.GuardedFieldWriter::MISMATCH.' (column drift: seo_schema)'));

        // MySQL hands JSON object keys back in its own order; the old state still matches.
        $this->plant('dec09-blend-live-render.json');
        $reordered = array_map(fn (array $q) => [
            'acceptedAnswer' => ['text' => $q['acceptedAnswer']['text'], '@type' => 'Answer'],
            'name' => $q['name'],
            '@type' => 'Question',
        ], $this->row()->seo_schema[0]['mainEntity']);
        $block = $this->row()->seo_schema[0];
        $block = ['mainEntity' => $reordered, '@id' => $block['@id'], '@type' => 'FAQPage', '@context' => $block['@context']];
        $this->row()->forceFill(['seo_schema' => [$block], 'key_points' => array_values($this->fixture('dec09-blend-live-render.json')[self::SLUG]['key_points'])])->saveQuietly();
        $this->logged = [];

        $seeder = new Dec09;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::KEY]);
    }

    public function test_missing_and_duplicate_slugs_are_warned_and_skipped(): void
    {
        $this->plant('dec09-blend-live-render.json');
        $this->duplicate('blogs', self::SLUG);
        $before = DB::table('blogs')->orderBy('id')->get(['id', 'slug', 'content', 'read_time'])->toArray();

        (new Dec09)->run();

        $this->assertEquals($before, DB::table('blogs')->orderBy('id')->get(['id', 'slug', 'content', 'read_time'])->toArray());
        $this->assertTrue($this->hasLog('warning', Dec09::MIGRATION.' '.self::KEY.': '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)'));

        DB::table('blogs')->whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])->delete();
        $this->logged = [];
        (new Dec09)->run();
        $this->assertTrue($this->hasLog('warning', Dec09::MIGRATION.' '.self::KEY.': '.GuardedFieldWriter::MISMATCH.' (missing row)'));
    }

    public function test_a_saved_faq_list_is_warned_about_but_the_body_is_still_written(): void
    {
        $this->plant('dec09-blend-live-render.json');
        if (! $this->row()->hasFaqColumn()) {
            $this->markTestSkipped('blogs.faqs column is absent');
        }
        $this->row()->forceFill(['faqs' => [['question' => 'Q', 'answer' => 'A']]])->saveQuietly();

        $seeder = new Dec09;
        $seeder->run();

        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::KEY]);
        $this->assertTrue($this->hasLog('warning', Dec09::MIGRATION.' '.self::KEY.': blogs.faqs is set; the visible FAQ and FAQPage keep the saved list, so the refreshed TRIUMPH-5 FAQ answer will not show'));
        $this->assertSame((new Dec09)->render(self::SLUG), $this->row()->content);
    }

    public function test_unlisted_rows_and_encyclopedia_entries_are_untouched(): void
    {
        $this->plant('dec09-blend-live-render.json');
        $blogs = DB::table('blogs')->where('slug', '!=', self::SLUG)->orderBy('id')->get()->toArray();
        $guides = DB::table('educational_guides')->orderBy('id')->get()->toArray();
        $posts = DB::table('education_posts')->orderBy('id')->get()->toArray();

        (new Dec09)->run();

        $this->assertEquals($blogs, DB::table('blogs')->where('slug', '!=', self::SLUG)->orderBy('id')->get()->toArray());
        $this->assertEquals($guides, DB::table('educational_guides')->orderBy('id')->get()->toArray());
        $this->assertEquals($posts, DB::table('education_posts')->orderBy('id')->get()->toArray());
        $this->assertStringNotContainsString('education_posts', (string) file_get_contents(database_path('seeders/EducationalBlendTriumph5December09Seeder.php')));
    }

    public function test_word_count_read_time_and_faq_parity(): void
    {
        $markdown = $this->markdown();
        $this->assertSame(self::WORDS, $this->renderedWordCount($markdown));
        $this->assertSame(self::READ_TIME, ((int) ceil(self::WORDS / 230)).' Min Read');
        $this->assertSame(self::READ_TIME, $this->entry()['read_time']);
        $this->assertSame(self::READ_TIME, $this->row()->read_time);

        // The blog body has no FAQ section; the FAQ lives in faq(), which is the JSON-LD
        // and the visible FAQ. One list, no figures.
        $this->assertStringNotContainsString("\n## FAQ", $markdown);
        $entry = $this->entry();
        $this->assertSame($entry['faq'], $this->row()->seo_schema[0] ?? null);
        $answers = array_map(fn ($q) => $q['acceptedAnswer']['text'], $entry['faq']['mainEntity']);
        $names = array_map(fn ($q) => $q['name'], $entry['faq']['mainEntity']);
        $this->assertCount(4, $answers);
        $this->assertSame('Is TRIUMPH-5 the blend trial?', $names[2]);
        $this->assertSame(self::FAQ_ANSWER, $answers[2]);
        $this->assertStringContainsString('7 December 2026', $answers[2]);
        $this->assertStringContainsString('[company-reported]', $answers[2]);
        $this->assertStringContainsString('have not been peer-reviewed', $answers[2]);
        $this->assertStringContainsString('when checked on 9 December 2026', $answers[2]);
        $this->assertStringContainsString('does not test cagrilintide or any blend', $answers[2]);
        $this->assertStringNotContainsString('HasResults was false', $answers[2]);
        $this->assertStringNotContainsString('invents no outcome percent', $answers[2]);
        $this->assertStringNotContainsString('5 October 2026', $answers[2]);
        $this->assertDoesNotMatchRegularExpression('/superior|beat|better|best|winner|outperform|greater|more effective|\bmg\b/i', $answers[2]);
        $this->assertDoesNotMatchRegularExpression('/\d\s*%|\blbs?\b|\bkg\b|\b863\b|\b800\b/i', $answers[2]);

        $keyPoints = $entry['key_points'];
        $this->assertCount(6, $keyPoints); // 14 Dec 2026 rat-study key point (2026_12_14_210000)
        $this->assertSame(self::KEY_POINT, $keyPoints[4]); // 14 Dec 2026 added a sixth key point
        $this->assertStringNotContainsString('the checked record had no results', implode(' ', $keyPoints));
        $this->assertDoesNotMatchRegularExpression('/\d\s*%|superior|beat|better|winner|\bmg\b/i', end($keyPoints));

        $page = $this->get('/blog/'.self::SLUG);
        $page->assertOk();
        $page->assertSee('Is TRIUMPH-5 the blend trial?', false);
        $page->assertSee(self::READ_TIME, false);
    }

    public function test_triumph5_section_is_dated_neutral_and_cross_references_the_evidence_note(): void
    {
        $markdown = $this->markdown();
        $start = strpos($markdown, "\n## What TRIUMPH-5 actually says\n");
        $end = strpos($markdown, "\n## Why these percents cannot be applied to a blend\n");
        $this->assertNotFalse($start);
        $this->assertGreaterThan($start, $end);
        $section = substr($markdown, $start, $end - $start);

        foreach ([
            'On 7 December 2026, Lilly reported topline results from TRIUMPH-5 [company-reported].',
            'Those results have not been peer-reviewed.',
            'When checked on 9 December 2026, the ClinicalTrials.gov record had posted no results.',
            'TRIUMPH-5 compares retatrutide with tirzepatide and does not test cagrilintide or any blend.',
            'Lilly’s released figures, with their limits, are in [the retatrutide vs tirzepatide evidence note](/blog/retatrutide-vs-tirzepatide).',
            'returned no registered study of that pairing on 5 October 2026, and again on 14 December 2026.',
        ] as $needle) {
            $this->assertStringContainsString($needle, $section, $needle);
        }

        // Stale TRIUMPH-5 statuses are gone from the whole body.
        $this->assertStringNotContainsString('HasResults was false', $markdown);
        $this->assertStringNotContainsString('invents no outcome percent', $markdown);
        $this->assertStringNotContainsString('on the same date', $markdown);
        $this->assertStringNotContainsString('](/blog/retatrutide-vs-tirzepatide) ', $markdown);
        $this->assertStringNotContainsString('[/blog/retatrutide-vs-tirzepatide]', $markdown);

        // The new TRIUMPH-5 sentences add no figures and no ranking words.
        $added = 'On 7 December 2026, Lilly reported topline results from TRIUMPH-5 [company-reported]. Those results have not been peer-reviewed. When checked on 9 December 2026, the ClinicalTrials.gov record had posted no results. TRIUMPH-5 compares retatrutide with tirzepatide and does not test cagrilintide or any blend. Lilly’s released figures, with their limits, are in [the retatrutide vs tirzepatide evidence note](/blog/retatrutide-vs-tirzepatide).';
        $this->assertDoesNotMatchRegularExpression('/\d\s*%|\bmg\b|\bsuperior(ity)?\b|\bbeat|\bbetter\b|\bbest\b|\bwinner\b|outperform|greater|more effective|dose|dosing|price|buy|coupon/i', $added);

        // Source 15: the Lilly 7 December 2026 release, labelled so the URL slug is not visible text.
        $this->assertStringContainsString('15. Eli Lilly and Company (company-reported). Press release on TRIUMPH-5 topline results, 7 December 2026. [investor.lilly.com](https://investor.lilly.com/news-releases/news-release-details/lillys-retatrutide-first-therapy-deliver-superior-weight-loss-vs)', $markdown);
        $this->assertDoesNotMatchRegularExpression('~(?<![(\\]])https://investor\\.lilly\\.com/\\S*superior~', $markdown);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $markdown);
        }

        $page = $this->get('/blog/'.self::SLUG);
        $page->assertOk();
        $page->assertSee('the retatrutide vs tirzepatide evidence note', false);
        $page->assertDontSee('HasResults was false', false);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fixture(string $file): array
    {
        $decoded = json_decode((string) file_get_contents(base_path('tests/fixtures/'.$file)), true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function jsonSha(mixed $value): string
    {
        return hash('sha256', (string) json_encode(GuardedFieldWriter::comparable($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Put the row back in the state the live site (and main) had before this update. */
    private function plant(string $file): void
    {
        foreach ($this->fixture($file) as $slug => $entry) {
            $row = Blog::query()->where('slug', $slug)->firstOrFail();
            $block = $row->seo_schema[0] ?? [];
            $block['mainEntity'] = array_map(fn (array $pair) => [
                '@type' => 'Question',
                'name' => $pair[0],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $pair[1]],
            ], $entry['faq_pairs']);
            $row->forceFill([
                'content' => $entry['html'],
                'read_time' => $entry['read_time'],
                'key_points' => $entry['key_points'],
                'seo_schema' => [$block],
            ])->saveQuietly();
        }
    }

    private function markdown(): string
    {
        return (string) file_get_contents(resource_path('content/educational/'.self::SLUG.'.md'));
    }

    /** @return array<string, mixed> */
    private function entry(): array
    {
        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);

        return collect($catalog)->firstWhere('slug', self::SLUG);
    }

    private function row(): Blog
    {
        return Blog::query()->where('slug', self::SLUG)->firstOrFail();
    }

    private function snapshot(): string
    {
        $row = Blog::query()->where('slug', self::SLUG)->first();

        return $row === null ? '' : $row->content.'|'.$row->read_time.'|'.json_encode($row->key_points).'|'.json_encode($row->seo_schema);
    }

    private function duplicate(string $table, string $slug): void
    {
        $row = (array) DB::table($table)->where('slug', $slug)->first();
        unset($row['id']);
        $row['slug'] = $slug.' ';
        DB::table($table)->insert($row);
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
