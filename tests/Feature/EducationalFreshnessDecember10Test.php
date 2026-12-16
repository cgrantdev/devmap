<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Http\Controllers\Frontend\LandingPageController;
use App\Models\EducationalGuide;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EducationalFreshnessDecember10Seeder as Dec10;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 2026_12_10_200000 freshness update of two guides for the ABC News reports
 * of 9 Dec 2026, plus the static /testing-labs note (Vue copy, no migration).
 *
 * tests/fixtures/dec10-guides-main-render.json holds the main b6732fb2
 * publisher render of both guides. It is byte-identical to the live content
 * read on 10 Dec 2026, so it is the only accepted old state for each row.
 */
class EducationalFreshnessDecember10Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_10_200000_guides_abc_peptide_testing_december_10.php';

    private const COMPOUNDED = 'compounded-vs-ruo-peptides';

    private const LEGALITY = 'peptide-legality-fda-ruo-compounding';

    private const OLD = [
        self::COMPOUNDED => ['41d2c3c8c59fbe4067ec9777dd5d4229f2b9b3439fd125c12634fb5f7c097542', '18 Min Read'],
        self::LEGALITY => ['053838e3e70c59d32d0a54f3099542b09e0dfd10c79a4bdbfab2241f4b257f19', '42 Min Read'],
    ];

    /** Rendered words and read time after this update. */
    private const NEW = [
        self::COMPOUNDED => [4253, '19 Min Read'],
        self::LEGALITY => [9940, '44 Min Read'],
    ];

    private const ABC_A = 'https://abcnews.com/US/unknown-abc-news-investigation-shows-potential-dangers-wellness/story?id=138761762';

    private const ABC_B = 'https://abcnews.com/US/wellness-peptides-feds-pharma-firms-seek-crack-unapproved/story?id=138761777';

    private const VUE = 'resources/js/Pages/Frontend/LandingTestingLabs.vue';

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

    public function test_migration_slot_and_old_render_hashes_are_pinned(): void
    {
        // 200000 is Page Author's slot for 10 Dec.
        $files = glob(database_path('migrations/2026_12_10_200000*.php')) ?: [];
        $this->assertSame([self::MIGRATION], array_map('basename', $files));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('EducationalFreshnessDecember10Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_12_10_200000', Dec10::MIGRATION);
        $this->assertSame([self::COMPOUNDED, self::LEGALITY], array_keys(Dec10::PAGES));
        foreach (self::OLD as $slug => [$sha, $readTime]) {
            $this->assertSame([$sha => $readTime], Dec10::PAGES[$slug]['old'], $slug);
        }

        foreach ($this->fixture() as $slug => $entry) {
            $sha = hash('sha256', $entry['html']);
            $this->assertSame(self::OLD[$slug][0], $sha, $slug);
            $this->assertSame($entry['sha256'], $sha, $slug);
            $this->assertSame(self::OLD[$slug][1], $entry['read_time'], $slug);
            $this->assertNotSame($sha, hash('sha256', (new Dec10)->render($slug)), $slug);
        }
    }

    public function test_live_state_rows_are_updated_and_a_second_run_writes_nothing(): void
    {
        $this->plant();
        $ids = $this->ids();

        $seeder = new Dec10;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $catalog = collect($this->catalog());
        foreach (self::NEW as $slug => [$words, $readTime]) {
            $key = $this->key($slug);
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key], $key);
            $this->assertTrue($this->hasLog('info', Dec10::MIGRATION.' '.$key.': updated'), $key);
            $row = $this->row($slug);
            $this->assertSame($ids[$slug], $row->id);
            $this->assertSame((new Dec10)->render($slug), $row->content);
            $this->assertSame($readTime, $row->reading_time);
            $this->assertSame($catalog->firstWhere('slug', $slug)['faq'], $row->seo_schema[0] ?? null);
        }

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Dec10;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        foreach (array_keys(self::NEW) as $slug) {
            $key = $this->key($slug);
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key], $key);
            $this->assertTrue($this->hasLog('info', Dec10::MIGRATION.' '.$key.': already current'), $key);
        }
    }

    public function test_a_tampered_row_is_skipped_and_the_other_row_still_updates(): void
    {
        foreach ([self::COMPOUNDED, self::LEGALITY] as $tampered) {
            $this->plant();
            $other = $tampered === self::COMPOUNDED ? self::LEGALITY : self::COMPOUNDED;
            $row = $this->row($tampered);
            $row->forceFill(['content' => $row->content.'<p>ADMIN-EDIT</p>'])->saveQuietly();
            $before = $this->row($tampered)->getAttributes();
            $this->logged = [];

            $seeder = new Dec10;
            $seeder->run();

            $after = $this->row($tampered)->getAttributes();
            unset($before['updated_at'], $after['updated_at']);
            $this->assertSame($before, $after, $tampered);
            $this->assertSame(self::OLD[$tampered][1], $after['reading_time'], $tampered);
            $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key($tampered)]);
            $this->assertTrue($this->hasLog('warning', Dec10::MIGRATION.' '.$this->key($tampered).': '.GuardedFieldWriter::MISMATCH.' (content drift)'));
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key($other)]);
            $this->assertSame((new Dec10)->render($other), $this->row($other)->content);
        }
    }

    public function test_an_admin_edit_outside_content_skips_only_that_row(): void
    {
        $this->plant();
        $this->row(self::LEGALITY)->forceFill(['seo_page_title' => 'ADMIN-SEO'])->saveQuietly();
        $before = $this->row(self::LEGALITY)->getAttributes();

        $seeder = new Dec10;
        $seeder->run();

        $after = $this->row(self::LEGALITY)->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertTrue($this->hasLog('warning', Dec10::MIGRATION.' '.$this->key(self::LEGALITY).': '.GuardedFieldWriter::MISMATCH.' (column drift: seo_page_title)'));
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key(self::COMPOUNDED)]);
    }

    public function test_column_comparison_ignores_key_order_but_not_values_or_list_order(): void
    {
        $normalize = new ReflectionMethod(Dec10::class, 'normalize');
        $seeder = new Dec10;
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
        $row = $this->row(self::COMPOUNDED);
        $schema = $row->seo_schema;
        $schema[0] = array_reverse($schema[0], true);
        $row->forceFill(['seo_schema' => $schema])->saveQuietly();

        $seeder = new Dec10;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key(self::COMPOUNDED)]);
    }

    public function test_missing_and_duplicate_slugs_are_warned_and_skipped(): void
    {
        $this->plant();
        $this->duplicate('educational_guides', self::COMPOUNDED);
        $before = DB::table('educational_guides')->where('slug', self::COMPOUNDED)->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray();

        $seeder = new Dec10;
        $seeder->run();

        $this->assertEquals($before, DB::table('educational_guides')->where('slug', self::COMPOUNDED)->orderBy('id')->get(['id', 'slug', 'content', 'reading_time'])->toArray());
        $this->assertTrue($this->hasLog('warning', Dec10::MIGRATION.' '.$this->key(self::COMPOUNDED).': '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)'));
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key(self::LEGALITY)]);

        DB::table('educational_guides')->where('slug', self::COMPOUNDED.' ')->delete();
        EducationalGuide::where('slug', self::COMPOUNDED)->delete();
        $this->logged = [];
        (new Dec10)->run();
        $this->assertTrue($this->hasLog('warning', Dec10::MIGRATION.' '.$this->key(self::COMPOUNDED).': '.GuardedFieldWriter::MISMATCH.' (missing row)'));
        $this->assertSame(0, EducationalGuide::where('slug', self::COMPOUNDED)->count());
    }

    public function test_unlisted_guides_blogs_and_encyclopedia_entries_are_untouched(): void
    {
        $this->plant();
        $guides = DB::table('educational_guides')->whereNotIn('slug', array_keys(Dec10::PAGES))->orderBy('id')->get()->toArray();
        $blogs = DB::table('blogs')->orderBy('id')->get()->toArray();
        $posts = DB::table('education_posts')->orderBy('id')->get()->toArray();

        (new Dec10)->run();

        $this->assertEquals($guides, DB::table('educational_guides')->whereNotIn('slug', array_keys(Dec10::PAGES))->orderBy('id')->get()->toArray());
        $this->assertEquals($blogs, DB::table('blogs')->orderBy('id')->get()->toArray());
        $this->assertEquals($posts, DB::table('education_posts')->orderBy('id')->get()->toArray());
        $this->assertStringNotContainsString('education_posts', (string) file_get_contents(database_path('seeders/EducationalFreshnessDecember10Seeder.php')));
    }

    public function test_titles_and_seo_columns_are_not_part_of_this_update(): void
    {
        $this->plant();
        $cols = ['title', 'description', 'seo_page_title', 'seo_description', 'seo_og_title', 'seo_og_description', 'seo_og_image', 'tag', 'status', 'published_at'];
        $before = [];
        foreach (array_keys(self::NEW) as $slug) {
            $before[$slug] = $this->row($slug)->only($cols);
        }

        (new Dec10)->run();

        foreach (array_keys(self::NEW) as $slug) {
            $this->assertEquals($before[$slug], $this->row($slug)->only($cols), $slug);
        }
        $catalog = collect($this->catalog());
        $this->assertSame('Compounded vs RUO Peptides: What the Draft HHS 503A Policy Covers', $catalog->firstWhere('slug', self::COMPOUNDED)['h1']);
        $this->assertSame('Compounded vs RUO Peptides: The Draft HHS 503A Policy', $catalog->firstWhere('slug', self::COMPOUNDED)['seo_title']);
        $this->assertSame('Are Research Peptides Legal? FDA, RUO & Compounding Explained', $catalog->firstWhere('slug', self::LEGALITY)['h1']);
        $this->assertSame('Are Research Peptides Legal? FDA & RUO Basics', $catalog->firstWhere('slug', self::LEGALITY)['seo_title']);
        $this->assertSame('44 Min Read', $catalog->firstWhere('slug', self::LEGALITY)['read_time']);
        $this->assertSame('19 Min Read', $catalog->firstWhere('slug', self::COMPOUNDED)['read_time']);
    }

    public function test_word_counts_and_read_times_match_the_10_dec_pin(): void
    {
        foreach (self::NEW as $slug => [$words, $readTime]) {
            $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
            $count = $this->renderedWordCount($markdown);
            $this->assertSame($words, $count, $slug);
            $this->assertSame($readTime, ((int) ceil($count / 230)).' Min Read', $slug);
            $this->assertSame($readTime, collect($this->catalog())->firstWhere('slug', $slug)['read_time'], $slug);
        }
        // After the QA fixes to the 14 Dec update the legality guide is 180 words under the 45 Min Read line (10120 words); a longer edit must re-pin the catalog.
        $this->assertLessThanOrEqual(10120, self::NEW[self::LEGALITY][0]);
    }

    public function test_faqs_are_unchanged_and_match_the_publisher_and_json_ld(): void
    {
        foreach ([self::COMPOUNDED, self::LEGALITY] as $slug) {
            $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
            $entry = collect($this->catalog())->firstWhere('slug', $slug);
            $faq = substr($markdown, (int) strpos($markdown, "\n## FAQ"));
            $faq = substr($faq, 0, (int) strpos($faq, "\n## Sources"));
            preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
            $pairs = array_map(fn ($x) => [$x[1], $x[2]], $m);
            $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $entry['faq']['mainEntity']);
            $this->assertSame($schema, $pairs, $slug);
            $this->assertStringNotContainsStringIgnoringCase('abc news', $faq, $slug);
        }
        $this->assertCount(6, collect($this->catalog())->firstWhere('slug', self::COMPOUNDED)['faq']['mainEntity']);
        $this->assertCount(7, collect($this->catalog())->firstWhere('slug', self::LEGALITY)['faq']['mainEntity']);
    }

    public function test_compounded_guide_insertion_and_source_26(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::COMPOUNDED.'.md'));
        $para = "One outside example of quality questions for unapproved peptide vials sold online: on 9 December 2026 ABC News reported that its Investigative and Medical units purchased 22 vials online and that, according to an independent testing laboratory, 14 of the 22 failed at least one major safety, purity or dosing standard [26] [press]. ABC does not say how each vial was labelled. This is one outlet's test of a small sample, not a rate for the market.";
        $this->assertSame(1, substr_count($markdown, $para));
        // It sits in the RUO section, after HHS's framing and before the recall section.
        $ruo = strpos($markdown, "\n## How this differs from RUO-labelled products\n");
        $recall = strpos($markdown, "\n## Compounded does not mean sterile");
        $at = strpos($markdown, $para);
        $this->assertTrue($ruo < $at && $at < $recall);
        $this->assertSame(1, substr_count($markdown, "\n26. ABC News (Laura Romero, Lilia Geho, Youri Benadjaoud, Megan Christie, Eric M. Strauss and Kayna Whitworth), \"'Something entirely unknown': ABC News investigation shows potential dangers of wellness peptides,\" 9 Dec 2026, read 10 Dec 2026. [abcnews.com](".self::ABC_A.") [press]"));
        // Sources 1 to 25 are unchanged and 26 is new.
        $this->assertSame(26, preg_match_all('/^\d+\. /m', substr($markdown, (int) strpos($markdown, "\n## Sources"))));
        $this->assertStringNotContainsString(self::ABC_B, $markdown);
    }

    public function test_legality_guide_insertion_and_source_10a(): void
    {
        $markdown = (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));
        $bullet = '- **Later report, 9 December 2026: CBP seizure figures.** The letter asks FDA to work more closely with U.S. Customs & Border Protection (CBP). ABC News reported: “In 2025, CBP seized 690 shipments totaling 31,000 units of unapproved peptides. In 2026, seizures rose to nearly 3,000 shipments, accounting for approximately 168,000 vials.” ABC states them in its own voice, gives no end date for the 2026 count, and does not tie them to the letter. Peptidemap has not checked them. [10a]';
        $this->assertSame(1, substr_count($markdown, "\n".$bullet."\n"));
        // Next to the senators' letter bullet, before the TikTok bullet, inside the enforcement-reports section.
        $letter = strpos($markdown, "\n- **Senators’ letter, 14 October 2026.**");
        $at = strpos($markdown, $bullet);
        $tiktok = strpos($markdown, "\n- **TikTok searches, as of 20 October 2026.**");
        $this->assertTrue($letter < $at && $at < $tiktok);
        $this->assertSame(1, substr_count($markdown, "\n10a. ABC News (Laura Romero, Lilia Geho, Youri Benadjaoud, Megan Christie, Eric M. Strauss and Kayna Whitworth), “Wellness Peptides: Feds, pharma firms seek to crack down on unapproved injectables,” 9 December 2026: [abcnews.com](".self::ABC_B.")\n"));
        $this->assertSame(1, substr_count($markdown, "\nAdded 10 December 2026 (checked 10 December 2026):\n"));
        $this->assertStringNotContainsString(self::ABC_A, $markdown);
        // The senators' letter bullet itself is unchanged.
        $this->assertSame(1, substr_count($markdown, 'It asks the Acting Commissioner to “work more closely with U.S. Customs & Border Protection and other law enforcement agencies to take these illicit drugs off the market and hold the companies selling them accountable,”'));
        // The held China lines are untouched.
        $this->assertSame(1, substr_count($markdown, '## Outside the U.S.: China import and export rules (1 December 2026)'));
    }

    public function test_the_new_text_passes_the_content_gates(): void
    {
        $compounded = (string) file_get_contents(resource_path('content/educational/'.self::COMPOUNDED.'.md'));
        $legality = (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));
        $vue = (string) file_get_contents(base_path(self::VUE));
        $note = substr($vue, (int) strpos($vue, '<aside'), (int) strpos($vue, '</aside>') - (int) strpos($vue, '<aside'));
        $new = [
            'compounded' => $this->line($compounded, 'One outside example').$this->line($compounded, '26. '),
            'legality' => $this->line($legality, '- **Later report, 9 December 2026').$this->line($legality, '10a. '),
            'vue' => $note,
        ];
        $forbidden = [
            // No sellers, clinics or compounders, and no lab names: ABC names none of them in the pages used.
            'Zelle', 'felon', 'Christina', 'Meghan King', 'David Herman', 'Eli Lilly',
            // Banned wording on the three insertions.
            'grey market', 'gray market', 'grey-market', 'gray-market', 'verified', 'best ', 'better', 'superior', 'winner', 'safe to', 'recommend',
            // No pricing, coupon or buy wording.
            'price', 'coupon', 'discount', ' buy', 'order now',
            // No reconstitution or medical advice.
            'reconstitut', 'inject yourself', 'you should', 'dose of', 'dosage of',
            '/workspace/',
        ];
        foreach ($new as $name => $text) {
            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsStringIgnoringCase($needle, $text, $name.': '.$needle);
            }
            $this->assertDoesNotMatchRegularExpression('/\d\s?mg\b/i', $text, $name);
            $this->assertDoesNotMatchRegularExpression('/\d\s?mL\b/', $text, $name);
        }
        // The new text carries no "%" or "percent" (the legality guide keeps the original 7 and 30 Nov gate unchanged).
        foreach ($new as $name => $text) {
            $this->assertDoesNotMatchRegularExpression('/%|percent/i', $text, $name);
        }
        // 14 of 22 is never shown as a percent.
        foreach ([$new['compounded'], $new['vue']] as $text) {
            $this->assertStringContainsString('14 of the 22', $text);
            $this->assertDoesNotMatchRegularExpression('/64\s?%|63\.6|64 percent/', $text);
        }
    }

    public function test_testing_labs_note_is_dated_attributed_and_leaves_titles_and_seo_alone(): void
    {
        $vue = (string) file_get_contents(base_path(self::VUE));
        foreach ([
            'As of 10 December 2026: ABC News reported that its Investigative and Medical units purchased 22 vials of unapproved peptides online and that, according to results from an independent testing laboratory, 14 of the 22 failed at least one major safety, purity or dosing standard.',
            'ABC listed three vials that did not contain the substance named on the label, four with sterility concerns, five that did not match FDA dosage thresholds, and three with potentially dangerous endotoxin contamination. Those category counts are ABC\'s and may overlap.',
            'This is one outlet\'s test of a small sample, not a rate for any group of sellers. ABC does not name the laboratory. Peptidemap does not test products, and the labs listed below are the ones vendors name on their own storefronts.',
            'href="'.self::ABC_A.'"',
            'ABC News, “‘Something entirely unknown’: ABC News investigation shows potential dangers of wellness peptides,” 9 December 2026',
        ] as $needle) {
            $this->assertSame(1, substr_count($vue, $needle), $needle);
        }
        // The note sits between the hero and the lab list.
        $this->assertTrue(strpos($vue, 'Peptidemap does not test products.') < strpos($vue, 'abc-news-peptide-testing"'));
        $this->assertTrue(strpos($vue, 'abc-news-peptide-testing"') < strpos($vue, 'v-for="lab in lab_sections"'));
        // The existing locked copy is intact.
        $this->assertStringNotContainsString('verified vendors', $vue);
        $this->assertStringNotContainsString('Trust & Verification', $vue);

        // Controller: title and meta description are exactly the pre-existing strings.
        $controller = (string) file_get_contents(app_path('Http/Controllers/Frontend/LandingPageController.php'));
        $this->assertSame(1, substr_count($controller, "'title' => 'Third-Party Testing Labs — Which Peptide Vendors Use Which Lab',"));
        $this->assertSame(1, substr_count($controller, "'description' => 'Listed vendors grouped by the third-party lab named on their storefront (Janoshik Analytical, BioTech Analytical). Peptidemap does not test products.',"));
        $this->assertTrue(class_exists(LandingPageController::class));
    }

    public function test_rendered_guides_pass_the_content_gates(): void
    {
        $this->plant();
        (new Dec10)->run();
        $this->get('/guides/'.self::COMPOUNDED)->assertOk()->assertSee(self::NEW[self::COMPOUNDED][1]);
        $this->get('/guides/'.self::LEGALITY)->assertOk()->assertSee(self::NEW[self::LEGALITY][1]);
        $html = html_entity_decode((string) $this->row(self::COMPOUNDED)->content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('ABC News reported that its Investigative and Medical units purchased 22 vials online', $html);
        foreach (['HHS/FDA', 'grey market', 'gray market', 'grey-market', 'gray-market'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $html, $needle);
        }
        $legality = html_entity_decode((string) $this->row(self::LEGALITY)->content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('690 shipments totaling 31,000 units of unapproved peptides', $legality);
        $this->assertStringContainsString(self::ABC_B, $legality);
        // The warning-letter recipients stay out of every page this update writes.
        foreach (['U2lhdm9zaA==', 'RHJCcmFpblJY', 'ZHJicmFpbnJ4'] as $b) {
            $this->assertStringNotContainsStringIgnoringCase(base64_decode($b), $html.$legality);
        }
    }

    private function line(string $text, string $prefix): string
    {
        foreach (explode("\n", $text) as $line) {
            if (str_starts_with($line, $prefix)) {
                return $line."\n";
            }
        }
        $this->fail('line not found: '.$prefix);
    }

    /** @return array<string, array{html: string, read_time: string, sha256: string}> */
    private function fixture(): array
    {
        $decoded = json_decode((string) file_get_contents(base_path('tests/fixtures/dec10-guides-main-render.json')), true);
        $this->assertIsArray($decoded);
        $this->assertSame([self::COMPOUNDED, self::LEGALITY], array_keys($decoded));

        return $decoded;
    }

    private function plant(): void
    {
        foreach ($this->fixture() as $slug => $entry) {
            $this->row($slug)->forceFill([
                'content' => $entry['html'],
                'reading_time' => $entry['read_time'],
            ])->saveQuietly();
        }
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

    private function key(string $slug): string
    {
        return 'guide:'.$slug.'.content';
    }

    /** @return array<string, int> */
    private function ids(): array
    {
        $ids = [];
        foreach (array_keys(Dec10::PAGES) as $slug) {
            $ids[$slug] = $this->row($slug)->id;
        }

        return $ids;
    }

    /** @return array<string, string|null> */
    private function snapshot(): array
    {
        $out = [];
        foreach (array_keys(Dec10::PAGES) as $slug) {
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
