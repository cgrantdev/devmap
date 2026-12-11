<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\EducationalGuide;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EducationalFreshnessDecember9Seeder as Dec9;
use Database\Seeders\EducationalFreshnessNovember30Seeder as Nov30;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 2026_12_09_200000 freshness update of the compounded-vs-RUO guide: a dated
 * section on two FDA statements about retatrutide (a warning letter dated
 * 24 Nov 2026, described and not linked, and FDA's drug-alerts page current as
 * of 2 Dec 2026) and sources 23 to 25. tests/fixtures/dec09-compounded-main-render.json
 * holds the main b79a934e publisher render (sha256 aee17e31...9ff7, byte-identical
 * to the live content read on 9 Dec 2026), the only accepted old state.
 */
class EducationalFreshnessDecember9Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_09_200000_guides_freshness_december_9.php';

    private const SLUG = 'compounded-vs-ruo-peptides';

    private const OLD_SHA = 'aee17e319145dcdd374d9da5cdd8a5b2d879d220441b8d7302bb6b5f4b399ff7';

    private const HEADING = '## FDA on retatrutide in compounding and research-labelled products: as of 9 December 2026';

    private const WORDS = 4253;

    private const READ_TIME = '19 Min Read';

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

    public function test_migration_slot_and_old_render_hash_are_pinned(): void
    {
        // 200000 is this guide's Page Author slot for 9 Dec. 100000 is the vendor-sync migration; 1xxxxx of other dates is Encyclopedia Author's range.
        $files = glob(database_path('migrations/2026_12_09_200000*.php')) ?: [];
        $this->assertSame([self::MIGRATION], array_map('basename', $files));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('EducationalFreshnessDecember9Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_09_200000', Dec9::MIGRATION);
        $this->assertSame([self::SLUG], array_keys(Dec9::PAGES));
        $this->assertSame([self::OLD_SHA => '17 Min Read'], Dec9::PAGES[self::SLUG]['old']);

        foreach ($this->fixture('dec09-compounded-main-render.json') as $slug => $entry) {
            $sha = hash('sha256', $entry['html']);
            $this->assertSame(self::SLUG, $slug);
            $this->assertSame(self::OLD_SHA, $sha, $slug);
            $this->assertSame($entry['sha256'], $sha, $slug);
            $this->assertSame('17 Min Read', $entry['read_time'], $slug);
            $this->assertNotSame($sha, hash('sha256', (new Dec9)->render($slug)), $slug);
        }
    }

    public function test_live_state_row_is_updated_and_a_second_run_writes_nothing(): void
    {
        $this->plant('dec09-compounded-main-render.json');
        $id = $this->row(self::SLUG)->id;

        $seeder = new Dec9;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $catalog = $this->catalog();
        $key = $this->key(self::SLUG);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key]);
        $this->assertTrue($this->hasLog('info', Dec9::MIGRATION.' '.$key.': updated'));
        $row = $this->row(self::SLUG);
        $this->assertSame($id, $row->id);
        $this->assertSame((new Dec9)->render(self::SLUG), $row->content);
        $this->assertSame(self::READ_TIME, $row->reading_time);
        $this->assertSame(collect($catalog)->firstWhere('slug', self::SLUG)['faq'], $row->seo_schema[0] ?? null);

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Dec9;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key]);
        $this->assertTrue($this->hasLog('info', Dec9::MIGRATION.' '.$key.': already current'));
    }

    public function test_when_30_nov_has_not_run_it_runs_first_and_9_dec_is_a_no_op(): void
    {
        // A database still holding the e052faff render: 2026_11_30_200000 runs
        // first, publishes the current copy, and 9 Dec then finds the row current.
        $this->plant('nov30-main-renders.json', self::SLUG);
        (new Nov30)->run();
        $before = $this->snapshot();

        $seeder = new Dec9;
        $seeder->run();

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(GuardedFieldWriter::ALREADY, $seeder->results[$this->key(self::SLUG)]);
        $this->assertSame(self::READ_TIME, $this->row(self::SLUG)->reading_time);
        $this->assertSame([], $this->warnings());
    }

    public function test_a_drifted_row_is_skipped_and_left_byte_identical(): void
    {
        $this->plant('dec09-compounded-main-render.json');
        $guide = $this->row(self::SLUG);
        $guide->forceFill(['content' => $guide->content.'<p>ADMIN-EDIT</p>'])->saveQuietly();
        $before = $this->row(self::SLUG)->getAttributes();

        $seeder = new Dec9;
        $seeder->run();

        $after = $this->row(self::SLUG)->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame('17 Min Read', $after['reading_time']);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key(self::SLUG)]);
        $this->assertTrue($this->hasLog('warning', Dec9::MIGRATION.' '.$this->key(self::SLUG).': '.GuardedFieldWriter::MISMATCH.' (content drift)'));
    }

    public function test_an_admin_edit_outside_content_skips_the_row(): void
    {
        $this->plant('dec09-compounded-main-render.json');
        $this->row(self::SLUG)->forceFill(['seo_page_title' => 'ADMIN-SEO'])->saveQuietly();
        $before = $this->row(self::SLUG)->getAttributes();

        (new Dec9)->run();

        $after = $this->row(self::SLUG)->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec9::MIGRATION.' '.$this->key(self::SLUG).': '.GuardedFieldWriter::MISMATCH.' (column drift: seo_page_title)'));
    }

    public function test_column_comparison_ignores_key_order_but_not_values_or_list_order(): void
    {
        $normalize = new ReflectionMethod(Dec9::class, 'normalize');
        $seeder = new Dec9;
        $a = $normalize->invoke($seeder, ['b' => 1, 'a' => ['y' => 2, 'x' => [3, 1]]]);
        $b = $normalize->invoke($seeder, ['a' => ['x' => [3, 1], 'y' => 2], 'b' => 1]);
        $c = $normalize->invoke($seeder, ['a' => ['x' => [1, 3], 'y' => 2], 'b' => 1]);
        $this->assertSame(json_encode($a), json_encode($b));
        $this->assertNotSame(json_encode($a), json_encode($c));
        $this->assertSame('x', $normalize->invoke($seeder, 'x'));
        $this->assertNull($normalize->invoke($seeder, null));
    }

    public function test_missing_and_duplicate_slugs_are_warned_and_skipped(): void
    {
        $this->plant('dec09-compounded-main-render.json');
        $this->duplicate('educational_guides', self::SLUG);
        $before = DB::table('educational_guides')->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray();

        (new Dec9)->run();

        $this->assertEquals($before, DB::table('educational_guides')->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray());
        $this->assertTrue($this->hasLog('warning', Dec9::MIGRATION.' guide:'.self::SLUG.'.content: '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)'));

        DB::table('educational_guides')->where('slug', self::SLUG.' ')->delete();
        EducationalGuide::where('slug', self::SLUG)->delete();
        $this->logged = [];
        (new Dec9)->run();
        $this->assertTrue($this->hasLog('warning', Dec9::MIGRATION.' guide:'.self::SLUG.'.content: '.GuardedFieldWriter::MISMATCH.' (missing row)'));
        $this->assertSame(0, EducationalGuide::where('slug', self::SLUG)->count());
    }

    public function test_unlisted_guides_blogs_and_encyclopedia_entries_are_untouched(): void
    {
        $this->plant('dec09-compounded-main-render.json');
        $guides = DB::table('educational_guides')->whereNotIn('slug', array_keys(Dec9::PAGES))->orderBy('id')->get()->toArray();
        $blogs = DB::table('blogs')->orderBy('id')->get()->toArray();
        $posts = DB::table('education_posts')->orderBy('id')->get()->toArray();

        (new Dec9)->run();

        $this->assertEquals($guides, DB::table('educational_guides')->whereNotIn('slug', array_keys(Dec9::PAGES))->orderBy('id')->get()->toArray());
        $this->assertEquals($blogs, DB::table('blogs')->orderBy('id')->get()->toArray());
        $this->assertEquals($posts, DB::table('education_posts')->orderBy('id')->get()->toArray());
        $this->assertStringNotContainsString('education_posts', (string) file_get_contents(database_path('seeders/EducationalFreshnessDecember9Seeder.php')));
    }

    public function test_word_count_and_read_time_match_the_9_dec_pin(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::SLUG.'.md'));
        $words = $this->renderedWordCount($markdown);
        $this->assertSame(self::WORDS, $words);
        $this->assertSame(self::READ_TIME, ((int) ceil($words / 230)).' Min Read');
        $this->assertSame(self::READ_TIME, collect($this->catalog())->firstWhere('slug', self::SLUG)['read_time']);
        $this->assertSame(self::READ_TIME, $this->row(self::SLUG)->reading_time);
    }

    public function test_faq_is_unchanged_and_matches_the_publisher_and_json_ld(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::SLUG.'.md'));
        $entry = collect($this->catalog())->firstWhere('slug', self::SLUG);
        $faq = substr($markdown, (int) strpos($markdown, "\n## FAQ"));
        $faq = substr($faq, 0, (int) strpos($faq, "\n## Sources"));
        preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
        $pairs = array_map(fn ($x) => [$x[1], $x[2]], $m);
        $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $entry['faq']['mainEntity']);
        $this->assertSame($schema, $pairs);
        $this->assertCount(6, $pairs);
        $this->assertStringNotContainsString('retatrutide', strtolower($faq));
        $this->assertSame($entry['faq'], $this->row(self::SLUG)->seo_schema[0] ?? null);
    }

    public function test_section_is_dated_framed_and_placed(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::SLUG.'.md'));
        $this->assertSame(1, substr_count($markdown, "\n".self::HEADING."\n"));
        // Order: Litigation context, this section, FAQ, Sources.
        $litigation = strpos($markdown, "\n## Litigation context: Eli Lilly's retatrutide suits\n");
        $this->assertNotFalse($litigation);
        $this->assertLessThan(strpos($markdown, self::HEADING), $litigation);
        $this->assertLessThan(strpos($markdown, "\n## FAQ\n"), strpos($markdown, self::HEADING));

        $section = $this->section($markdown, self::HEADING);
        $body = trim($section);
        $words = preg_match_all('/\S+/', $body);
        $this->assertGreaterThanOrEqual(200, $words);
        $this->assertLessThanOrEqual(350, $words);
        foreach ([
            'As of 9 December 2026, FDA has published two statements on retatrutide',
            'Retatrutide is not among the six peptides in the HHS Office of the Secretary\'s non-binding draft [1][2] [primary].',
            'They are not a legal opinion from Peptidemap on any product, seller or buyer.',
            '**FDA warning letter dated 24 November 2026.**',
            'sent a warning letter to a business whose website offered compounded drug products, including retatrutide [23] [primary] (not linked).',
            '"Your compounded retatrutide drug products fail to meet the conditions of sections 503A and 503B."',
            '"is not the subject of an applicable USP or NF monograph, is not a component of an FDA-approved human drug, and does not appear on the 503A bulks list."',
            '"does not appear on the 503B bulks list, and is not used to compound a drug that appears on the drug shortage list" [23].',
            'A warning letter states FDA\'s position to one recipient and is not a court ruling.',
            'FDA\'s warning-letters index lists other letters that mention retatrutide, which this guide does not summarise [25] [primary].',
            '**FDA page current as of 2 December 2026.**',
            '"FDA\'s Concerns with Unapproved GLP-1 Drugs Used for Weight Loss"',
            '"Retatrutide and cagrilintide cannot be used in compounding under federal law" [24] [primary].',
            '"Versions sold falsely for research purposes or not for human consumption,"',
            '"has warned companies that have illegally sold unapproved drugs containing semaglutide, tirzepatide, retatrutide, survodutide or mazdutide that are falsely labeled \'for research purposes\' or \'not for human consumption.\'"',
            '"These products have been sold directly to consumers for human use with dosing instructions" [24].',
            '"adverse events reports, including reports of death, describing consumers who used retatrutide products, including products labeled as for research or not for human use" [24].',
            'The page does not say retatrutide caused them.',
        ] as $needle) {
            $this->assertSame(1, substr_count($section, $needle), $needle);
        }
        // The 503A bulks list is named only inside FDA's quoted words; the section does not describe its process or issuer.
        $this->assertSame(1, substr_count($section, '503A bulks list'));
        $this->assertStringNotContainsString('OASH', $section);
        $this->assertStringNotContainsString('HHS/FDA', $section);
        // No cross-link: the legality guide link stays in the state-law note only.
        $this->assertStringNotContainsString('](/guides/', $section);
    }

    public function test_sources_23_to_25_are_present_once_with_the_letter_not_linked(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::SLUG.'.md'));
        foreach (['23.', '24.', '25.'] as $ref) {
            $this->assertSame(1, preg_match_all('/^'.preg_quote($ref, '/').' /m', $markdown), $ref);
        }
        preg_match('/^23\. .+$/m', $markdown, $s23);
        $this->assertSame(
            '23. U.S. FDA, Center for Drug Evaluation and Research, warning letter dated 24 Nov 2026 to a business whose website offered compounded drug products, including retatrutide, read 9 Dec 2026 (not linked; the page address contains the recipient\'s name). [primary]',
            $s23[0]
        );
        $this->assertStringNotContainsString('http', $s23[0]);
        preg_match('/^24\. .+$/m', $markdown, $s24);
        $this->assertStringContainsString('https://www.fda.gov/drugs/drug-alerts-and-statements/fdas-concerns-unapproved-glp-1-drugs-used-weight-loss', $s24[0]);
        $this->assertStringContainsString('content current as of 2 Dec 2026', $s24[0]);
        preg_match('/^25\. .+$/m', $markdown, $s25);
        $this->assertStringContainsString('(not linked; lists recipients). [primary]', $s25[0]);
        $this->assertStringNotContainsString('http', $s25[0]);
        // Sources 1 to 22 are unchanged, 23 to 25 are the 9 Dec additions and 26 is the 10 Dec ABC News source, 26 in all.
        $this->assertSame(26, preg_match_all('/^\d+\. /m', substr($markdown, (int) strpos($markdown, "\n## Sources"))));
        // The only link into the warning-letters area is the index page itself.
        preg_match_all('~fda\.gov/inspections-compliance-enforcement-and-criminal-investigations/warning-letters/\S*~', $markdown, $deep);
        $this->assertSame([], $deep[0]);
    }

    public function test_rendered_page_passes_the_content_gates(): void
    {
        $forbidden = [
            'HHS/FDA', 'grey market', 'gray market', 'grey-market', 'gray-market',
            // The warning-letter recipient is described, never named, and the letter is never linked.
            // Recipient name, dba, people and reference number, base64-encoded so this file does not repeat them.
            ...array_map(fn ($b) => base64_decode($b), ['U2lhdm9zaA==', 'RHJCcmFpblJY', 'ZHJicmFpbnJ4', 'U2FyYSA=', 'TmFydmVy', 'NzM2NDkw', 'TUFSQ1M=']),
            // Other recipients FDA's index lists for 24 Nov 2026, base64-encoded so this file does not repeat them.
            ...array_map(fn ($b) => base64_decode($b), ['Q2FsaWZvcm5pYSBUcmlt', 'VGVhbSBXZWxsY29yZQ==', 'U2NyaXB0IFNvbHV0aW9ucw==', 'UmVtZWR5IFJlYWxt', 'Q29uY2llcmdlIFNlcnZpY2Vz']),
            // The digest's unverified seller-count claim is not used.
            'four other', 'other sellers',
            '/workspace/',
        ];
        $this->plant('dec09-compounded-main-render.json');
        (new Dec9)->run();
        $this->get('/guides/'.self::SLUG)->assertOk()->assertSee(self::READ_TIME);
        $html = html_entity_decode((string) $this->row(self::SLUG)->content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('As of 9 December 2026', $html);
        foreach ($forbidden as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $html, $needle);
        }
        $text = strip_tags((string) $this->row(self::SLUG)->content);
        $this->assertDoesNotMatchRegularExpression('/\d\s?mg\b/i', $text);
        $this->assertDoesNotMatchRegularExpression('/\d\s?mL\b/', $text);
        // The new section carries no numbers other than dates, section numbers and source markers.
        $section = $this->section((string) file_get_contents(resource_path('content/educational/'.self::SLUG.'.md')), self::HEADING);
        $this->assertDoesNotMatchRegularExpression('/%|percent/i', $section);
        // Promotional, comparative and advice wording is gated on the new section; the older sections quote ASHP and others.
        $this->assertDoesNotMatchRegularExpression('/\\b(best|better|superior|recommend\\w*|should|buy|purchase\w*|sourc\\w+|safe to)\\b/i', $section);
    }

    /** @return array<string, array{html: string, read_time: string, sha256: string}> */
    private function fixture(string $file): array
    {
        $decoded = json_decode((string) file_get_contents(base_path('tests/fixtures/'.$file)), true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function plant(string $file, ?string $only = null): void
    {
        foreach ($this->fixture($file) as $slug => $entry) {
            if ($only !== null && $slug !== $only) {
                continue;
            }
            $this->row($slug)->forceFill([
                'content' => $entry['html'],
                'reading_time' => $entry['read_time'],
            ])->saveQuietly();
        }
    }

    private function section(string $markdown, string $heading): string
    {
        $start = strpos($markdown, "\n".$heading."\n");
        $this->assertNotFalse($start, $heading);
        $rest = substr($markdown, $start + strlen($heading) + 2);
        $end = preg_match('/^## /m', $rest, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : strlen($rest);

        return substr($rest, 0, $end);
    }

    /** @return list<array<string, mixed>> */
    private function catalog(): array
    {
        return (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
    }

    private function row(string $slug): EducationalGuide
    {
        return EducationalGuide::query()->where('slug', $slug)->firstOrFail();
    }

    private function key(string $slug): string
    {
        return 'guide:'.$slug.'.content';
    }

    /** @return array<string, int> */
    private function ids(): array
    {
        $ids = [];
        foreach (array_keys(Dec9::PAGES) as $slug) {
            $ids[$slug] = $this->row($slug)->id;
        }

        return $ids;
    }

    /** @return array<string, string|null> */
    private function snapshot(): array
    {
        $out = [];
        foreach (array_keys(Dec9::PAGES) as $slug) {
            $row = EducationalGuide::query()->where('slug', $slug)->first();
            $out[$slug] = $row === null ? null : $row->content.'|'.$row->reading_time.'|'.json_encode($row->seo_schema);
        }

        return $out;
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
