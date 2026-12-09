<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use App\Support\RetatrutideTirzepatideCompareCopy;
use Database\Seeders\EducationalRetatrutideTirzepatideDecember09Seeder as Dec09;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_09_210000 evidence-note update of the blog
 * retatrutide-vs-tirzepatide for Lilly's 7 Dec 2026 TRIUMPH-5 topline
 * release. tests/fixtures holds the accepted old state twice
 * (dec09-t5-live-render.json: the page served on 9 Dec 2026;
 * dec09-t5-main-render.json: the publisher render on main b79a934e). The
 * two are the same bytes. They are guard values only, not page copy.
 */
class EducationalRetatrutideTirzepatideDecember09Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_09_210000_blog_retatrutide_vs_tirzepatide_triumph5_evidence_december_09.php';

    private const SLUG = 'retatrutide-vs-tirzepatide';

    private const OLD_SHA = 'ab316710e2ab01e32db5e38ae1d7663a549010eb96a57977bb1dd80705f1205f';

    private const WORDS = 2375;

    private const READ_TIME = '11 Min Read';

    private const KEY = 'blog:retatrutide-vs-tirzepatide.content';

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
        $files = array_map('basename', glob(database_path('migrations/2026_12_09_210000*.php')) ?: []);
        $this->assertSame([self::MIGRATION], $files);
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('EducationalRetatrutideTirzepatideDecember09Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_09_210000', Dec09::MIGRATION);
        $this->assertSame([self::SLUG], array_keys(Dec09::PAGES));
        $this->assertSame([self::OLD_SHA], array_keys(Dec09::PAGES[self::SLUG]['old']));
        $this->assertSame('7 Min Read', Dec09::PAGES[self::SLUG]['old'][self::OLD_SHA]);

        foreach (['dec09-t5-live-render.json', 'dec09-t5-main-render.json'] as $file) {
            $entry = $this->fixture($file)[self::SLUG];
            $this->assertSame(self::OLD_SHA, $entry['sha256'], $file);
            $this->assertSame(self::OLD_SHA, hash('sha256', $entry['html']), $file);
            $this->assertSame('7 Min Read', $entry['read_time'], $file);
            $this->assertSame(Dec09::OLD_KEY_POINTS_SHA, $this->jsonSha($entry['key_points']), $file);
            $this->assertSame(Dec09::OLD_FAQ_SHA, $this->jsonSha($entry['faq_pairs']), $file);
        }
        $live = $this->fixture('dec09-t5-live-render.json');
        $main = $this->fixture('dec09-t5-main-render.json');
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
        $this->assertSame('Retatrutide vs Tirzepatide: Triple Agonist, Dual Agonist', $entry['h1']);
        $this->assertSame('Retatrutide vs Tirzepatide: Triple Agonist, Dual Agonist', $entry['seo_title']);
        $this->assertSame('Retatrutide vs Tirzepatide: Triple Agonist, Dual Agonist', $entry['og_title']);
        $lede = 'Retatrutide is an investigational triple agonist. Tirzepatide is an approved dual agonist. This note keeps their own trials, weeks, and estimands apart.';
        $this->assertSame($lede, $entry['lede']);
        $this->assertSame($lede, $entry['seo_description']);
        $this->assertSame($lede, $entry['og_description']);
        $this->assertSame(['Retatrutide', 'Tirzepatide', 'TRIUMPH', 'SURMOUNT', 'Estimands'], $entry['tags']);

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
            'EducationalRetatrutideTirzepatideDecember09Seeder.php',
        ], $hits, 'only the 6 Oct publish migration and this batch\'s own seeder name this slug');
    }

    public function test_old_state_row_is_updated_logs_the_match_and_a_second_run_writes_nothing(): void
    {
        $this->plant('dec09-t5-live-render.json');
        $id = $this->row()->id;

        $seeder = new Dec09;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::KEY]);
        $this->assertTrue($this->hasLog('info', Dec09::MIGRATION.' '.self::KEY.': matched old state: live and main render (ab316710)'));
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
        $this->plant('dec09-t5-main-render.json');

        $seeder = new Dec09;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::KEY]);
        $this->assertSame((new Dec09)->render(self::SLUG), $this->row()->content);
        $this->assertSame(self::READ_TIME, $this->row()->read_time);
    }

    public function test_title_and_seo_columns_are_byte_identical_after_the_update(): void
    {
        $this->plant('dec09-t5-live-render.json');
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
        $this->plant('dec09-t5-live-render.json');
        $blog = $this->row();
        $blog->forceFill(['content' => $blog->content.'<p>ADMIN-EDIT</p>'])->saveQuietly();
        $before = $this->row()->getAttributes();

        $seeder = new Dec09;
        $seeder->run();

        $after = $this->row()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame('7 Min Read', $after['read_time']);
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
            $this->plant('dec09-t5-live-render.json');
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
        $this->plant('dec09-t5-live-render.json');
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
        $this->plant('dec09-t5-live-render.json');
        $reordered = array_map(fn (array $q) => [
            'acceptedAnswer' => ['text' => $q['acceptedAnswer']['text'], '@type' => 'Answer'],
            'name' => $q['name'],
            '@type' => 'Question',
        ], $this->row()->seo_schema[0]['mainEntity']);
        $block = $this->row()->seo_schema[0];
        $block = ['mainEntity' => $reordered, '@id' => $block['@id'], '@type' => 'FAQPage', '@context' => $block['@context']];
        $this->row()->forceFill(['seo_schema' => [$block], 'key_points' => array_values($this->fixture('dec09-t5-live-render.json')[self::SLUG]['key_points'])])->saveQuietly();
        $this->logged = [];

        $seeder = new Dec09;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[self::KEY]);
    }

    public function test_missing_and_duplicate_slugs_are_warned_and_skipped(): void
    {
        $this->plant('dec09-t5-live-render.json');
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
        $this->plant('dec09-t5-live-render.json');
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
        $this->plant('dec09-t5-live-render.json');
        $blogs = DB::table('blogs')->where('slug', '!=', self::SLUG)->orderBy('id')->get()->toArray();
        $guides = DB::table('educational_guides')->orderBy('id')->get()->toArray();
        $posts = DB::table('education_posts')->orderBy('id')->get()->toArray();

        (new Dec09)->run();

        $this->assertEquals($blogs, DB::table('blogs')->where('slug', '!=', self::SLUG)->orderBy('id')->get()->toArray());
        $this->assertEquals($guides, DB::table('educational_guides')->orderBy('id')->get()->toArray());
        $this->assertEquals($posts, DB::table('education_posts')->orderBy('id')->get()->toArray());
        $this->assertStringNotContainsString('education_posts', (string) file_get_contents(database_path('seeders/EducationalRetatrutideTirzepatideDecember09Seeder.php')));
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
        $this->assertSame('Has TRIUMPH-5 already compared retatrutide with tirzepatide?', $names[3]);
        $this->assertStringContainsString('7 December 2026', $answers[3]);
        $this->assertStringContainsString('[company-reported]', $answers[3]);
        $this->assertStringContainsString('not been peer-reviewed or fully published', $answers[3]);
        $this->assertStringContainsString('9 December 2026', $answers[3]);
        $this->assertStringNotContainsString('No TRIUMPH-5 percent is used', $answers[3]);
        $this->assertStringNotContainsString('5 October 2026', $answers[3]);
        $this->assertDoesNotMatchRegularExpression('/superior|beat|better|best|winner|outperform|greater|more effective|\bmg\b/i', $answers[3]);
        $this->assertDoesNotMatchRegularExpression('/\d\s*%|\blbs?\b|\bkg\b|\b863\b/i', $answers[3]);
        $this->assertStringContainsString('company-reported', implode(' ', $entry['key_points']));
        $this->assertStringNotContainsString('no results in the record checked on 5 October 2026', implode(' ', $entry['key_points']));
        $this->assertDoesNotMatchRegularExpression('/\d\s*%|superior|beat|better|winner/i', end($entry['key_points']));

        $page = $this->get('/blog/'.self::SLUG);
        $page->assertOk();
        $page->assertSee('Has TRIUMPH-5 already compared retatrutide with tirzepatide?', false);
        $page->assertSee(self::READ_TIME, false);
    }

    public function test_evidence_note_figures_labels_and_gates(): void
    {
        $markdown = $this->markdown();
        $start = strpos($markdown, "\n## TRIUMPH-5 is retatrutide against tirzepatide, topline only\n");
        $end = strpos($markdown, "\n## Why these percents cannot be combined\n");
        $this->assertNotFalse($start);
        $this->assertGreaterThan($start, $end);
        $note = substr($markdown, $start, $end - $start);

        foreach ([
            '| Efficacy estimand at week 80 [company-reported] | Retatrutide arm | Tirzepatide (Zepbound) arm |',
            '(primary endpoint; average baseline 120.8 kg, BMI 42.4) | −25.7% | −20.3% |',
            '| Body-weight change in kilograms | −30.8 kg | −24.0 kg |',
            '| Body-weight change in pounds | −67.9 lb | −52.9 lb |',
            '(key secondary endpoint; average baseline 122.7 kg, BMI 43.3) | −28.9% | −23.5% |',
            '| Same group, in kilograms and pounds | −35.1 kg (−77.4 lb) | −28.2 kg (−62.2 lb) |',
            '(key secondary endpoint; average baseline 119.0 kg, BMI 41.6) | −22.8% | −17.3% |',
            '| Same group, in kilograms and pounds | −26.8 kg (−59.1 lb) | −20.2 kg (−44.5 lb) |',
            '(additional secondary endpoint, nominal) | 50.0% | 32.7% |',
            '(additional secondary endpoint, nominal) | 18.6% | 9.2% |',
            '| Adverse events as listed by Lilly, % of participants [company-reported] | Retatrutide arm | Tirzepatide (Zepbound) arm |',
            '| Nausea | 34.2% | 31.8% |',
            '| Diarrhea | 33.0% | 26.9% |',
            '| Vomiting | 18.6% | 13.7% |',
            '| Constipation | 18.1% | 19.7% |',
            '| Decreased appetite | 11.2% | 7.7% |',
            '| Dysesthesia | 9.1% | 2.6% |',
            '| Urinary tract infection | 7.0% | 3.9% |',
            '| Hypotension | 5.6% | 2.8% |',
            '| Stopped treatment because of an adverse event | 7.9% | 3.9% |',
            'Lilly describes each weight figure as an average.',
            'nominal p<0.001',
            'not controlled for family-wise type 1 error',
            'gives no p-values, confidence intervals or estimated treatment differences',
            'efficacy estimand',
            'The release gives no treatment-regimen results.',
            'a maximum tolerated dose',
            'This note does not repeat those doses.',
            'The registry lists participant and investigator masking, so the trial is not open-label.',
            '863 participants',
            'estimate of 800',
            'released no figures for them',
            'The release gives no participant counts or denominators for each arm',
            'A plan is not an approval.',
            'by Q1 2027',
            'has not been approved by the FDA or any regulatory agency anywhere in the world',
        ] as $needle) {
            $this->assertStringContainsString($needle, $note, $needle);
        }

        // No visible "superior" in the evidence note: Lilly's claim is paraphrased neutrally.
        $this->assertSame(0, preg_match_all('/superior/i', $note));
        $this->assertDoesNotMatchRegularExpression('/\d\s*mg\b|\bsuperior(ity)?\b|\bgreater\b|\bbetter\b|\bbest\b|\bwinner\b|outperform|more effective|\bbeat\b|more than double|\bprice|\bcoupon|\byou should\b/i', $note);
        $this->assertStringContainsString('Lilly says retatrutide met the primary and all key secondary endpoints versus Zepbound [company-reported].', $note);
        $this->assertStringNotContainsString('That quotation is', $note);
        $this->assertStringContainsString('Stopping treatment because of an adverse event was higher in the retatrutide arm (7.9%) than in the tirzepatide (Zepbound) arm (3.9%).', $note);
        $this->assertStringContainsString('This is not a full safety profile.', $note);
        $this->assertStringContainsString('citing the totality of data from the TRIUMPH clinical development program', $note);
        $this->assertStringContainsString('showed larger improvements than Zepbound across certain cardiovascular risk factors', $note);
        $this->assertStringNotContainsString('Endpoints and', $note);
        $this->assertDoesNotMatchRegularExpression('/purporting to sell/i', $note);
        $this->assertDoesNotMatchRegularExpression('/up to \d+\s*mg|\d+\s*mg\b/i', $note);

        // Stale TRIUMPH-5 statuses are gone from the whole body.
        $this->assertStringNotContainsString('No TRIUMPH-5 percent is used here', $markdown);
        $this->assertStringNotContainsString('A direct comparison is registered, not reported', $markdown);
        $this->assertStringNotContainsString('It has not.', $markdown);
        $this->assertStringNotContainsString('Record retrieved 5 October 2026. No results posted in that record.', $markdown);
        $this->assertStringContainsString('11. Eli Lilly and Company (company-reported). Press release on TRIUMPH-5 topline results, 7 December 2026. [investor.lilly.com](https://investor.lilly.com/news-releases/news-release-details/lillys-retatrutide-first-therapy-deliver-superior-weight-loss-vs)', $markdown);
        $this->assertDoesNotMatchRegularExpression('~(?<![(\\]])https://investor\\.lilly\\.com/\\S*superior~', $markdown);
        $this->assertStringContainsString('Record last updated 20 July 2026; retrieved 9 December 2026', $markdown);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $markdown);
        }

        $page = $this->get('/blog/'.self::SLUG);
        $page->assertOk();
        $page->assertSee('TRIUMPH-5 is retatrutide against tirzepatide, topline only', false);
    }

    public function test_compare_page_note_is_dated_neutral_and_has_no_figures(): void
    {
        $copy = RetatrutideTirzepatideCompareCopy::forSlug(self::SLUG);
        $this->assertNotNull($copy);
        $notes = $copy['evidence']['notes'];
        $this->assertCount(3, $notes);
        $note = $notes[2];
        $visible = preg_replace('/\[(?:company-reported|\d+)\]/', '', $note);
        $words = preg_match_all('/\S+/', (string) $visible);
        $this->assertGreaterThanOrEqual(50, $words);
        $this->assertLessThanOrEqual(90, $words);
        $this->assertStringContainsString('Lilly reported topline results from TRIUMPH-5 (NCT06662383), a head-to-head Phase 3 trial of retatrutide versus tirzepatide', $note);
        $this->assertStringContainsString('on 7 December 2026 [company-reported]', $note);
        $this->assertStringContainsString('have not been peer-reviewed or published', $note);
        $this->assertStringContainsString('9 December 2026', $note);
        $this->assertStringContainsString('Retatrutide is investigational and not approved.', $note);
        $this->assertDoesNotMatchRegularExpression('/\d\s*%|\bmg\b|\bsuperior(ity)?\b|\bbeat|\bbetter\b|\bbest\b|\bwinner\b|outperform|greater|more effective|price|buy|coupon|cheap/i', $note);
        $this->assertStringNotContainsString('19 October 2026', implode("\n", $notes));
        $this->assertStringNotContainsString('no results posted', implode("\n", $notes));
        $this->assertStringNotContainsString('/blog/', $note);
        $last = end($copy['evidence']['sources']);
        $this->assertSame('https://investor.lilly.com/news-releases/news-release-details/lillys-retatrutide-first-therapy-deliver-superior-weight-loss-vs', $last['url']);
        $this->assertStringContainsString('company-reported', $last['title']);
        $this->assertCount(12, $copy['evidence']['sources']);
        // The compare FAQ pair stays the same two OSA Q&As, with no TRIUMPH-5 text.
        $this->assertCount(2, $copy['faqs']);
        $this->assertStringNotContainsString('TRIUMPH-5', json_encode($copy['faqs']) ?: '');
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
