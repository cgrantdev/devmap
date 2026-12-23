<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Models\EducationalGuide;
use App\Support\GuardedFieldWriter;
use App\Support\SimpleMarkdown;
use Database\Seeders\EducationalHhsFinal503aDecember23Seeder as Dec23;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use ReflectionMethod;
use Tests\TestCase;

class EducationalHhsFinal503aDecember23Test extends TestCase
{
    use RefreshDatabase;

    private const LEGALITY = 'peptide-legality-fda-ruo-compounding';

    private const BPC = 'bpc-157-vs-tb-500-evidence';

    /** @var array<string, array{0: string, 1: string}> */
    private const OLD = [
        self::LEGALITY => ['648c665d12a061510bf8912b8b31510c0a746d1e36964943236940a73b724053', '47 Min Read'],
        self::BPC => ['75064f444d7162877dfa5291c7a85e6e22ed424eab430395536c3004d907e675', '20 Min Read'],
    ];

    /** @var array<string, array{0: int, 1: string}> */
    private const NEW = [
        self::LEGALITY => [11027, '48 Min Read'],
        self::BPC => [4557, '20 Min Read'],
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

    public function test_migration_slot_is_unique_and_wada_slot_holds_wada_migration(): void
    {
        $files = glob(database_path('migrations/2026_12_23_200000_*.php')) ?: [];
        $this->assertCount(1, $files);
        $this->assertSame('2026_12_23_200000_guides_and_blog_hhs_final_503a_december_23.php', basename($files[0]));
        $this->assertSame(['2026_12_23_210000_guides_wada_2027_december_23.php'], array_map('basename', glob(database_path('migrations/2026_12_23_210000_*.php')) ?: []));
    }

    public function test_fixture_hashes_match_accepted_main_renders(): void
    {
        $fixture = $this->fixture();
        foreach (self::OLD as $slug => [$sha, $readTime]) {
            $entry = $fixture[$slug];
            $this->assertSame($sha, hash('sha256', $entry['html']), $slug);
            $this->assertSame($sha, $entry['sha256'], $slug);
            $this->assertSame($readTime, $entry['read_time'], $slug);
            $this->assertArrayHasKey($sha, Dec23::PAGES[$slug]['old'], $slug);
            $this->assertNotSame($sha, hash('sha256', (new Dec23)->render($slug)), $slug);
        }
    }

    public function test_live_state_rows_update_cleanly_and_second_run_writes_nothing(): void
    {
        $this->plant();
        $ids = $this->ids();

        $seeder = new Dec23;
        $seeder->run();

        $this->assertSame([], $this->warnings());
        $catalog = collect($this->catalog());
        foreach (self::NEW as $slug => [$words, $readTime]) {
            $key = $this->key($slug);
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key], $key);
            $this->assertTrue($this->hasLog('info', Dec23::MIGRATION.' '.$key.': updated'), $key);
            $row = $this->row($slug);
            $this->assertSame($ids[$slug], $row->id);
            $this->assertSame((new Dec23)->render($slug), $row->content);
            $readCol = Dec23::PAGES[$slug]['read_column'];
            $this->assertSame($readTime, $row->getAttribute($readCol), $slug);
            $this->assertSame($catalog->firstWhere('slug', $slug)['faq'], $row->seo_schema[0] ?? null, $slug);
        }

        $after = $this->snapshot();
        $this->logged = [];
        $again = new Dec23;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        foreach (array_keys(self::NEW) as $slug) {
            $key = $this->key($slug);
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key], $key);
            $this->assertTrue($this->hasLog('info', Dec23::MIGRATION.' '.$key.': already current'), $key);
        }
    }

    public function test_content_drift_skips_only_the_drifted_row(): void
    {
        $this->plant();
        $guide = $this->row(self::LEGALITY);
        $guide->content = '<p>admin custom edit</p>';
        $guide->save();

        $seeder = new Dec23;
        $seeder->run();

        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$this->key(self::LEGALITY)]);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$this->key(self::BPC)]);
        $this->assertSame('<p>admin custom edit</p>', $this->row(self::LEGALITY)->content);
        $this->assertSame((new Dec23)->render(self::BPC), $this->row(self::BPC)->content);
        $this->assertCount(1, $this->warnings());
    }

    public function test_migration_up_is_idempotent_and_down_is_a_noop(): void
    {
        $this->plant();
        $migration = require database_path('migrations/2026_12_23_200000_guides_and_blog_hhs_final_503a_december_23.php');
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
        $bpc = (string) file_get_contents(resource_path('content/educational/'.self::BPC.'.md'));

        // Legality guide: final policy update present, no "Draft HHS policy; not finalized." left, no %/percent.
        $this->assertStringContainsString('## Update, 23 December 2026: HHS final 503A enforcement-discretion policy', $legality);
        $this->assertStringContainsString('FR Doc. 2026-26219', $legality);
        $this->assertStringContainsString('scheduled for publication on **23 December 2026**', $legality);
        $this->assertStringNotContainsString('Draft HHS policy; not finalized.', $legality);
        $this->assertSame(6, substr_count($legality, '| Listed in October draft; check final HHS list; not on Bulks List. |'));
        $this->assertStringContainsString('14a. Office of the Secretary, HHS,', $legality);
        $this->assertDoesNotMatchRegularExpression('/%|percent/i', (string) preg_replace('~https?://\S+~', '', $legality));

        // Legality FAQ updated to mention final notice.
        $faq = substr($legality, (int) strpos($legality, "\n## FAQ"));
        $faq = substr($faq, 0, (int) strpos($faq, "\n## Sources"));
        $this->assertStringContainsString('FR Doc. 2026-26219', $faq);
        $this->assertStringContainsString('scheduled for publication on 23 December 2026', $faq);
        $this->assertStringContainsString('FDA rulemaking on the Bulks List is still pending.', $faq);

        // BPC-157 vs TB-500 blog: updated bullet and source 27, no "HHS draft policy (October 2026)." heading.
        $this->assertStringNotContainsString('- **HHS draft policy (October 2026).**', $bpc);
        $this->assertStringContainsString('- **HHS 503A enforcement-discretion policy (October–December 2026).**', $bpc);
        $this->assertStringContainsString('FR Doc. 2026-26219', $bpc);
        $this->assertStringContainsString('scheduled for publication on 23 December 2026', $bpc);
        $this->assertStringContainsString('27. Federal Register (public inspection). FR Doc. 2026-26219', $bpc);
    }

    /** @return array<string, array{html: string, read_time: string, sha256: string}> */
    private function fixture(): array
    {
        $raw = (string) file_get_contents(base_path('tests/fixtures/dec23-hhs-main-render.json'));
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
            $row->setAttribute(Dec23::PAGES[$slug]['read_column'], $readTime);
            $row->save();
        }
    }

    private function row(string $slug): Model
    {
        $model = Dec23::PAGES[$slug]['table'] === 'educational_guides' ? EducationalGuide::class : Blog::class;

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
            $readCol = Dec23::PAGES[$slug]['read_column'];
            $parts[] = $slug.'|'.$row->content.'|'.$row->getAttribute($readCol).'|'.json_encode($row->seo_schema);
        }

        return implode("\n---\n", $parts);
    }

    private function key(string $slug): string
    {
        $prefix = Dec23::PAGES[$slug]['table'] === 'educational_guides' ? 'guide:' : 'blog:';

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
