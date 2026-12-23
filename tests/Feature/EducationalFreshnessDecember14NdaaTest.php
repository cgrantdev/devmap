<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\EducationalGuide;
use App\Support\GuardedFieldWriter;
use App\Support\SimpleMarkdown;
use Database\Seeders\EducationalFreshnessDecember14NdaaSeeder as Dec14;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 2026_12_14_200000 freshness update of the legality guide: a dated update
 * in the military section for the second House FY2027 NDAA bill, H.R. 11244.
 *
 * tests/fixtures/dec14-legality-main-render.json holds the main 1aa64105
 * publisher render of the guide. It is byte-identical to the live content
 * read on 14 Dec 2026, so it is the only accepted old state for the row.
 */
class EducationalFreshnessDecember14NdaaTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_14_200000_guides_ndaa_hr_11244_december_14.php';

    private const LEGALITY = 'peptide-legality-fda-ruo-compounding';

    private const OLD_SHA = 'd824a5629d5e73e5509e2ce727f138f8d3e73759c7097f106eecb05b5bcd0c85';

    /** Rendered words and read time of the current catalog (after 2026_12_16_200000). */
    private const WORDS = 11027;

    private const READ_TIME = '48 Min Read';

    private const BULLET = '- **Update, 14 December 2026: H.R. 11244, a second House NDAA bill (not law).** The Rules Committee’s report calls H.R. 8800 “the original House FY27 NDAA” [11b]. H.R. 11244, the Michael D. Rogers National Defense Authorization Act for Fiscal Year 2027, was introduced on 8 December 2026 [11d]. Peptidemap searched its text as introduced [11a]. It has no “Sec. 780,” no section titled “Removal of peptides from prohibited performance enhancing substances list,” and no use of the word “peptide.” Its Title VII contents list ends at Sec. 758, while H.R. 8800’s runs past Sec. 780 [8h]. H. Res. 1691, the House rule for debating H.R. 11244, was not agreed to on 10 December 2026 by a recorded vote of 197–224 [11a] [11c] [11d]. A second House rule for debating H.R. 11244, H. Res. 1699, was reported on 14 December 2026 and was not agreed to on 15 December 2026 by a recorded vote of 212–216 [11a] [11e]. The OPSS article on BPC-157, read on 16 December 2026, still says BPC-157 is “on the DoD Prohibited Dietary Supplement Ingredients List in accordance with DoDI 6130.06” [6]. As introduced, H.R. 11244 does not change that list, and H.R. 8800’s Section 780 is not law.';

    private const SOURCES = [
        '11a. House Committee on Rules, “H.R. 11244 - Mike Rogers NDAA” (floor action on H. Res. 1691 and H. Res. 1699): [rules.house.gov](https://rules.house.gov/bill/119/NDAA-FY-27) ; text as introduced: [rules.house.gov](https://rules.house.gov/sites/evo-subsites/republicans-rules.house.gov/files/documents/ndaa27_hr_xml.pdf)',
        '11b. House Committee on Rules, report on H. Res. 1691, 9 December 2026: [rules.house.gov](https://rules.house.gov/sites/evo-subsites/republicans-rules.house.gov/files/documents/rulesreport12092026.pdf)',
        '11c. Office of the Clerk, U.S. House of Representatives, Roll Call 351, H. Res. 1691, 10 December 2026: [clerk.house.gov](https://clerk.house.gov/votes/2026351)',
        '11d. Congress.gov, actions for H.R. 11244: [congress.gov](https://www.congress.gov/bill/119th-congress/house-bill/11244/all-actions) ; actions for H. Res. 1691: [congress.gov](https://www.congress.gov/bill/119th-congress/house-resolution/1691/all-actions)',
        '11e. Office of the Clerk, U.S. House of Representatives, Roll Call 359, H. Res. 1699, 15 December 2026: [clerk.house.gov](https://clerk.house.gov/votes/2026359)',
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
        // 200000 is Page Author's slot for 14 Dec.
        $files = glob(database_path('migrations/2026_12_14_200000*.php')) ?: [];
        $this->assertSame([self::MIGRATION], array_map('basename', $files));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('EducationalFreshnessDecember14NdaaSeeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_14_200000', Dec14::MIGRATION);
        $this->assertSame([self::LEGALITY], array_keys(Dec14::PAGES));
        $this->assertSame([self::OLD_SHA => '42 Min Read'], Dec14::PAGES[self::LEGALITY]['old']);

        $entry = $this->fixture();
        $sha = hash('sha256', $entry['html']);
        $this->assertSame(self::OLD_SHA, $sha);
        $this->assertSame($entry['sha256'], $sha);
        $this->assertSame('42 Min Read', $entry['read_time']);
        $this->assertNotSame($sha, hash('sha256', (new Dec14)->render(self::LEGALITY)));
    }

    public function test_live_state_row_is_updated_and_a_second_run_writes_nothing(): void
    {
        $this->plant();
        $id = $this->row(self::LEGALITY)->id;

        $seeder = new Dec14;
        $seeder->run();

        $key = $this->key();
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key]);
        $this->assertTrue($this->hasLog('info', Dec14::MIGRATION.' '.$key.': updated'));
        $row = $this->row(self::LEGALITY);
        $this->assertSame($id, $row->id);
        $this->assertSame((new Dec14)->render(self::LEGALITY), $row->content);
        $this->assertSame(self::READ_TIME, $row->reading_time);
        $this->assertSame(collect($this->catalog())->firstWhere('slug', self::LEGALITY)['faq'], $row->seo_schema[0] ?? null);

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Dec14;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key]);
        $this->assertTrue($this->hasLog('info', Dec14::MIGRATION.' '.$key.': already current'));
    }

    public function test_a_tampered_row_is_skipped_and_nothing_is_written(): void
    {
        $this->plant();
        $row = $this->row(self::LEGALITY);
        $row->forceFill(['content' => $row->content.'<p>ADMIN-EDIT</p>'])->saveQuietly();
        $before = $this->row(self::LEGALITY)->getAttributes();
        $this->logged = [];

        $seeder = new Dec14;
        $seeder->run();

        $after = $this->row(self::LEGALITY)->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame('42 Min Read', $after['reading_time']);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key()]);
        $this->assertTrue($this->hasLog('warning', Dec14::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (content drift)'));
    }

    public function test_an_admin_edit_outside_content_skips_the_row(): void
    {
        $this->plant();
        $this->row(self::LEGALITY)->forceFill(['seo_page_title' => 'ADMIN-SEO'])->saveQuietly();
        $before = $this->row(self::LEGALITY)->getAttributes();

        $seeder = new Dec14;
        $seeder->run();

        $after = $this->row(self::LEGALITY)->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec14::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (column drift: seo_page_title)'));
    }

    public function test_column_comparison_ignores_key_order_but_not_values_or_list_order(): void
    {
        $normalize = new ReflectionMethod(Dec14::class, 'normalize');
        $seeder = new Dec14;
        $a = $normalize->invoke($seeder, ['b' => 1, 'a' => ['y' => 2, 'x' => [3, 1]]]);
        $b = $normalize->invoke($seeder, ['a' => ['x' => [3, 1], 'y' => 2], 'b' => 1]);
        $c = $normalize->invoke($seeder, ['a' => ['x' => [1, 3], 'y' => 2], 'b' => 1]);
        $this->assertSame(json_encode($a), json_encode($b));
        $this->assertNotSame(json_encode($a), json_encode($c));
        $this->assertSame('x', $normalize->invoke($seeder, 'x'));
        $this->assertNull($normalize->invoke($seeder, null));
    }

    public function test_a_reordered_seo_schema_does_not_trip_the_guard(): void
    {
        $this->plant();
        $row = $this->row(self::LEGALITY);
        $schema = $row->seo_schema;
        $schema[0] = array_reverse($schema[0], true);
        $row->forceFill(['seo_schema' => $schema])->saveQuietly();

        $seeder = new Dec14;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key()]);
    }

    public function test_missing_and_duplicate_slugs_are_warned_and_skipped(): void
    {
        $this->plant();
        $this->duplicate('educational_guides', self::LEGALITY);
        $before = DB::table('educational_guides')->where('slug', self::LEGALITY)->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray();

        $seeder = new Dec14;
        $seeder->run();

        $this->assertEquals($before, DB::table('educational_guides')->where('slug', self::LEGALITY)->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray());
        $this->assertTrue($this->hasLog('warning', Dec14::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)'));

        DB::table('educational_guides')->where('slug', self::LEGALITY.' ')->delete();
        EducationalGuide::where('slug', self::LEGALITY)->delete();
        $this->logged = [];
        (new Dec14)->run();
        $this->assertTrue($this->hasLog('warning', Dec14::MIGRATION.' '.$this->key().': '.GuardedFieldWriter::MISMATCH.' (missing row)'));
        $this->assertSame(0, EducationalGuide::where('slug', self::LEGALITY)->count());
    }

    public function test_unlisted_guides_blogs_and_encyclopedia_entries_are_untouched(): void
    {
        $this->plant();
        $guides = DB::table('educational_guides')->whereNotIn('slug', array_keys(Dec14::PAGES))->orderBy('id')->get()->toArray();
        $blogs = DB::table('blogs')->orderBy('id')->get()->toArray();
        $posts = DB::table('education_posts')->orderBy('id')->get()->toArray();

        (new Dec14)->run();

        $this->assertEquals($guides, DB::table('educational_guides')->whereNotIn('slug', array_keys(Dec14::PAGES))->orderBy('id')->get()->toArray());
        $this->assertEquals($blogs, DB::table('blogs')->orderBy('id')->get()->toArray());
        $this->assertEquals($posts, DB::table('education_posts')->orderBy('id')->get()->toArray());
        $this->assertStringNotContainsString('education_posts', (string) file_get_contents(database_path('seeders/EducationalFreshnessDecember14NdaaSeeder.php')));
    }

    public function test_title_and_seo_columns_are_not_part_of_this_update(): void
    {
        $this->plant();
        $cols = ['title', 'description', 'seo_page_title', 'seo_description', 'seo_og_title', 'seo_og_description', 'seo_og_image', 'tag', 'status', 'published_at'];
        $before = $this->row(self::LEGALITY)->only($cols);

        (new Dec14)->run();

        $this->assertEquals($before, $this->row(self::LEGALITY)->only($cols));
        $entry = collect($this->catalog())->firstWhere('slug', self::LEGALITY);
        $this->assertSame('Are Research Peptides Legal? FDA, RUO & Compounding Explained', $entry['h1']);
        $this->assertSame('Are Research Peptides Legal? FDA & RUO Basics', $entry['seo_title']);
        $this->assertSame('Educational explainer: FDA approval vs 503A compounding vs RUO, plus the draft HHS interim peptide enforcement-discretion policy of October 2026.', $entry['seo_description']);
        $this->assertSame(self::READ_TIME, $entry['read_time']);
    }

    public function test_word_count_and_read_time_match_the_14_dec_pin(): void
    {
        $markdown = $this->markdown();
        $count = $this->renderedWordCount($markdown);
        $this->assertSame(self::WORDS, $count);
        $this->assertSame(self::READ_TIME, ((int) ceil($count / 230)).' Min Read');
        // After the 16 Dec update the guide is 174 words under the 48 Min Read line (10810 words); a longer edit must re-pin the catalog.
        $this->assertLessThanOrEqual(11040, $count);
    }

    public function test_faq_is_unchanged_and_matches_the_publisher_and_json_ld(): void
    {
        $markdown = $this->markdown();
        $entry = collect($this->catalog())->firstWhere('slug', self::LEGALITY);
        $faq = substr($markdown, (int) strpos($markdown, "\n## FAQ"));
        $faq = substr($faq, 0, (int) strpos($faq, "\n## Sources"));
        preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
        $pairs = array_map(fn ($x) => [$x[1], $x[2]], $m);
        $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $entry['faq']['mainEntity']);
        $this->assertSame($schema, $pairs);
        $this->assertCount(7, $entry['faq']['mainEntity']);
        // No FAQ answer mentions the NDAA, so none becomes wrong with this update.
        foreach (['NDAA', 'H.R. 8800', 'H.R. 11244', 'Section 780', 'Sec. 780', 'Armed Forces', 'Department of Defense'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $faq, $needle);
        }
    }

    public function test_the_update_bullet_and_sources_are_in_place_and_nothing_else_moved(): void
    {
        $markdown = $this->markdown();
        $this->assertSame(1, substr_count($markdown, "\n".self::BULLET."\n"));

        // After the H.R. 8800 Section 780 bullet and before the H.R. 10212 bullet, inside the military section.
        $section = strpos($markdown, "\n## Military service members: the DoD list, WADA and three pending bills (as of 16 December 2026)\n");
        $h8800 = strpos($markdown, "\n- **H.R. 8800, Section 780 (House-passed; not law).**");
        $at = strpos($markdown, self::BULLET);
        $h10212 = strpos($markdown, "\n- **H.R. 10212, PEPTIDES for Veterans Act (in subcommittee; not law).**");
        $checklist = strpos($markdown, "\n## Practical literacy checklist (not legal advice)\n");
        $this->assertTrue($section < $h8800 && $h8800 < $at && $at < $h10212 && $h10212 < $checklist);

        // The existing H.R. 8800 bullet and the section intro are unchanged.
        $this->assertSame(1, substr_count($markdown, 'It says the Secretary of Defense “may not include legally available peptides” on the DoDI 6130.06 list'));
        $this->assertSame(1, substr_count($markdown, 'Congress.gov showed no later action as of 30 November 2026.'));

        // Sources: a dated group after 10a, in the guide's style; the 16 Dec group (12a to 12c) follows it.
        $group = "\nAdded 14 December 2026 (checked 16 December 2026):\n\n".implode("\n\n", self::SOURCES)."\n\nAdded 16 December 2026 (checked 16 December 2026):\n";
        $this->assertSame(1, substr_count($markdown, $group));
        $this->assertTrue(strpos($markdown, "\n10a. ABC News") < strpos($markdown, $group));
        $this->assertSame(1, substr_count($markdown, "\nAdded 10 December 2026 (checked 10 December 2026):\n"));
        $this->assertSame(['11a', '11b', '11c', '11d', '11e'], array_map(fn ($s) => explode('. ', $s, 2)[0], self::SOURCES));
        foreach (self::SOURCES as $source) {
            $this->assertSame(1, preg_match('/\[(rules\.house\.gov|clerk\.house\.gov|congress\.gov)\]\(https:\/\//', $source), $source);
        }
        // Every bracket reference in the bullet points at a source that exists.
        preg_match_all('/\[(11[a-e])\]/', self::BULLET, $refs);
        foreach (array_unique($refs[1]) as $ref) {
            $this->assertSame(1, substr_count($markdown, "\n".$ref.'. '), $ref);
        }
        // The held China lines are untouched.
        $this->assertSame(1, substr_count($markdown, '## Outside the U.S.: China import and export rules (1 December 2026)'));
    }

    public function test_the_new_text_passes_the_content_gates(): void
    {
        $new = self::BULLET."\n".implode("\n", self::SOURCES);
        $forbidden = [
            'grey market', 'gray market', 'grey-market', 'gray-market', 'verified', 'best ', 'better', 'superior', 'winner', 'safe to', 'recommend',
            'price', 'coupon', 'discount', ' buy', 'order now', 'checkout',
            'reconstitut', 'inject yourself', 'you should', 'dose of', 'dosage of', 'dosing',
            'china', 'chinese', 'replacement',
            '/workspace/',
        ];
        foreach ($forbidden as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $new, $needle);
        }
        $this->assertDoesNotMatchRegularExpression('/\d\s?mg\b/i', $new);
        $this->assertDoesNotMatchRegularExpression('/%|percent/i', $new);
        // No seller, clinic, compounder or lab is named: the only organisations are the House bodies, DoD, OPSS and Congress.gov.
        $this->assertDoesNotMatchRegularExpression('/\b(Inc|LLC|Ltd|Pharmacy|Clinic|Labs?)\b/', $new);
        // The vote is stated once, with its date, and the Dec 14 Rules meeting is not mentioned (no outcome is published yet).
        $this->assertSame(1, substr_count(self::BULLET, '197–224'));
        $this->assertSame(1, substr_count(self::BULLET, 'H. Res. 1699, was reported on 14 December 2026 and was not agreed to on 15 December 2026 by a recorded vote of 212–216'));
        $this->assertStringNotContainsString('14 December 2026 meeting', $new);
        $this->assertStringNotContainsString('Rules Committee will', $new);
        // The whole guide keeps the existing no-percent rule (URL-encoded %20 inside links excluded, as in the 7 Dec and 30 Nov gates).
        $this->assertDoesNotMatchRegularExpression('/%|percent/i', (string) preg_replace('~https?://\S+~', '', $this->markdown()));
    }

    public function test_rendered_guide_passes_the_content_gates(): void
    {
        $this->plant();
        (new Dec14)->run();
        $this->get('/guides/'.self::LEGALITY)->assertOk()->assertSee(self::READ_TIME);
        $html = html_entity_decode((string) $this->row(self::LEGALITY)->content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('H. Res. 1691, the House rule for debating H.R. 11244, was not agreed to on 10 December 2026 by a recorded vote of 197–224', $html);
        $this->assertStringContainsString('https://clerk.house.gov/votes/2026351', $html);
        $this->assertStringContainsString('ndaa27_hr_xml.pdf', $html);
        // The warning-letter recipients stay out of the page this update writes.
        foreach (['U2lhdm9zaA==', 'RHJCcmFpblJY', 'ZHJicmFpbnJ4'] as $b) {
            $this->assertStringNotContainsStringIgnoringCase(base64_decode($b), $html);
        }
    }

    private function markdown(): string
    {
        return (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));
    }

    /** @return array{html: string, read_time: string, sha256: string} */
    private function fixture(): array
    {
        $decoded = json_decode((string) file_get_contents(base_path('tests/fixtures/dec14-legality-main-render.json')), true);
        $this->assertIsArray($decoded);
        $this->assertSame([self::LEGALITY], array_keys($decoded));

        return $decoded[self::LEGALITY];
    }

    private function plant(): void
    {
        $entry = $this->fixture();
        $this->row(self::LEGALITY)->forceFill([
            'content' => $entry['html'],
            'reading_time' => $entry['read_time'],
        ])->saveQuietly();
    }

    /** @return list<array<string, mixed>> */
    private function catalog(): array
    {
        return (new ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
    }

    private function row(string $slug): EducationalGuide
    {
        return EducationalGuide::query()->where('slug', $slug)->firstOrFail();
    }

    private function key(): string
    {
        return 'guide:'.self::LEGALITY.'.content';
    }

    private function snapshot(): string
    {
        $row = $this->row(self::LEGALITY);

        return $row->content.'|'.$row->reading_time.'|'.json_encode($row->seo_schema);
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
        $html = SimpleMarkdown::toHtml($markdown);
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
