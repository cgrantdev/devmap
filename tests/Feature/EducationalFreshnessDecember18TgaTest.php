<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Http\Controllers\Frontend\LandingPageController;
use App\Models\EducationalGuide;
use App\Support\GuardedFieldWriter;
use App\Support\SimpleMarkdown;
use Database\Seeders\EducationalFreshnessDecember18TgaSeeder as Dec18;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 2026_12_18_200000 freshness update of two guides for Australia's TGA
 * laboratory-testing advisory of 18 Dec 2026 (not linked; names the seller)
 * and The Guardian's 18 Dec 2026 report on New Zealand border seizures and
 * Medsafe warnings, plus the static /testing-labs TGA note (Vue copy).
 */
class EducationalFreshnessDecember18TgaTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_18_200000_guides_tga_nz_peptide_updates_december_18.php';

    private const COMPOUNDED = 'compounded-vs-ruo-peptides';

    private const LEGALITY = 'peptide-legality-fda-ruo-compounding';

    private const OLD = [
        self::COMPOUNDED => ['4a8a265641a5960f8969daaeed03ab7eeaa0b5a0a1782d6ac8dfee560a559d5e', '19 Min Read'],
        self::LEGALITY => ['56cd599e9d214f3262b2e92351bd3bb44a9ff86c4202a81161489bce27e4125c', '47 Min Read'],
    ];

    /** Rendered words and read time after this update. */
    private const NEW = [
        self::COMPOUNDED => [4349, '19 Min Read'],
        self::LEGALITY => [10804, '47 Min Read'],
    ];

    private const GUARDIAN = 'https://www.theguardian.com/world/2026/dec/18/black-market-illegal-peptides-retatrutide-health-nz-au';

    private const TGA_URL = 'tga-testing-finds-unapproved-peptides-do-not-contain-what-their-labels-claim';

    private const VUE = 'resources/js/Pages/Frontend/LandingTestingLabs.vue';

    /** @var list<array{level: string, message: string}> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            $this->logged[] = ['level' => $event->level, 'message' => $event->message];
        });
    }

    public function test_fixture_matches_declared_old_hashes_and_differs_from_new_renders(): void
    {
        $fixture = $this->fixture();
        foreach (self::OLD as $slug => [$sha, $readTime]) {
            $this->assertArrayHasKey($slug, $fixture);
            $entry = $fixture[$slug];
            $this->assertSame($sha, hash('sha256', $entry['html']), $slug);
            $this->assertSame($sha, $entry['sha256'], $slug);
            $this->assertSame($readTime, $entry['read_time'], $slug);
            $this->assertArrayHasKey($sha, Dec18::PAGES[$slug]['old'], $slug);
            $this->assertNotSame($sha, hash('sha256', (new Dec18)->render($slug)), $slug);
        }
    }

    public function test_live_state_rows_are_updated_and_a_second_run_writes_nothing(): void
    {
        $this->plant();
        $ids = $this->ids();

        $seeder = new Dec18;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $catalog = collect($this->catalog());
        foreach (self::NEW as $slug => [$words, $readTime]) {
            $key = $this->key($slug);
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key], $key);
            $this->assertTrue($this->hasLog('info', Dec18::MIGRATION.' '.$key.': updated'), $key);
            $row = $this->row($slug);
            $this->assertSame($ids[$slug], $row->id);
            $this->assertSame((new Dec18)->render($slug), $row->content);
            $this->assertSame($readTime, $row->reading_time);
            $this->assertSame($catalog->firstWhere('slug', $slug)['faq'], $row->seo_schema[0] ?? null);
        }

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Dec18;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        foreach (array_keys(self::NEW) as $slug) {
            $key = $this->key($slug);
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key], $key);
            $this->assertTrue($this->hasLog('info', Dec18::MIGRATION.' '.$key.': already current'), $key);
        }
    }

    public function test_content_drift_skips_only_the_drifted_row_and_still_updates_the_other(): void
    {
        $this->plant();
        $edited = $this->row(self::COMPOUNDED)->content.'<p>Admin edit</p>';
        EducationalGuide::query()->where('slug', self::COMPOUNDED)->update(['content' => $edited]);

        $seeder = new Dec18;
        $seeder->run();

        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key(self::COMPOUNDED)]);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key(self::LEGALITY)]);
        $this->assertSame($edited, $this->row(self::COMPOUNDED)->content);
        $this->assertSame((new Dec18)->render(self::LEGALITY), $this->row(self::LEGALITY)->content);
        $this->assertCount(1, $this->warnings());
        $this->assertStringContainsString('content drift', $this->warnings()[0]);
    }

    public function test_column_drift_missing_row_and_duplicate_slugs_are_guarded(): void
    {
        $this->plant();
        EducationalGuide::query()->where('slug', self::LEGALITY)->update(['title' => 'Edited title']);

        $seeder = new Dec18;
        $seeder->run();

        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key(self::LEGALITY)]);
        $this->assertSame('Edited title', $this->row(self::LEGALITY)->title);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key(self::COMPOUNDED)]);
        $this->assertStringContainsString('column drift: title', $this->warnings()[0]);

        $this->plant();
        EducationalGuide::query()->where('slug', self::COMPOUNDED)->delete();
        $dup = (array) DB::table('educational_guides')->where('slug', self::LEGALITY)->first();
        unset($dup['id']);
        $dup['slug'] = self::LEGALITY.' ';
        DB::table('educational_guides')->insert($dup);

        $this->logged = [];
        $seeder2 = new Dec18;
        $seeder2->run();

        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder2->results[$this->key(self::COMPOUNDED)]);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder2->results[$this->key(self::LEGALITY)]);
        $this->assertCount(2, $this->warnings());
    }

    public function test_migration_up_and_down_are_idempotent_and_non_destructive(): void
    {
        $this->plant();
        $migration = require database_path('migrations/'.self::MIGRATION);
        $migration->up();

        $afterUp = $this->snapshot();
        $migration->down();
        $this->assertSame($afterUp, $this->snapshot());

        $this->logged = [];
        $migration->up();
        $this->assertSame($afterUp, $this->snapshot());
        $this->assertSame([], $this->warnings());
    }

    public function test_word_counts_and_read_times_match_the_18_dec_pin(): void
    {
        foreach (self::NEW as $slug => [$words, $readTime]) {
            $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
            $count = $this->renderedWordCount($markdown);
            $this->assertSame($words, $count, $slug);
            $this->assertSame($readTime, ((int) ceil($count / 230)).' Min Read', $slug);
            $this->assertSame($readTime, collect($this->catalog())->firstWhere('slug', $slug)['read_time'], $slug);
        }
        $this->assertLessThanOrEqual(4370, self::NEW[self::COMPOUNDED][0]);
        $this->assertLessThanOrEqual(10810, self::NEW[self::LEGALITY][0]);
    }

    public function test_faqs_titles_and_seo_are_unchanged(): void
    {
        $catalog = collect($this->catalog());
        foreach ([self::COMPOUNDED => 6, self::LEGALITY => 7] as $slug => $faqCount) {
            $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
            $entry = $catalog->firstWhere('slug', $slug);
            $faq = substr($markdown, (int) strpos($markdown, "\n## FAQ"));
            $faq = substr($faq, 0, (int) strpos($faq, "\n## Sources"));
            preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
            $pairs = array_map(fn ($x) => [$x[1], $x[2]], $m);
            $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $entry['faq']['mainEntity']);
            $this->assertSame($schema, $pairs, $slug);
            $this->assertCount($faqCount, $entry['faq']['mainEntity'], $slug);
        }
    }

    public function test_insertions_sources_and_testing_labs_note_are_in_place(): void
    {
        $legality = (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));
        $tgaBullet = '- **TGA laboratory-testing advisory, 18 December 2026.** TGA lab testing of unapproved products from an Australian online seller found TB-500-labeled products with no detectable TB-500, a PAL GHK-labeled product containing Brilliant Blue FCF colorant instead of PAL GHK, and a GHK-Cu-labeled product containing more than six times the labeled amount [13a].';
        $nzBullet = '- **New Zealand (press-reported; The Guardian, 18 December 2026).** The Guardian reported that New Zealand border control seized 840 parcels containing suspected peptides and related products in 2026 — more than double the 2025 total — and that Medsafe recorded 13 adverse-reaction reports and six hospitalisations possibly linked to peptides, classifying peptides as prescription medicines [13b].';
        $this->assertSame(1, substr_count($legality, "\n".$tgaBullet."\n"));
        $this->assertSame(1, substr_count($legality, "\n".$nzBullet."\n"));
        $this->assertSame(1, substr_count($legality, "\nAdded 18 December 2026 (checked 18 December 2026):\n"));
        $this->assertSame(1, substr_count($legality, "\n13a. Therapeutic Goods Administration (Australia), “TGA testing finds unapproved peptides do not contain what their labels claim,” safety advisory, 18 December 2026 (not linked; the advisory names the seller).\n"));
        $this->assertSame(1, substr_count($legality, "\n13b. Eva Corlett, “‘If anything happens, it’s my own fault’: inside New Zealand’s blackmarket boom in injectable peptides,” The Guardian, 18 December 2026 (press report): [theguardian.com](".self::GUARDIAN.")\n"));

        $compounded = (string) file_get_contents(resource_path('content/educational/'.self::COMPOUNDED.'.md'));
        $compPara = "A regulator laboratory example from outside the U.S.: on 18 December 2026 Australia's Therapeutic Goods Administration (TGA) reported testing unapproved peptide products from an Australian online seller [27] [primary] (not linked). TGA testing found multiple TB-500-labeled products with no detectable TB-500, a PAL GHK-labeled product containing Brilliant Blue FCF colorant instead of PAL GHK, and a GHK-Cu-labeled product containing more than six times the labeled amount [27].";
        $this->assertSame(1, substr_count($compounded, "\n".$compPara."\n"));
        $this->assertSame(1, substr_count($compounded, "\n".'27. Therapeutic Goods Administration (Australia), "TGA testing finds unapproved peptides do not contain what their labels claim," safety advisory, 18 Dec 2026 (not linked; the advisory names the seller). [primary]'));

        $vue = (string) file_get_contents(base_path(self::VUE));
        $this->assertSame(1, substr_count($vue, 'id="tga-peptide-testing"'));
        $this->assertSame(1, substr_count($vue, "Outside lab testing of unapproved peptides: Australia's TGA, 18 December 2026"));
        $this->assertSame(1, substr_count($vue, 'Brilliant Blue FCF (a synthetic blue colorant) and no detectable PAL GHK'));
        $this->assertSame(1, substr_count($vue, 'more than six times the labeled amount'));
        $this->assertSame(1, substr_count($vue, '(not linked; the advisory names the seller)'));
        $this->assertTrue(strpos($vue, 'id="abc-news-peptide-testing"') < strpos($vue, 'id="tga-peptide-testing"'));
        $this->assertTrue(strpos($vue, 'id="tga-peptide-testing"') < strpos($vue, 'v-for="lab in lab_sections"'));
        $this->assertTrue(class_exists(LandingPageController::class));
    }

    public function test_all_new_text_passes_standing_no_naming_mg_percent_and_copy_gates(): void
    {
        $legality = (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));
        $compounded = (string) file_get_contents(resource_path('content/educational/'.self::COMPOUNDED.'.md'));
        $vue = (string) file_get_contents(base_path(self::VUE));
        $tgaAsideStart = (int) strpos($vue, "<aside\n          id=\"tga-peptide-testing\"");
        $tgaAsideEnd = (int) strpos($vue, '</aside>', $tgaAsideStart);
        $tgaAside = substr($vue, $tgaAsideStart, $tgaAsideEnd - $tgaAsideStart);

        $new = [
            'legality' => $this->line($legality, '- **TGA laboratory-testing advisory').$this->line($legality, '- **New Zealand (press-reported').$this->line($legality, '13a. ').$this->line($legality, '13b. '),
            'compounded' => $this->line($compounded, 'A regulator laboratory example').$this->line($compounded, '27. '),
            'vue' => $tgaAside,
        ];

        $sellerTokens = array_map('base64_decode', [
            'V2VpZ2h0IExvc3MgQ2hlbXM=',
            'd2VpZ2h0bG9zc2NoZW1z',
        ]);

        $forbidden = array_merge($sellerTokens, [
            self::TGA_URL,
            'grey market', 'gray market', 'grey-market', 'gray-market',
            'verified', 'best ', 'better', 'superior', 'winner', 'safe to', 'recommend',
            'price', 'coupon', 'discount', ' buy', 'order now',
            'reconstitut', 'inject yourself', 'you should', 'dose of', 'dosage of',
            '/workspace/',
        ]);

        foreach ($new as $name => $text) {
            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsStringIgnoringCase($needle, $text, $name.': '.$needle);
            }
            $this->assertDoesNotMatchRegularExpression('/\bWLC\b/i', $text, $name);
            $this->assertDoesNotMatchRegularExpression('/\d\s?mg\b/i', $text, $name);
            $this->assertDoesNotMatchRegularExpression('/\d\s?mL\b/', $text, $name);
            $this->assertDoesNotMatchRegularExpression('/%|percent/i', $text, $name);
        }

        // Whole legality guide (excluding URL-encoded query/path escapes in earlier links) has zero % or percent.
        $legalityNoUrls = (string) preg_replace('~https?://\S+~', '', $legality);
        $this->assertDoesNotMatchRegularExpression('/%|percent/i', $legalityNoUrls);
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
        $decoded = json_decode((string) file_get_contents(base_path('tests/fixtures/dec18-guides-main-render.json')), true);
        $this->assertIsArray($decoded);
        $this->assertSame([self::COMPOUNDED, self::LEGALITY], array_keys($decoded));

        return $decoded;
    }

    private function plant(): void
    {
        EducationalGuide::query()->whereIn('slug', array_keys(self::OLD))->delete();
        EducationalContentPublisher::syncOnly(array_keys(self::OLD));
        foreach ($this->fixture() as $slug => $entry) {
            EducationalGuide::query()->where('slug', $slug)->update([
                'content' => $entry['html'],
                'reading_time' => $entry['read_time'],
            ]);
        }
        $this->logged = [];
    }

    /** @return array<string, int> */
    private function ids(): array
    {
        $ids = [];
        foreach (array_keys(self::OLD) as $slug) {
            $ids[$slug] = (int) $this->row($slug)->id;
        }

        return $ids;
    }

    private function row(string $slug): EducationalGuide
    {
        return EducationalGuide::query()->where('slug', $slug)->firstOrFail();
    }

    private function key(string $slug): string
    {
        return 'guide:'.$slug.'.content';
    }

    private function snapshot(): string
    {
        $parts = [];
        foreach (array_keys(self::OLD) as $slug) {
            $row = $this->row($slug);
            $parts[] = $slug.'|'.$row->content.'|'.$row->reading_time.'|'.json_encode($row->seo_schema);
        }

        return implode("\n---\n", $parts);
    }

    private function renderedWordCount(string $markdown): int
    {
        $html = SimpleMarkdown::toHtml($markdown);
        $text = html_entity_decode(preg_replace('/<[^>]+>/', ' ', $html) ?? $html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match_all('/\S+/', $text);
    }

    /** @return list<array<string, mixed>> */
    private function catalog(): array
    {
        $catalog = (new ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
        $this->assertIsArray($catalog);

        return $catalog;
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
