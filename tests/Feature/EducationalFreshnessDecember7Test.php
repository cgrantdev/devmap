<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\EducationalGuide;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EducationalFreshnessDecember7Seeder as Dec7;
use Database\Seeders\EducationalFreshnessNovember30Seeder as Nov30;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 2026_12_07_200000 freshness update of the legality guide: a dated China
 * import and export rules section, one press-reported laboratory line in the
 * Australia section and sources 9a to 9d. tests/fixtures/dec07-legality-main-render.json
 * holds the main 1487dc90 publisher render (sha256 5358474f...ff384, equal
 * to the live content read on 7 Dec 2026), the only accepted old state.
 */
class EducationalFreshnessDecember7Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_07_200000_guides_freshness_december_7.php';

    private const LEGALITY = 'peptide-legality-fda-ruo-compounding';

    private const OLD_SHA = '5358474fb4228a40b672d5f630bc3905d0c0bf9bbd63beee18ac78e1270ff384';

    private const CHINA = '## Outside the U.S.: China import and export rules (1 December 2026)';

    /** @var array<string, array{0: int, 1: string}> */
    private const EXPECTED = [
        self::LEGALITY => [10951, '48 Min Read'],
    ];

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
        // 200000 is this guide's Page Author slot. 210000, 220000 and 230000 are the TRANSCEND, USP <905> and COA home-kits refreshes already on main; 1xxxxx is Encyclopedia Author's range.
        $files = glob(database_path('migrations/2026_12_07_200000*.php')) ?: [];
        $this->assertSame([self::MIGRATION], array_map('basename', $files));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('EducationalFreshnessDecember7Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_07_200000', Dec7::MIGRATION);
        $this->assertSame([self::LEGALITY], array_keys(Dec7::PAGES));
        $this->assertSame([self::OLD_SHA => '39 Min Read'], Dec7::PAGES[self::LEGALITY]['old']);

        foreach ($this->fixture('dec07-legality-main-render.json') as $slug => $entry) {
            $sha = hash('sha256', $entry['html']);
            $this->assertSame(self::OLD_SHA, $sha, $slug);
            $this->assertSame($entry['sha256'], $sha, $slug);
            $this->assertSame('39 Min Read', $entry['read_time'], $slug);
            $this->assertNotSame($sha, hash('sha256', (new Dec7)->render($slug)), $slug);
        }
    }

    public function test_live_state_row_is_updated_and_a_second_run_writes_nothing(): void
    {
        $this->plant('dec07-legality-main-render.json');
        $ids = $this->ids();

        $seeder = new Dec7;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $catalog = $this->catalog();
        $key = $this->key(self::LEGALITY);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key]);
        $this->assertTrue($this->hasLog('info', Dec7::MIGRATION.' '.$key.': updated'));
        $row = $this->row(self::LEGALITY);
        $this->assertSame($ids[self::LEGALITY], $row->id);
        $this->assertSame((new Dec7)->render(self::LEGALITY), $row->content);
        $this->assertSame('48 Min Read', $row->reading_time);
        $this->assertSame(collect($catalog)->firstWhere('slug', self::LEGALITY)['faq'], $row->seo_schema[0] ?? null);

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Dec7;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key]);
        $this->assertTrue($this->hasLog('info', Dec7::MIGRATION.' '.$key.': already current'));
    }

    public function test_when_30_nov_has_not_run_it_runs_first_and_7_dec_is_a_no_op(): void
    {
        // A database still holding the e052faff render: 2026_11_30_200000 runs
        // first, publishes the current sources, and 7 Dec then finds the row current.
        $this->plant('nov30-main-renders.json');
        (new Nov30)->run();
        $before = $this->snapshot();

        $seeder = new Dec7;
        $seeder->run();

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(GuardedFieldWriter::ALREADY, $seeder->results[$this->key(self::LEGALITY)]);
        $this->assertSame('48 Min Read', $this->row(self::LEGALITY)->reading_time);
        $this->assertSame([], $this->warnings());
    }

    public function test_a_drifted_row_is_skipped_and_left_byte_identical(): void
    {
        $this->plant('dec07-legality-main-render.json');
        $guide = $this->row(self::LEGALITY);
        $guide->forceFill(['content' => $guide->content.'<p>ADMIN-EDIT</p>'])->saveQuietly();
        $before = $this->row(self::LEGALITY)->getAttributes();

        $seeder = new Dec7;
        $seeder->run();

        $after = $this->row(self::LEGALITY)->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame('39 Min Read', $after['reading_time']);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key(self::LEGALITY)]);
        $this->assertTrue($this->hasLog('warning', Dec7::MIGRATION.' '.$this->key(self::LEGALITY).': '.GuardedFieldWriter::MISMATCH.' (content drift)'));
    }

    public function test_an_admin_edit_outside_content_skips_the_row(): void
    {
        $this->plant('dec07-legality-main-render.json');
        $this->row(self::LEGALITY)->forceFill(['seo_page_title' => 'ADMIN-SEO'])->saveQuietly();
        $before = $this->row(self::LEGALITY)->getAttributes();

        (new Dec7)->run();

        $after = $this->row(self::LEGALITY)->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec7::MIGRATION.' '.$this->key(self::LEGALITY).': '.GuardedFieldWriter::MISMATCH.' (column drift: seo_page_title)'));
    }

    public function test_column_comparison_ignores_key_order_but_not_values_or_list_order(): void
    {
        $normalize = new ReflectionMethod(Dec7::class, 'normalize');
        $seeder = new Dec7;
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
        $this->plant('dec07-legality-main-render.json');
        $this->duplicate('educational_guides', self::LEGALITY);
        $before = DB::table('educational_guides')->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray();

        (new Dec7)->run();

        $this->assertEquals($before, DB::table('educational_guides')->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray());
        $this->assertTrue($this->hasLog('warning', Dec7::MIGRATION.' guide:'.self::LEGALITY.'.content: '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)'));

        DB::table('educational_guides')->where('slug', self::LEGALITY.' ')->delete();
        EducationalGuide::where('slug', self::LEGALITY)->delete();
        $this->logged = [];
        (new Dec7)->run();
        $this->assertTrue($this->hasLog('warning', Dec7::MIGRATION.' guide:'.self::LEGALITY.'.content: '.GuardedFieldWriter::MISMATCH.' (missing row)'));
        $this->assertSame(0, EducationalGuide::where('slug', self::LEGALITY)->count());
    }

    public function test_unlisted_guides_blogs_and_encyclopedia_entries_are_untouched(): void
    {
        $this->plant('dec07-legality-main-render.json');
        $guides = DB::table('educational_guides')->whereNotIn('slug', array_keys(Dec7::PAGES))->orderBy('id')->get()->toArray();
        $blogs = DB::table('blogs')->orderBy('id')->get()->toArray();
        $posts = DB::table('education_posts')->orderBy('id')->get()->toArray();

        (new Dec7)->run();

        $this->assertEquals($guides, DB::table('educational_guides')->whereNotIn('slug', array_keys(Dec7::PAGES))->orderBy('id')->get()->toArray());
        $this->assertEquals($blogs, DB::table('blogs')->orderBy('id')->get()->toArray());
        $this->assertEquals($posts, DB::table('education_posts')->orderBy('id')->get()->toArray());
        $this->assertStringNotContainsString('education_posts', (string) file_get_contents(database_path('seeders/EducationalFreshnessDecember7Seeder.php')));
    }

    public function test_word_count_and_read_time_match_the_7_dec_table(): void
    {
        $catalog = $this->catalog();
        foreach (self::EXPECTED as $slug => [$words, $readTime]) {
            $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
            $this->assertSame($words, $this->renderedWordCount($markdown), $slug);
            $this->assertSame($readTime, ((int) ceil($words / 230)).' Min Read', $slug);
            $this->assertSame($readTime, collect($catalog)->firstWhere('slug', $slug)['read_time'], $slug);
            $this->assertSame($readTime, $this->row($slug)->reading_time, $slug);
        }
    }

    public function test_faq_matches_the_publisher_and_json_ld(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));
        $entry = collect($this->catalog())->firstWhere('slug', self::LEGALITY);
        $faq = substr($markdown, (int) strpos($markdown, "\n## FAQ"));
        $faq = substr($faq, 0, (int) strpos($faq, "\n## Sources"));
        preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
        $pairs = array_map(fn ($x) => [$x[1], $x[2]], $m);
        $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $entry['faq']['mainEntity']);
        $this->assertSame($schema, $pairs);
        $this->assertCount(7, $pairs);
        $this->assertSame($entry['faq'], $this->row(self::LEGALITY)->seo_schema[0] ?? null);
    }

    public function test_china_section_is_dated_framed_and_placed(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));
        $brazil = "\n## Outside the U.S.: Brazil (as of 30 November 2026)\n";
        $this->assertSame(1, substr_count($markdown, "\n".self::CHINA."\n"));
        // Order: Australia, Brazil, China, WADA.
        $this->assertLessThan(strpos($markdown, $brazil), strpos($markdown, '## Outside the U.S.: Australia'));
        $this->assertLessThan(strpos($markdown, self::CHINA), strpos($markdown, $brazil));
        $this->assertLessThan(strpos($markdown, '## WADA / sport'), strpos($markdown, self::CHINA));

        $china = $this->section($markdown, self::CHINA);
        foreach ([
            '**As of 7 December 2026.**',
            'They are not U.S. law and do not change any FDA or HHS status described above.',
            '法释〔2026〕20号',
            '“自2026年12月1日起施行” (from 1 December 2026)',
            '法释〔2019〕16号) is “同时废止” (repealed at the same time)',
            '“进出口”',
            '“未经许可” (without a permit)',
            '“蛋白同化制剂、肽类激素等国家限制进出口的货物、物品”',
            'the amount involved is 50,000 yuan or more',
            'two or more administrative penalties for such acts within a year',
            '“恶劣社会影响” (a bad social impact)',
            'Criminal Law Article 153',
            'Criminal Law Article 225',
            'state no sentence lengths or fine amounts',
            'nothing in this section means that any import, export or purchase is lawful or goes unenforced',
            'Announcement No. 6 of 2025, dated 30 December 2025',
            'effective 1 January 2026',
            'anabolic-agent and peptide-hormone lists need an import or export permit',
        ] as $needle) {
            $this->assertSame(1, substr_count($china, $needle), $needle);
        }
        // Compounds are named only as the 2026 catalog prints them (see SOURCES.md).
        $this->assertSame(1, substr_count($china, 'prints “AOD-9604”'));
        preg_match('/prints “AOD-9604”.+/u', $china, $named);
        $this->assertNotEmpty($named);
        preg_match_all('/“([^”]+)”/u', $named[0], $quoted);
        $this->assertSame([
            'AOD-9604', 'CJC-1293', 'CJC-1295', 'Ipamorelin', 'Sermorelin', 'Tesamorelin',
            'Thymosin-β4 and its derivatives (TB-500)', 'Ibutamoren (MK-677)', 'BPC-157', 'MOTS-c',
            '其他品种',
        ], $quoted[1]);
        foreach (['retatrutide', 'semaglutide', 'tirzepatide', 'GHK', 'Peptigraph', 'warehouse', 'stock'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $china, $needle);
        }
    }

    public function test_australia_laboratory_line_is_press_reported_and_unnamed(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));
        $australia = $this->section($markdown, '## Outside the U.S.: Australia (as of 23 November 2026)');
        $this->assertStringContainsString('plus one press-reported laboratory claim added on 7 December 2026', $australia);
        preg_match('/^- \*\*Laboratory testing claim[^\n]+/m', $australia, $m);
        $this->assertNotEmpty($m);
        $line = $m[0];
        $this->assertStringContainsString('press-reported; 7NEWS, 5 December 2026', $line);
        $this->assertStringContainsString('“substantially more or less than the advertised amount, entirely different compounds, or no detectable amount of the advertised peptide whatsoever.”', $line);
        $this->assertStringContainsString('[company-reported]', $line);
        $this->assertStringContainsString('It is not a TGA or health-department finding.', $line);
        foreach (['Pepscan', 'Ozcan', 'Analytics', 'NATA', 'ABN', 'fake', 'passed', 'failed', 'retatrutide', 'http'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $line, $needle);
        }
        // It follows the four regulator and health-department bullets.
        $this->assertGreaterThan(strpos($markdown, '- **Victoria, 19 June 2026.**'), strpos($markdown, '- **Laboratory testing claim'));
    }

    public function test_sources_9a_to_9d_are_present_once_and_linked_where_expected(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));
        foreach (['9a.', '9b.', '9c.', '9d.'] as $ref) {
            $this->assertSame(1, preg_match_all('/^'.preg_quote($ref, '/').' /m', $markdown), $ref);
        }
        $this->assertSame(1, substr_count($markdown, "\nAdded 7 December 2026 (checked 7 December 2026):\n"));
        $this->assertStringContainsString('with the 2026 doping catalog attached as a PDF (in Chinese)', $markdown);
        $stored = (string) $this->row(self::LEGALITY)->content;
        foreach ([
            'https://www.court.gov.cn/zixun/xiangqing/518571.html',
            'https://www.news.cn/legal/20261126/14c0a85715e047e1a1683da1d945bda9/c.html',
            'https://www.sport.gov.cn/kjs/n5084/c29328536/content.html',
            'https://7news.com.au/lifestyle/health-wellbeing/peptide-warning-for-australians-amid-claims-of-a-fake-testing-website-and-impure-products-being-sold-online--c-23242973',
        ] as $url) {
            $this->assertStringContainsString(htmlspecialchars($url, ENT_QUOTES), $stored, $url);
        }
    }

    public function test_rendered_page_passes_the_content_gates(): void
    {
        $forbidden = [
            'HHS/FDA', 'grey market', 'gray market', 'grey-market', 'gray-market',
            // Enforcement targets and firms are described, not named, and never linked.
            'Greenwich', 'Clove Rx', 'Tomball', 'greenwichrx', 'Sedgwick', 'Medisca', 'medisca.com',
            'Ayus', 'TZ Gold', 'Not Peptides', 'notpeptides', 'Sage & Summit', 'Canada Biogenix',
            'fda.gov/safety/recalls',
            // The 7NEWS piece names a lab and a site; neither is repeated.
            'Pepscan', 'Ozcan',
            // Secondary sources kept out of the copy.
            'peptigraph', 'peptidebureau', 'peptidepolicywatch', 'peptidenewsdigest', 'aminowire', 'scriptsafe', 'vialaudit',
            'torontotoday', 'hormonejournal', 'pepedhub', 'kalkine',
            // Comparative and publisher-voice gates.
            'superior', 'best-performing', '/workspace/',
        ];
        $this->plant('dec07-legality-main-render.json');
        (new Dec7)->run();
        $this->get('/guides/'.self::LEGALITY)->assertOk()->assertSee('48 Min Read');
        $html = html_entity_decode((string) $this->row(self::LEGALITY)->content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('As of 7 December 2026', $html);
        foreach ($forbidden as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $html, $needle);
        }
        $text = strip_tags((string) $this->row(self::LEGALITY)->content);
        $this->assertDoesNotMatchRegularExpression('/\d\s?mg\b/i', $text);
        $this->assertDoesNotMatchRegularExpression('/\d\s?mL\b/', $text);
        $noUrls = preg_replace('~https?://\S+~', '', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
        $this->assertDoesNotMatchRegularExpression('/%|percent/i', $noUrls);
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
        foreach ($this->fixture($file) as $slug => $entry) {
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
        foreach (array_keys(Dec7::PAGES) as $slug) {
            $ids[$slug] = $this->row($slug)->id;
        }

        return $ids;
    }

    /** @return array<string, string|null> */
    private function snapshot(): array
    {
        $out = [];
        foreach (array_keys(Dec7::PAGES) as $slug) {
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
