<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EducationalRetatrutideSemaglutideDecember07Seeder as Dec07;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_07_210000 evidence-note update of the blog
 * retatrutide-vs-semaglutide. tests/fixtures holds the two accepted old
 * states (dec07-live-renders.json: the live render read on 7 Dec 2026;
 * dec07-main-renders.json: the publisher render on main 1487dc90). They
 * are guard values only, not page copy.
 */
class EducationalRetatrutideSemaglutideDecember07Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_07_210000_blog_retatrutide_vs_semaglutide_transcend_evidence_december_07.php';

    private const SLUG = 'retatrutide-vs-semaglutide';

    private const LIVE_SHA = '0bccc1c4037a699a29258b294a73d6dea13c69ad4db3cf0cafb38f915dd6217c';

    private const MAIN_SHA = 'b7d8521e037b5d84ccefa975a01e1e1a13feec7a0c7249c3e12232ba7ace77ba';

    private const WORDS = 4990;

    private const READ_TIME = '22 Min Read';

    private const KEY = 'blog:retatrutide-vs-semaglutide.content';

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

    public function test_migration_slot_and_both_old_hashes_are_pinned(): void
    {
        $files = glob(database_path('migrations/2026_12_07_2*.php')) ?: [];
        $this->assertContains(self::MIGRATION, array_map('basename', $files));
        $this->assertSame([self::MIGRATION], array_map('basename', glob(database_path('migrations/2026_12_07_210000*.php')) ?: []));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('EducationalRetatrutideSemaglutideDecember07Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_07_210000', Dec07::MIGRATION);
        $this->assertSame([self::SLUG], array_keys(Dec07::PAGES));
        $this->assertSame([self::LIVE_SHA, self::MAIN_SHA], array_keys(Dec07::PAGES[self::SLUG]['old']));

        foreach (['dec07-live-renders.json' => self::LIVE_SHA, 'dec07-main-renders.json' => self::MAIN_SHA] as $file => $sha) {
            $entry = $this->fixture($file)[self::SLUG];
            $this->assertSame($sha, $entry['sha256'], $file);
            $this->assertSame($sha, hash('sha256', $entry['html']), $file);
            $this->assertSame('19 Min Read', Dec07::PAGES[self::SLUG]['old'][$sha], $file);
            $this->assertNotSame($sha, hash('sha256', (new Dec07)->render(self::SLUG)), $file);
        }
        $new = hash('sha256', (new Dec07)->render(self::SLUG));
        $this->assertNotContains($new, array_keys(Dec07::PAGES[self::SLUG]['old']));
    }

    public function test_live_state_row_is_updated_logs_the_match_and_a_second_run_writes_nothing(): void
    {
        $this->plant('dec07-live-renders.json');
        $id = $this->row()->id;

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::KEY]);
        $this->assertTrue($this->hasLog('info', Dec07::MIGRATION.' '.self::KEY.': matched old state: live-state (0bccc1c4)'));
        $this->assertTrue($this->hasLog('info', Dec07::MIGRATION.' '.self::KEY.': updated'));
        $this->assertFalse($this->hasLog('info', Dec07::MIGRATION.' '.self::KEY.': matched old state: main render (b7d8521e)'));
        $row = $this->row();
        $this->assertSame($id, $row->id);
        $this->assertSame((new Dec07)->render(self::SLUG), $row->content);
        $this->assertSame(self::READ_TIME, $row->read_time);
        $this->assertSame($this->entry()['faq'], $row->seo_schema[0] ?? null);

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Dec07;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[self::KEY]);
        $this->assertTrue($this->hasLog('info', Dec07::MIGRATION.' '.self::KEY.': already current'));
        $this->assertFalse($this->hasLog('info', Dec07::MIGRATION.' '.self::KEY.': updated'));
    }

    public function test_main_render_row_is_also_accepted_and_logged(): void
    {
        $this->plant('dec07-main-renders.json');

        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::KEY]);
        $this->assertTrue($this->hasLog('info', Dec07::MIGRATION.' '.self::KEY.': matched old state: main render (b7d8521e)'));
        $this->assertSame((new Dec07)->render(self::SLUG), $this->row()->content);
        $this->assertSame(self::READ_TIME, $this->row()->read_time);
    }

    public function test_a_database_that_already_has_the_new_render_is_a_no_op(): void
    {
        $before = $this->snapshot();
        $seeder = new Dec07;
        $seeder->run();

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(GuardedFieldWriter::ALREADY, $seeder->results[self::KEY]);
        $this->assertSame([], $this->warnings());
    }

    public function test_a_drifted_row_is_skipped_and_left_byte_identical(): void
    {
        $this->plant('dec07-live-renders.json');
        $blog = $this->row();
        $blog->forceFill(['content' => $blog->content.'<p>ADMIN-EDIT</p>'])->saveQuietly();
        $before = $this->row()->getAttributes();

        $seeder = new Dec07;
        $seeder->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame('19 Min Read', $after['read_time']);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[self::KEY]);
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.self::KEY.': '.GuardedFieldWriter::MISMATCH.' (content drift)'));
    }

    public function test_an_admin_edit_outside_content_skips_the_row(): void
    {
        $this->plant('dec07-live-renders.json');
        $this->row()->forceFill(['seo_description' => 'ADMIN-SEO'])->saveQuietly();
        $before = $this->row()->getAttributes();

        (new Dec07)->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.self::KEY.': '.GuardedFieldWriter::MISMATCH.' (column drift: seo_description)'));
    }

    public function test_missing_and_duplicate_slugs_are_warned_and_skipped(): void
    {
        $this->plant('dec07-live-renders.json');
        $this->duplicate('blogs', self::SLUG);
        $before = DB::table('blogs')->orderBy('id')->get(['id', 'slug', 'content', 'read_time'])->toArray();

        (new Dec07)->run();

        $this->assertEquals($before, DB::table('blogs')->orderBy('id')->get(['id', 'slug', 'content', 'read_time'])->toArray());
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.self::KEY.': '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)'));

        DB::table('blogs')->whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])->delete();
        $this->logged = [];
        (new Dec07)->run();
        $this->assertTrue($this->hasLog('warning', Dec07::MIGRATION.' '.self::KEY.': '.GuardedFieldWriter::MISMATCH.' (missing row)'));
    }

    public function test_unlisted_rows_and_encyclopedia_entries_are_untouched(): void
    {
        $this->plant('dec07-live-renders.json');
        $blogs = DB::table('blogs')->where('slug', '!=', self::SLUG)->orderBy('id')->get()->toArray();
        $guides = DB::table('educational_guides')->orderBy('id')->get()->toArray();
        $posts = DB::table('education_posts')->orderBy('id')->get()->toArray();

        (new Dec07)->run();

        $this->assertEquals($blogs, DB::table('blogs')->where('slug', '!=', self::SLUG)->orderBy('id')->get()->toArray());
        $this->assertEquals($guides, DB::table('educational_guides')->orderBy('id')->get()->toArray());
        $this->assertEquals($posts, DB::table('education_posts')->orderBy('id')->get()->toArray());
        $this->assertStringNotContainsString('education_posts', (string) file_get_contents(database_path('seeders/EducationalRetatrutideSemaglutideDecember07Seeder.php')));
    }

    public function test_word_count_read_time_and_faq_parity(): void
    {
        $markdown = $this->markdown();
        $this->assertSame(self::WORDS, $this->renderedWordCount($markdown));
        $this->assertSame(self::READ_TIME, ((int) ceil(self::WORDS / 230)).' Min Read');
        $this->assertSame(self::READ_TIME, $this->entry()['read_time']);
        $this->assertSame(self::READ_TIME, $this->row()->read_time);

        $entry = $this->entry();
        $faq = substr($markdown, (int) strpos($markdown, "\n## FAQ"));
        $faq = substr($faq, 0, (int) strpos($faq, "\n## Sources"));
        preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
        $pairs = array_map(fn ($x) => [$x[1], $x[2]], $m);
        $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $entry['faq']['mainEntity']);
        $this->assertSame($schema, $pairs);
        $this->assertSame($entry['faq'], $this->row()->seo_schema[0] ?? null);
    }

    public function test_evidence_note_figures_labels_and_gates(): void
    {
        $markdown = $this->markdown();
        $start = strpos($markdown, "\n### Evidence note: TRANSCEND-T2D-2 figures by dose arm (company-reported, topline, 28 Oct 2026)\n");
        $end = strpos($markdown, "\n### Other registered trials with a semaglutide arm\n");
        $this->assertNotFalse($start);
        $this->assertGreaterThan($start, $end);
        $note = substr($markdown, $start, $end - $start);

        foreach ([
            '| Efficacy estimand at week 80 [company-reported] | Lower retatrutide dose arm | Higher retatrutide dose arm | Semaglutide comparator arm |',
            '| A1C change (average baseline 8.3%) | −2.2% | −2.2% | −1.8% |',
            '| Body-weight change (average baseline 102.4 kg, BMI 36.8) | −19.5% | −20.9% | −9.4% |',
            '| Body-weight change in kilograms | −20.1 kg | −21.5 kg | −9.5 kg |',
            '| Body-weight change in pounds | −44.3 lb | −47.4 lb | −20.9 lb |',
            '| Adverse events as listed by Lilly, % of participants [company-reported] | Lower retatrutide dose arm | Higher retatrutide dose arm | Semaglutide comparator arm |',
            '| Diarrhoea | 28.3% | 32.7% | 26.4% |',
            '| Nausea | 21.2% | 23.8% | 21.3% |',
            '| Constipation | 14.2% | 13.1% | 19.8% |',
            '| Vomiting | 10.2% | 15.0% | 13.2% |',
            '| Dyspepsia | 10.4% | 8.5% | 11.6% |',
            '| Dysesthesia | 4.8% | 6.5% | 2.7% |',
            '| Urinary tract infection | 5.8% | 4.2% | 5.8% |',
            '| Stopped treatment because of an adverse event | 4.8% | 7.9% | 2.7% |',
            'Lilly does not give participant counts or denominators for each arm in the topline disclosure [25].',
            'Lilly describes each as an average.',
            'are only nominal results and were not error-controlled',
            'released no figures for them',
            'topline and have not been peer-reviewed',
            'Reading them side by side does not rank the drugs',
            '"Dose Level 1" and "Dose Level 2"',
            'estimate of 1,250, while Lilly\'s release reports 1,298',
        ] as $needle) {
            $this->assertStringContainsString($needle, $note, $needle);
        }
        $this->assertDoesNotMatchRegularExpression('/\d\s*mg\b|\bup to an average\b|\bgreater\b|\bsuperior(ity)?\b|\bbetter\b|\bbest\b|\bwinner\b|outperform|more effective|\bbeat\b|more than double|buy|price|coupon/i', $note);

        // The new regulatory bullet and the FAQ copy, no mg anywhere in new text.
        $bullet = '- 28 Oct 2026: Lilly announced topline results from the head-to-head Phase 3 trial TRANSCEND-T2D-2 [21] [company-reported]. Lilly\'s 23 July 2026 release says it plans a US submission in Q1 2027 for obesity-related indications [company-reported]; its 28 October TRANSCEND-T2D-2 release gives no submission date, and Lilly\'s 29 October results release [22] does not restate one. The trial readout did not set that date. A plan is not an approval.';
        $this->assertSame(1, substr_count($markdown, $bullet));
        $this->assertDoesNotMatchRegularExpression('/\d\s*mg\b/i', $bullet);
        $this->assertStringContainsString("### Is retatrutide FDA-approved?\n\nNo. As of 7 December 2026, a search of FDA drug-approval records (openFDA Drugs@FDA data, last updated 4 December 2026) found no retatrutide product,", $markdown);
        $this->assertStringNotContainsString('As of 19 October 2026, retatrutide is investigational', $markdown);
        $this->assertStringContainsString("- A search of FDA drug-approval records (openFDA Drugs@FDA data, 19 October 2026) found no retatrutide product. The same search repeated on 7 December 2026 (data last updated 4 December 2026) again found none.", $markdown);
        $this->assertStringContainsString('25. Eli Lilly and Company (company-reported). Lilly Medical Information', $markdown);
        $this->assertStringContainsString('(record last updated 28 September 2026) (record accessed 7 December 2026)', $markdown);
        $this->assertStringNotContainsString('does not reproduce per-arm figures', $markdown);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $markdown);
        }

        $page = $this->get('/blog/'.self::SLUG);
        $page->assertOk();
        $page->assertSee('Evidence note: TRANSCEND-T2D-2 figures by dose arm', false);
        $page->assertSee(self::READ_TIME, false);
    }

    /**
     * @return array<string, array{html: string, read_time: string, sha256: string}>
     */
    private function fixture(string $file): array
    {
        $decoded = json_decode((string) file_get_contents(base_path('tests/fixtures/'.$file)), true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function plant(string $file): void
    {
        foreach ($this->fixture($file) as $slug => $entry) {
            Blog::query()->where('slug', $slug)->firstOrFail()->forceFill([
                'content' => $entry['html'],
                'read_time' => $entry['read_time'],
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

        return $row === null ? '' : $row->content.'|'.$row->read_time.'|'.json_encode($row->seo_schema);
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
