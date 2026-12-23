<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\EducationalGuide;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EducationalFreshnessNovember30Seeder as Nov30;
use Database\Seeders\EducationalStateEnforcementNovember23Seeder as Nov23;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_11_30_200000 freshness update of two guides. tests/fixtures holds
 * the e052faff publisher renders (nov30-main-renders.json, equal to the
 * live content read on 30 Nov 2026) and the 6fd0905a renders
 * (nov23-main-renders.json). Both are accepted old states.
 */
class EducationalFreshnessNovember30Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_11_30_200000_guides_freshness_november_30.php';

    private const LEGALITY = 'peptide-legality-fda-ruo-compounding';

    private const COMPOUNDED = 'compounded-vs-ruo-peptides';

    /** @var array<string, array{0: int, 1: string}> */
    private const EXPECTED = [
        self::LEGALITY => [10951, '48 Min Read'],
        self::COMPOUNDED => [4349, '19 Min Read'],
    ];

    private const FAQ_ANSWER = 'No. The Federal Register notice calls it a draft and says it is not binding. Its two-week comment window closed on 13 Nov 2026, and no final version had been published as of 30 Nov 2026 [2][10] [primary].';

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
        // 200000 is this batch; 210000 is the retatrutide cost refresh and
        // 1xxxxx is Encyclopedia Author's range.
        $files = glob(database_path('migrations/2026_11_30_20*.php')) ?: [];
        $this->assertSame([self::MIGRATION], array_map('basename', $files));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('EducationalFreshnessNovember30Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_11_30_200000', Nov30::MIGRATION);
        $this->assertSame(array_keys(self::EXPECTED), array_keys(Nov30::PAGES));

        foreach (['nov30-main-renders.json', 'nov23-main-renders.json'] as $file) {
            foreach ($this->fixture($file) as $slug => $entry) {
                $sha = hash('sha256', $entry['html']);
                $this->assertSame($entry['sha256'], $sha, $file.' '.$slug);
                $this->assertArrayHasKey($sha, Nov30::PAGES[$slug]['old'], $file.' '.$slug);
                $this->assertSame($entry['read_time'], Nov30::PAGES[$slug]['old'][$sha], $file.' '.$slug);
                $this->assertNotSame($sha, hash('sha256', (new Nov30)->render($slug)), $slug);
            }
        }
        // The 23 Nov guard values are the older of the two accepted states.
        foreach (Nov23::PAGES as $slug => $spec) {
            $this->assertArrayHasKey($spec['old_sha256'], Nov30::PAGES[$slug]['old'], $slug);
        }
    }

    public function test_live_state_rows_are_updated_and_a_second_run_writes_nothing(): void
    {
        $this->plant('nov30-main-renders.json');
        $ids = $this->ids();

        $seeder = new Nov30;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $catalog = $this->catalog();
        foreach (array_keys(Nov30::PAGES) as $slug) {
            $key = $this->key($slug);
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key], $key);
            $this->assertTrue($this->hasLog('info', Nov30::MIGRATION.' '.$key.': updated'), $key);
            $row = $this->row($slug);
            $this->assertSame($ids[$slug], $row->id, $slug);
            $this->assertSame((new Nov30)->render($slug), $row->content, $slug);
            $this->assertSame(self::EXPECTED[$slug][1], $row->reading_time, $slug);
            $this->assertSame(collect($catalog)->firstWhere('slug', $slug)['faq'], $row->seo_schema[0] ?? null, $slug);
        }

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Nov30;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        foreach (array_keys(Nov30::PAGES) as $slug) {
            $key = $this->key($slug);
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key], $key);
            $this->assertTrue($this->hasLog('info', Nov30::MIGRATION.' '.$key.': already current'), $key);
        }
    }

    public function test_pre_23_nov_rows_are_also_accepted(): void
    {
        $this->plant('nov23-main-renders.json');

        $seeder = new Nov30;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        foreach (array_keys(Nov30::PAGES) as $slug) {
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key($slug)], $slug);
            $this->assertSame((new Nov30)->render($slug), $this->row($slug)->content, $slug);
            $this->assertSame(self::EXPECTED[$slug][1], $this->row($slug)->reading_time, $slug);
        }
    }

    public function test_when_23_nov_runs_first_the_30_nov_migration_is_a_no_op(): void
    {
        // A database that has not run 2026_11_23_200000: that seeder publishes
        // the current sources, so 30 Nov then finds both rows current.
        $this->plant('nov23-main-renders.json');
        (new Nov23)->run();
        $before = $this->snapshot();

        $seeder = new Nov30;
        $seeder->run();

        $this->assertSame($before, $this->snapshot());
        foreach (array_keys(Nov30::PAGES) as $slug) {
            $this->assertSame(GuardedFieldWriter::ALREADY, $seeder->results[$this->key($slug)], $slug);
            $this->assertSame(self::EXPECTED[$slug][1], $this->row($slug)->reading_time, $slug);
        }
    }

    public function test_a_drifted_row_is_skipped_and_left_byte_identical(): void
    {
        $this->plant('nov30-main-renders.json');
        $guide = $this->row(self::LEGALITY);
        $guide->forceFill(['content' => $guide->content.'<p>ADMIN-EDIT</p>'])->saveQuietly();
        $before = $this->row(self::LEGALITY)->getAttributes();

        $seeder = new Nov30;
        $seeder->run();

        $after = $this->row(self::LEGALITY)->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame('31 Min Read', $after['reading_time']);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key(self::LEGALITY)]);
        $this->assertTrue($this->hasLog('warning', Nov30::MIGRATION.' '.$this->key(self::LEGALITY).': '.GuardedFieldWriter::MISMATCH.' (content drift)'));
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key(self::COMPOUNDED)]);
    }

    public function test_an_admin_edit_outside_content_skips_the_row(): void
    {
        $this->plant('nov30-main-renders.json');
        $this->row(self::LEGALITY)->forceFill(['seo_page_title' => 'ADMIN-SEO'])->saveQuietly();
        $this->row(self::COMPOUNDED)->forceFill(['is_featured' => true])->saveQuietly();
        $legalBefore = $this->row(self::LEGALITY)->getAttributes();
        $compBefore = $this->row(self::COMPOUNDED)->getAttributes();

        (new Nov30)->run();

        $legalAfter = $this->row(self::LEGALITY)->getAttributes();
        $compAfter = $this->row(self::COMPOUNDED)->getAttributes();
        unset($legalBefore['updated_at'], $legalAfter['updated_at'], $compBefore['updated_at'], $compAfter['updated_at']);
        $this->assertSame($legalBefore, $legalAfter);
        $this->assertSame($compBefore, $compAfter);
        $this->assertTrue($this->hasLog('warning', Nov30::MIGRATION.' '.$this->key(self::LEGALITY).': '.GuardedFieldWriter::MISMATCH.' (column drift: seo_page_title)'));
        $this->assertTrue($this->hasLog('warning', Nov30::MIGRATION.' '.$this->key(self::COMPOUNDED).': '.GuardedFieldWriter::MISMATCH.' (column drift: is_featured)'));
    }

    public function test_missing_and_duplicate_slugs_are_warned_and_skipped(): void
    {
        $this->plant('nov30-main-renders.json');
        EducationalGuide::where('slug', self::COMPOUNDED)->delete();
        $this->duplicate('educational_guides', self::LEGALITY);
        $before = DB::table('educational_guides')->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray();

        (new Nov30)->run();

        $this->assertEquals($before, DB::table('educational_guides')->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray());
        $this->assertTrue($this->hasLog('warning', Nov30::MIGRATION.' guide:'.self::COMPOUNDED.'.content: '.GuardedFieldWriter::MISMATCH.' (missing row)'));
        $this->assertTrue($this->hasLog('warning', Nov30::MIGRATION.' guide:'.self::LEGALITY.'.content: '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)'));
    }

    public function test_unlisted_rows_blogs_and_encyclopedia_entries_are_untouched(): void
    {
        $this->plant('nov30-main-renders.json');
        $guides = DB::table('educational_guides')->whereNotIn('slug', array_keys(Nov30::PAGES))->orderBy('id')->get()->toArray();
        $blogs = DB::table('blogs')->orderBy('id')->get()->toArray();
        $posts = DB::table('education_posts')->orderBy('id')->get()->toArray();

        (new Nov30)->run();

        $this->assertEquals($guides, DB::table('educational_guides')->whereNotIn('slug', array_keys(Nov30::PAGES))->orderBy('id')->get()->toArray());
        $this->assertEquals($blogs, DB::table('blogs')->orderBy('id')->get()->toArray());
        $this->assertEquals($posts, DB::table('education_posts')->orderBy('id')->get()->toArray());
        $this->assertStringNotContainsString('education_posts', (string) file_get_contents(database_path('seeders/EducationalFreshnessNovember30Seeder.php')));
    }

    public function test_word_counts_and_read_times_match_the_30_nov_table(): void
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

    public function test_faqs_match_the_publisher_and_json_ld(): void
    {
        $catalog = $this->catalog();
        foreach (array_keys(Nov30::PAGES) as $slug) {
            $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
            $entry = collect($catalog)->firstWhere('slug', $slug);
            $faq = substr($markdown, (int) strpos($markdown, "\n## FAQ"));
            $faq = substr($faq, 0, (int) strpos($faq, "\n## Sources"));
            preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
            $pairs = array_map(fn ($x) => [$x[1], $x[2]], $m);
            $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $entry['faq']['mainEntity']);
            $this->assertSame($schema, $pairs, $slug);
            $this->assertSame($entry['faq'], $this->row($slug)->seo_schema[0] ?? null, $slug);
        }
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::COMPOUNDED.'.md'));
        $this->assertStringContainsString("### Is the policy final?\n\n".self::FAQ_ANSWER, $markdown);
        $this->assertStringContainsString("['Is the policy final?', '".self::FAQ_ANSWER."'],", (string) file_get_contents(app_path('Content/EducationalContentPublisher.php')));
        $this->assertStringNotContainsString('as of 23 Nov 2026', $markdown);
    }

    public function test_legality_guide_new_sections_and_dates(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));
        $html = html_entity_decode((string) $this->get('/guides/'.self::LEGALITY)->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $military = "\n## Military service members: the DoD list, WADA and three pending bills (as of 16 December 2026)\n";
        $brazil = "\n## Outside the U.S.: Brazil (as of 30 November 2026)\n";
        $this->assertSame(1, substr_count($markdown, $military));
        $this->assertSame(1, substr_count($markdown, $brazil));
        // Order: Australia, Brazil, WADA, military, checklist.
        $this->assertLessThan(strpos($markdown, $brazil), strpos($markdown, '## Outside the U.S.: Australia'));
        $this->assertLessThan(strpos($markdown, '## WADA / sport'), strpos($markdown, $brazil));
        $this->assertLessThan(strpos($markdown, $military), strpos($markdown, '## WADA / sport'));
        $this->assertLessThan(strpos($markdown, '## Practical literacy checklist'), strpos($markdown, $military));
        // The recall note sits in the 503A section; the supply note closes the state section.
        $this->assertLessThan(strpos($markdown, '### Interim categories'), strpos($markdown, '**Dated note: compounded is not the same as sterile'));
        $this->assertGreaterThan(strpos($markdown, '## How 503A compounding lists actually work'), strpos($markdown, '**Dated note: compounded is not the same as sterile'));
        $this->assertLessThan(strpos($markdown, '## Enforcement-related reports'), strpos($markdown, '**Supply note'));
        $this->assertGreaterThan(strpos($markdown, '**Reading these together.**'), strpos($markdown, '**Supply note'));

        foreach ([
            '**Last verified against FDA and HHS primary sources: 2026-11-30**',
            '“due to a potential lack of sterility assurance.”',
            '“were dispensed nationwide between August 10, 2026 and September 21, 2026”',
            'shows 261 lots',
            'A precautionary recall is not a contamination finding.',
            '“Not by itself.”',
            'the Ohio Board of Pharmacy (HHS-OASH-2026-0496-0253) and the Kansas Board of Pharmacy (HHS-OASH-2026-0496-0282). These are requests to HHS. They are not state rules',
            '“are nonbinding, do not reserve stock and do not create any obligation to sell or purchase,”',
            'this guide does not link order pages',
            'classes S0-S5 that are prescription drugs and/or unapproved drugs,',
            '“Sec. 780. Removal of peptides from prohibited performance enhancing substances list.”',
            'The section names no peptide and does not define “legally available.”',
            'S. 4784 (reported text), has no peptide provision',
            'showed no conference report or enrolled text',
            'on 8 September 2026, to its Subcommittee on Health',
            'None is law, and nothing below changes what applies to any service member today.',
            '- DoD OPSS: see the dated military section below.',
            '“não têm registro na Anvisa”',
            'points to Resolução 4.622/2026 in Brazil’s Diário Oficial da União',
            'Toronto seizure (press-reported; CBC News, 24 November 2026)',
            '## Update, 23 December 2026: HHS final 503A enforcement-discretion policy',
        ] as $needle) {
            $this->assertSame(1, substr_count($markdown, $needle), $needle);
        }
        // The OPSS listing line lives only in the military section now.
        $this->assertStringNotContainsString('listed among prohibited dietary supplement ingredients for service members', $markdown);
        $this->assertStringNotContainsString('primary sources: 2026-10-31', $markdown);
        foreach (['8a.', '8b.', '8c.', '8d.', '8e.', '8f.', '8g.', '8h.', '8i.', '8j.', '8k.', '8l.'] as $ref) {
            $this->assertSame(1, preg_match_all('/^'.preg_quote($ref, '/').' /m', $markdown), $ref);
        }
        $stored = (string) $this->row(self::LEGALITY)->content;
        foreach ([
            'https://www.albme.gov/press-release/hhs-enforcement-discretion-policy-regarding-503a-compounding-using-certain-peptide-bulk-drug-substances',
            'https://www.regulations.gov/comment/HHS-OASH-2026-0496-0253',
            'https://www.opss.org/sites/default/files/2022-03/DoDI_6130_06_Use_of_Dietary_Supplements_in_the_DoD_508.pdf',
            'https://www.congress.gov/119/bills/hr8800/BILLS-119hr8800eh.htm',
            'https://www.congress.gov/bill/119th-congress/house-bill/10212/all-actions',
            'https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2026/anvisa-determina-apreensao-de-tirzepatida-retatrutida-e-ghk-ku-sem-registro',
        ] as $url) {
            $this->assertStringContainsString(htmlspecialchars($url, ENT_QUOTES), $stored, $url);
        }
        $this->assertStringContainsString('48 Min Read', $html);
    }

    public function test_compounded_guide_recall_section(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::COMPOUNDED.'.md'));
        $section = $this->section($markdown, '## Compounded does not mean sterile: a November 2026 recall');
        $this->assertStringContainsString('"due to a potential lack of sterility assurance" [21] [primary, company announcement posted by FDA]', $section);
        $this->assertStringContainsString('The affected-product list that the announcement points to shows 261 lots [22] [company-reported].', $section);
        $this->assertStringContainsString('so these products predate it.', $section);
        $this->assertStringContainsString('A precautionary recall is not a finding of contamination.', $section);
        $this->assertLessThan(strpos($markdown, '## State-law note'), strpos($markdown, '## Compounded does not mean sterile'));

        $sources = $this->section($markdown, '## Sources');
        preg_match_all('/^(\d+)\. /m', $sources, $m);
        $this->assertSame(range(1, 27), array_map('intval', $m[1]));
        $stored = (string) $this->row(self::COMPOUNDED)->content;
        $this->assertStringContainsString('(not linked; the title names the pharmacy and the announcement links the pharmacy&apos;s own site)', $stored);
        $this->assertStringContainsString('19 Min Read', html_entity_decode((string) $this->get('/guides/'.self::COMPOUNDED)->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function test_rendered_pages_pass_the_content_gates(): void
    {
        $forbidden = [
            'HHS/FDA', 'grey market', 'gray market', 'grey-market', 'gray-market',
            // Venue-only default: firms named in the recall, Anvisa, CBC and
            // supplier sources are described, not named, and never linked.
            'Greenwich', 'Clove Rx', 'Tomball', 'greenwichrx', 'Sedgwick', 'Medisca', 'medisca.com',
            'Ayus', 'TZ Gold', 'Not Peptides', 'notpeptides', 'Sage & Summit', 'Canada Biogenix',
            'fda.gov/safety/recalls',
            // Secondary sources kept out of the copy.
            'peptidebureau', 'peptidepolicywatch', 'peptidenewsdigest', 'aminowire', 'scriptsafe', 'vialaudit',
            'torontotoday', 'hormonejournal', 'pepedhub',
            // Comparative and publisher-voice gates.
            'superior', 'best-performing', '/workspace/',
        ];
        foreach (array_keys(Nov30::PAGES) as $slug) {
            $this->get('/guides/'.$slug)->assertOk();
            $html = html_entity_decode((string) $this->row($slug)->content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $this->assertStringContainsString('As of 30 ', $html, $slug);
            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsStringIgnoringCase($needle, $html, $slug.' '.$needle);
            }
            $text = strip_tags((string) $this->row($slug)->content);
            $this->assertDoesNotMatchRegularExpression('/\d\s?mg\b/i', $text, $slug);
            $this->assertDoesNotMatchRegularExpression('/\d\s?mL\b/', $text, $slug);
            $noUrls = preg_replace('~https?://\S+~', '', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
            $this->assertDoesNotMatchRegularExpression('/%|percent/i', $noUrls, $slug);
        }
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
        foreach (array_keys(Nov30::PAGES) as $slug) {
            $ids[$slug] = $this->row($slug)->id;
        }

        return $ids;
    }

    /** @return array<string, string|null> */
    private function snapshot(): array
    {
        $out = [];
        foreach (array_keys(Nov30::PAGES) as $slug) {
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
