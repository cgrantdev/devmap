<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\EducationalGuide;
use App\Support\GuardedFieldWriter;
use App\Support\SimpleMarkdown;
use Database\Seeders\EducationalWada2027December23Seeder as Wada;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use ReflectionMethod;
use Tests\TestCase;

class EducationalWada2027December23Test extends TestCase
{
    use RefreshDatabase;

    private const LEGALITY = 'peptide-legality-fda-ruo-compounding';

    /** @var array<string, array{0: string, 1: string}> */
    private const OLD = [
        self::LEGALITY => ['af320380fdd24d5a80dc4d200910dae411b54b52c7e50a1833f693c6e685c86b', '48 Min Read'],
    ];

    /** @var array<string, array{0: int, 1: string}> */
    private const NEW = [
        self::LEGALITY => [11027, '48 Min Read'],
    ];

    /** @var list<array{level: string, message: string}> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->logged = [];
        Log::listen(function ($event): void {
            $this->logged[] = ['level' => $event->level, 'message' => $event->message];
        });
    }

    public function test_migration_slot_is_unique_and_follows_hhs_slot(): void
    {
        $files = glob(database_path('migrations/2026_12_23_210000_*.php')) ?: [];
        $this->assertCount(1, $files);
        $this->assertSame('2026_12_23_210000_guides_wada_2027_december_23.php', basename($files[0]));
        $this->assertSame(['2026_12_23_200000_guides_and_blog_hhs_final_503a_december_23.php'], array_map('basename', glob(database_path('migrations/2026_12_23_200000_*.php')) ?: []));
    }

    public function test_fixture_hashes_match_accepted_main_renders(): void
    {
        $fixture = $this->fixture();
        foreach (self::OLD as $slug => [$sha, $readTime]) {
            $entry = $fixture[$slug];
            $this->assertSame($sha, hash('sha256', $entry['html']), $slug);
            $this->assertSame($sha, $entry['sha256'], $slug);
            $this->assertSame($readTime, $entry['read_time'], $slug);
            $this->assertArrayHasKey($sha, Wada::PAGES[$slug]['old'], $slug);
            $this->assertNotSame($sha, hash('sha256', (new Wada)->render($slug)), $slug);
        }
    }

    public function test_live_state_rows_update_cleanly_and_second_run_writes_nothing(): void
    {
        $this->plant();
        $ids = $this->ids();

        $seeder = new Wada;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $catalog = collect($this->catalog());
        foreach (self::NEW as $slug => [$words, $readTime]) {
            $key = $this->key($slug);
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key], $key);
            $this->assertTrue($this->hasLog('info', Wada::MIGRATION.' '.$key.': updated'), $key);
            $row = $this->row($slug);
            $this->assertSame($ids[$slug], $row->id);
            $this->assertSame((new Wada)->render($slug), $row->content);
            $readCol = Wada::PAGES[$slug]['read_column'];
            $this->assertSame($readTime, $row->getAttribute($readCol), $slug);
            $this->assertSame($catalog->firstWhere('slug', $slug)['faq'], $row->seo_schema[0] ?? null, $slug);
        }

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Wada;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        foreach (array_keys(self::NEW) as $slug) {
            $key = $this->key($slug);
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key], $key);
            $this->assertTrue($this->hasLog('info', Wada::MIGRATION.' '.$key.': already current'), $key);
        }
    }

    public function test_content_drift_skips_the_row(): void
    {
        $this->plant();
        $guide = $this->row(self::LEGALITY);
        $guide->content = '<p>admin custom edit</p>';
        $guide->save();

        $seeder = new Wada;
        $seeder->run();

        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key(self::LEGALITY)]);
        $this->assertSame('<p>admin custom edit</p>', $this->row(self::LEGALITY)->content);
        $this->assertSame('48 Min Read', $this->row(self::LEGALITY)->reading_time);
        $this->assertCount(1, $this->warnings());
    }

    public function test_column_drift_on_seo_description_skips_the_row(): void
    {
        $this->plant();
        $guide = $this->row(self::LEGALITY);
        $guide->seo_description = 'Edited by the meta team.';
        $guide->save();
        $before = $this->row(self::LEGALITY)->content;

        $seeder = new Wada;
        $seeder->run();

        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key(self::LEGALITY)]);
        $this->assertSame($before, $this->row(self::LEGALITY)->content);
        $this->assertSame('Edited by the meta team.', $this->row(self::LEGALITY)->seo_description);
        $this->assertCount(1, $this->warnings());
        $this->assertStringContainsString('column drift: seo_description', $this->warnings()[0]);
    }

    public function test_migration_up_is_idempotent_and_down_is_a_noop(): void
    {
        $this->plant();
        $migration = require database_path('migrations/2026_12_23_210000_guides_wada_2027_december_23.php');
        $migration->up();
        $afterUp = $this->snapshot();
        $this->assertSame([], $this->warnings());

        $this->logged = [];
        $migration->up();
        $this->assertSame($afterUp, $this->snapshot());
        $this->assertSame([], $this->warnings());

        $migration->down();
        $this->assertSame($afterUp, $this->snapshot());
    }

    public function test_word_counts_read_times_and_faq_parity(): void
    {
        $catalog = collect($this->catalog());
        foreach (self::NEW as $slug => [$words, $readTime]) {
            $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
            $count = $this->renderedWordCount($markdown);
            $this->assertSame($words, $count, $slug);
            $this->assertSame($readTime, ((int) ceil($count / 230)).' Min Read', $slug);
            $entry = $catalog->firstWhere('slug', $slug);
            $this->assertSame($readTime, $entry['read_time'], $slug);

            $faqStart = strpos($markdown, "\n## FAQ");
            $this->assertNotFalse($faqStart, $slug);
            $faq = substr($markdown, (int) $faqStart);
            $faq = substr($faq, 0, (int) strpos($faq, "\n## Sources"));
            preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
            $pairs = array_map(fn ($x) => [$x[1], str_replace('*', '', $x[2])], $m);
            $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $entry['faq']['mainEntity']);
            $this->assertSame($schema, $pairs, $slug);
            $this->assertCount(7, $entry['faq']['mainEntity'], $slug);
        }
    }

    public function test_copy_updates_and_content_gates(): void
    {
        $legality = (string) file_get_contents(resource_path('content/educational/'.self::LEGALITY.'.md'));

        $line = '**As of 23 December 2026.** The [WADA 2027 Prohibited List](https://www.wada-ama.org/en/resources/2027-prohibited-list), which comes into effect on 1 January 2027, adds SLU-PP-332 and SLU-PP-915 under S4.4 Metabolic Modulators and names peptides as examples under S0 Non-approved substances. A WADA listing is about sport anti-doping rules, not legal status.';
        $this->assertSame(1, substr_count($legality, "
".$line."
"));

        // The line sits inside the "WADA / sport (briefly)" section, after its closing sentence.
        $section = substr($legality, (int) strpos($legality, "
## WADA / sport (briefly)"));
        $section = substr($section, 0, (int) strpos($section, "
## Military service members"));
        $this->assertStringContainsString($line, $section);
        $this->assertGreaterThan(strpos($section, 'A blend containing a prohibited substance'), strpos($section, $line));

        $this->assertSame(1, substr_count($legality, "
15a. World Anti-Doping Agency, “2027 Prohibited List” (enters into force 1 January 2027)"));
        $this->assertStringContainsString('https://www.wada-ama.org/en/resources/2027-prohibited-list', $legality);

        // FAQ untouched: still says WADA governs athletes, separate from FDA compounding.
        $faq = substr($legality, (int) strpos($legality, "
## FAQ"));
        $faq = substr($faq, 0, (int) strpos($faq, "
## Sources"));
        $this->assertStringNotContainsString('2027', $faq);

        $this->assertDoesNotMatchRegularExpression('/%|percent/i', (string) preg_replace('~https?://\S+~', '', $legality));
        $this->assertDoesNotMatchRegularExpression('/\b\d+(\.\d+)?\s?mg\b/i', $legality);
    }

    public function test_meta_descriptions_and_slu_encyclopedia_are_unchanged(): void
    {
        $entry = collect($this->catalog())->firstWhere('slug', self::LEGALITY);
        $draft = 'Educational explainer: FDA approval vs 503A compounding vs RUO, plus the draft HHS interim peptide enforcement-discretion policy of October 2026.';
        $this->assertSame($draft, $entry['seo_description']);
        $this->assertSame($draft, $entry['og_description']);

        $profile = (string) file_get_contents(app_path('Support/SluPp332Profile.php'));
        $this->assertStringContainsString('This page does not interpret sport-rule status.', $profile);
        $this->assertStringNotContainsString('2027', $profile);
    }

    /** @return array<string, array{html: string, read_time: string, sha256: string}> */
    private function fixture(): array
    {
        $raw = (string) file_get_contents(base_path('tests/fixtures/dec23-wada-main-render.json'));
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function plant(): void
    {
        EducationalContentPublisher::syncOnly(array_keys(self::OLD));
        $fixture = $this->fixture();
        foreach (self::OLD as $slug => [$sha, $readTime]) {
            $row = $this->row($slug);
            $row->content = $fixture[$slug]['html'];
            $row->setAttribute(Wada::PAGES[$slug]['read_column'], $readTime);
            $row->save();
        }
    }

    private function row(string $slug): Model
    {
        $model = EducationalGuide::class;

        return $model::query()->where('slug', $slug)->firstOrFail();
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

    private function snapshot(): string
    {
        $parts = [];
        foreach (array_keys(self::OLD) as $slug) {
            $row = $this->row($slug);
            $readCol = Wada::PAGES[$slug]['read_column'];
            $parts[] = $slug.'|'.$row->content.'|'.$row->getAttribute($readCol).'|'.json_encode($row->seo_schema);
        }

        return implode("\n---\n", $parts);
    }

    private function key(string $slug): string
    {
        $prefix = 'guide:';

        return $prefix.$slug.'.content';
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
