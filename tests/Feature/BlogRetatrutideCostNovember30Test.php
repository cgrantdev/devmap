<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\AgencyFields;
use App\Support\GuardedFieldWriter;
use App\Support\SafeHtml;
use Carbon\Carbon;
use Database\Seeders\BlogRetatrutideCostNovember30Seeder as Nov30;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 2026_11_30_210000 price refresh of the blog-editor post
 * retatrutide-cost-price-per-mg. The fixture holds the live content and
 * FAQ list read on 30 Nov 2026 08:55 ICT, used only as the guard's old
 * values.
 */
class BlogRetatrutideCostNovember30Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_11_30_210000_blog_retatrutide_cost_refresh_november_30.php';

    private const PATH = '/blog/retatrutide-cost-price-per-mg';

    private const WORDS = 2075;

    /** Vial sizes with a table row, in order, and their listing counts. */
    private const ROWS = [5 => 16, 10 => 42, 15 => 10, 20 => 30, 30 => 31, 40 => 8, 60 => 22, 100 => 4];

    /** Per-arm or efficacy figures: any percent sign or the word. */
    private const PERCENT = '/%|\bpercent/i';

    private const CHEAP = '/\bcheap(est|er)?\b|best[- ](value|deal|price|buy)|\bbargain/i';

    private const DOSING = '/\bdos(e|es|ed|ing|age|ages)\b|\bmicrodos\w*|\bweekly\b|\bper (week|day)\b|\ba week\b|\binject\w*|\breconstitut\w*|\btitrat\w*|\bprotocol\w*|\bcycle\w*|\bsubcutaneous\w*|\bmg\/(week|day|kg)\b|\bunits?\b|\bsyringe\w*|\bbac(teriostatic)? water\b/i';

    /** Lawsuit and FDA warning-letter names checked on 30 Nov 2026 (see PRICES-SOURCE.md). */
    private const GATED_NAMES = [
        'Royal Peptides', 'Pinnacle', 'Peptide Partners', 'NuScience', 'Peak Performance', 'Tex Peptides',
        'Gram Peptides', 'Pink Pony', 'Mile High', 'PekCura', 'Prime Sciences', 'GenoGenix', 'Wholesale Peptide',
        'Astra', 'Legendary Peptides', 'Striker', 'Texas Peptides', 'Lone Star', 'American Peptides', 'Cenexa',
        'LiveWell', 'Medrein', 'MedShape', 'Greenwich', 'Not Peptides', 'Southern Aminos', 'S1Research', 'Evolve',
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

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_migration_slot_and_old_render_hash_are_pinned(): void
    {
        // 210000 is this post's slot. 200000 is left for the parallel
        // 30 Nov guide freshness batch.
        $files = glob(database_path('migrations/2026_11_30_21*.php')) ?: [];
        $this->assertSame([self::MIGRATION], array_map('basename', $files));
        $source = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('BlogRetatrutideCostNovember30Seeder', $source);
        $this->assertStringContainsString('Previous wording is not restored', $source);
        $this->assertSame('2026_11_30_210000', Nov30::MIGRATION);

        $fixture = $this->fixture();
        $this->assertSame(Nov30::OLD_SHA256, hash('sha256', $fixture['html']));
        $this->assertSame(Nov30::OLD_SHA256, $fixture['sha256']);
        $this->assertSame(Nov30::OLD_READ_TIME, $fixture['read_time']);
        $this->assertSame(Nov30::OLD_FAQS, $fixture['faqs']);
        $this->assertSame(Nov30::OLD_UPDATED_AT, $fixture['updated_at']);
        $this->assertNotSame(Nov30::OLD_SHA256, hash('sha256', (new Nov30)->render()));
    }

    public function test_the_post_stays_out_of_the_publisher_catalog(): void
    {
        $this->assertNotContains(Nov30::SLUG, EducationalContentPublisher::blogSlugs());
        $this->assertFileDoesNotExist(resource_path('content/educational/'.Nov30::SLUG.'.md'));
        $this->assertFileExists(resource_path(Nov30::SOURCE));
    }

    public function test_live_row_is_updated_and_a_second_run_writes_nothing(): void
    {
        $other = $this->otherBlog();
        $otherRow = DB::table('blogs')->where('id', $other->id)->first();
        $row = $this->plantLive();
        $before = $row->only(array_keys(Nov30::LIVE) + ['slug' => 'slug']);
        Carbon::setTestNow('2026-11-30 03:00:00');

        $seeder = new Nov30;
        $seeder->run();

        $key = 'blog:'.Nov30::SLUG.'.content';
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key]);
        $this->assertTrue($this->hasLog('info', Nov30::MIGRATION.' '.$key.': updated'));

        $row = Blog::findOrFail($row->id);
        $this->assertSame((new Nov30)->render(), $row->content);
        $this->assertSame(Nov30::NEW_READ_TIME, $row->read_time);
        $this->assertSame(Nov30::faqs(), $row->faqs);
        $this->assertSame([Nov30::faq()], $row->seo_schema);
        $this->assertSame('2026-11-30T03:00:00+00:00', $row->updated_at->copy()->utc()->toIso8601String());
        $this->assertEquals($before, $row->only(array_keys($before)));
        $this->assertSame('Retatrutide Cost: How Research Listings Are Priced Per Milligram', $row->title);
        $this->assertSame('retatrutide-cost-price-per-mg', $row->slug);
        $this->assertSame('2026-11-19', $row->published_at->toDateString());
        $this->assertEquals($otherRow, DB::table('blogs')->where('id', $other->id)->first());

        $after = DB::table('blogs')->orderBy('id')->get()->toArray();
        $this->logged = [];
        Carbon::setTestNow('2026-11-30 05:00:00');
        $again = new Nov30;
        $again->run();
        $this->assertEquals($after, DB::table('blogs')->orderBy('id')->get()->toArray());
        $this->assertSame([], $this->warnings());
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key]);
        $this->assertTrue($this->hasLog('info', Nov30::MIGRATION.' '.$key.': already current'));
    }

    public function test_the_migration_file_runs_the_guarded_seeder(): void
    {
        $row = $this->plantLive();
        $migration = require database_path('migrations/'.self::MIGRATION);
        $migration->up();
        $this->assertSame((new Nov30)->render(), Blog::findOrFail($row->id)->content);
        $migration->down();
        $this->assertSame((new Nov30)->render(), Blog::findOrFail($row->id)->content);
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function driftCases(): array
    {
        return [
            'content edited' => ['content drift', ['content' => '<p>Edited in the blog editor.</p>']],
            'title edited' => ['column drift: title', ['title' => 'Retatrutide Price Per mg']],
            'seo title edited' => ['column drift: seo_page_title', ['seo_page_title' => 'Retatrutide Price']],
            'meta edited' => ['column drift: seo_description', ['seo_description' => 'New meta.']],
            'og title edited' => ['column drift: seo_og_title', ['seo_og_title' => 'New OG']],
            'og description edited' => ['column drift: seo_og_description', ['seo_og_description' => 'New OG text.']],
            'og image edited' => ['column drift: seo_og_image', ['seo_og_image' => '/storage/blogs/other.webp']],
            'tags edited' => ['column drift: tags', ['tags' => ['Retatrutide']]],
            'image edited' => ['column drift: image', ['image' => '/storage/blogs/other.webp']],
            'unpublished' => ['column drift: status', ['status' => 'draft']],
            'featured' => ['column drift: is_featured', ['is_featured' => true]],
            'read time edited' => ['column drift: read_time', ['read_time' => '8 Min Read']],
            'faq edited' => ['column drift: faqs', ['faqs' => [['question' => 'New?', 'answer' => 'Yes.']]]],
            'saved since' => ['column drift: updated_at', ['updated_at' => '2026-11-25 10:00:00']],
        ];
    }

    #[DataProvider('driftCases')]
    public function test_an_edit_since_30_nov_is_a_guard_mismatch_and_nothing_is_written(string $reason, array $edit): void
    {
        $row = $this->plantLive($edit);
        $before = (array) DB::table('blogs')->where('id', $row->id)->first();

        $seeder = new Nov30;
        $seeder->run();

        $key = 'blog:'.Nov30::SLUG.'.content';
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results[$key]);
        $this->assertTrue($this->hasLog('warning', Nov30::MIGRATION.' '.$key.': '.GuardedFieldWriter::MISMATCH.' ('.$reason.')'), $reason);
        $this->assertEquals($before, (array) DB::table('blogs')->where('id', $row->id)->first());
    }

    public function test_null_og_fields_match_the_live_page_and_pass(): void
    {
        $row = $this->plantLive(['seo_og_description' => null, 'seo_og_image' => null]);
        (new Nov30)->run();
        $this->assertSame([], $this->warnings());
        $this->assertSame(Nov30::NEW_READ_TIME, Blog::findOrFail($row->id)->read_time);
    }

    public function test_missing_and_duplicate_rows_are_mismatches(): void
    {
        $seeder = new Nov30;
        $seeder->run();
        $this->assertTrue($this->hasLog('warning', Nov30::MIGRATION.' blog:'.Nov30::SLUG.'.content: '.GuardedFieldWriter::MISMATCH.' (missing row)'));

        $this->plantLive();
        $this->plantLive(['slug' => ' Retatrutide-Cost-Price-Per-MG']);
        $before = DB::table('blogs')->orderBy('id')->get()->toArray();
        $seeder->run();
        $this->assertTrue($this->hasLog('warning', Nov30::MIGRATION.' blog:'.Nov30::SLUG.'.content: '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)'));
        $this->assertEquals($before, DB::table('blogs')->orderBy('id')->get()->toArray());
    }

    public function test_word_count_and_read_time(): void
    {
        $words = $this->renderedWordCount((new Nov30)->render());
        $this->assertSame(self::WORDS, $words);
        $this->assertSame(Nov30::NEW_READ_TIME, ((int) ceil($words / 230)).' Min Read');
    }

    public function test_render_is_stable_under_the_blog_editor_sanitiser(): void
    {
        $html = (new Nov30)->render();
        $this->assertSame($html, SafeHtml::clean($html));
    }

    public function test_markdown_faq_blogs_faqs_and_json_ld_are_identical(): void
    {
        $markdown = (string) file_get_contents(resource_path(Nov30::SOURCE));
        $faq = substr($markdown, strpos($markdown, "\n## FAQ\n"));
        $faq = substr($faq, 0, strpos($faq, "\n## Sources"));
        preg_match_all('/^### (.+)\n\n(.+)$/m', $faq, $m, PREG_SET_ORDER);
        $md = array_map(fn ($x) => [$x[1], $x[2]], $m);
        $schema = array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], Nov30::faq()['mainEntity']);

        $this->assertCount(AgencyFields::MAX_FAQS, Nov30::FAQ);
        $this->assertSame(Nov30::FAQ, $md);
        $this->assertSame(Nov30::FAQ, $schema);
        $this->assertSame(Nov30::faqs(), AgencyFields::faqs(Nov30::faqs()));
        $this->assertSame(Nov30::FAQ_ID, Nov30::faq()['@id']);

        $this->plantLive();
        (new Nov30)->run();
        $props = $this->get(self::PATH)->assertOk()->viewData('page')['props'];
        $this->assertSame(Nov30::faqs(), $props['faqs']);
        $nodes = array_values(array_filter($props['seo']['schema'], fn ($n) => ($n['@type'] ?? null) === 'FAQPage'));
        $this->assertCount(1, $nodes);
        $this->assertSame(Nov30::faq(), $nodes[0]);
        // The markdown FAQ block is the duplicate copy and is not rendered twice.
        $this->assertStringNotContainsString('<h2>FAQ</h2>', $props['blog']['content']);
        $this->assertStringContainsString('<h2>Sources</h2>', $props['blog']['content']);
    }

    public function test_per_size_faqs_describe_listed_prices_only(): void
    {
        $sizes = [];
        foreach (Nov30::FAQ as [$question, $answer]) {
            if (! preg_match('/^What is the listed price of a (\d+)mg retatrutide vial\?$/', $question, $q)) {
                continue;
            }
            $sizes[] = (int) $q[1];
            $this->assertMatchesRegularExpression('/^On 30 November 2026, \d+ single-vial US-dollar listings for '.$q[1].'mg had a median listed price of \$[\d.]+, about \$[\d.]+ per mg\. Listed prices ran from \$[\d.]+ to \$[\d.]+, before any coupon or shipping\./', $answer);
            $this->assertStringContainsString(self::ROWS[(int) $q[1]].' single-vial', $answer);
        }
        $this->assertSame(array_keys(self::ROWS), $sizes);
    }

    public function test_table_has_one_row_per_listed_size_including_15_40_and_100mg(): void
    {
        $html = (new Nov30)->render();
        preg_match_all('/<tr><td>(\d+)mg<\/td><td>(\d+)<\/td>/', $html, $m, PREG_SET_ORDER);
        $rows = [];
        foreach ($m as $row) {
            $rows[(int) $row[1]] = (int) $row[2];
        }
        $this->assertSame(self::ROWS, $rows);
        $this->assertSame(array_sum(self::ROWS) + 9, 172);
        $this->assertStringContainsString('read 30 November 2026', $html);
        $this->assertStringNotContainsString('16 November 2026', $html);
    }

    public function test_rendered_page_passes_the_price_page_gates(): void
    {
        $this->plantLive();
        (new Nov30)->run();
        $response = $this->get(self::PATH)->assertOk();
        $page = html_entity_decode((string) $response->getContent(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $props = $response->viewData('page')['props'];
        $body = html_entity_decode(strip_tags((string) $props['blog']['content']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faqText = implode("\n", array_merge(...array_map(fn ($p) => [$p[0], $p[1]], Nov30::FAQ)));
        $markdown = (string) file_get_contents(resource_path(Nov30::SOURCE));

        foreach (['body' => $body, 'faq' => $faqText, 'markdown' => $markdown] as $label => $text) {
            $prose = preg_replace('#https?://\S+#', '', $text) ?? $text;
            $this->assertDoesNotMatchRegularExpression(self::PERCENT, $prose, $label);
            $this->assertDoesNotMatchRegularExpression(self::CHEAP, $prose, $label);
            $this->assertDoesNotMatchRegularExpression(self::DOSING, $prose, $label);
            $this->assertDoesNotMatchRegularExpression('/\b(trial|TRIUMPH|weight[- ]loss|efficacy|lost|reduction)\b/i', $prose, $label);
            $this->assertDoesNotMatchRegularExpression('/\b(i|we) (tried|used|took|ran)\b|\breddit\b|\banecdot\w*|\buser reports?\b/i', $prose, $label);
            $this->assertDoesNotMatchRegularExpression('/\b(should|recommend\w*|consult)\b/i', $prose, $label);
            foreach (self::GATED_NAMES as $name) {
                $this->assertStringNotContainsStringIgnoringCase($name, $prose, $label.' '.$name);
            }
        }
        // Whole page, related cards included: no percentage figure anywhere.
        $this->assertDoesNotMatchRegularExpression('/\d\s?%|\d\s?percent\b/i', preg_replace('#https?://\S+#', '', $page) ?? $page);
        $this->assertDoesNotMatchRegularExpression(self::CHEAP, $page);
        $this->assertStringNotContainsString('/go/', (string) $props['blog']['content']);
        $this->assertDoesNotMatchRegularExpression('#href="[^"]*/product/[^"/]+/#', (string) $props['blog']['content']);

        // Title, meta and OG copy are unchanged and carry no buy or coupon wording.
        $seo = $props['seo'];
        $this->assertSame('Retatrutide Cost: Price Per mg Explained | Peptidemap', $seo['title']);
        $this->assertSame('Retatrutide Cost: How Research Listings Are Priced Per Milligram', $seo['h1']);
        $this->assertSame(Nov30::LIVE['seo_description'], $seo['description']);
        foreach ([$seo['title'], $seo['description'], $seo['og_title'], $seo['og_description'], $seo['h1']] as $field) {
            $this->assertDoesNotMatchRegularExpression('/\b(buy|coupon|code|discount|deal|cheap\w*|best|order|sale)\b/i', $field);
        }
        $this->assertSame('10 Min Read', $props['blog']['readTime']);
        $this->assertSame('November 19, 2026', $props['blog']['date']);
    }

    public function test_the_negative_gates_catch_what_they_guard(): void
    {
        foreach (['the cheapest vial', 'Cheaper per mg', 'best value', 'a best-deal listing'] as $bad) {
            $this->assertMatchesRegularExpression(self::CHEAP, $bad, $bad);
        }
        foreach (['24.2% mean weight loss', 'up to 28.7 percent', 'TRIUMPH-4 arm: 12 %'] as $bad) {
            $this->assertMatchesRegularExpression(self::PERCENT, $bad, $bad);
        }
        foreach (['a 2mg dose', 'dosing schedule', 'weekly cost', 'per week', 'inject it', 'reconstitute with', 'titration', 'a 12-week cycle', 'bac water', '10 units'] as $bad) {
            $this->assertMatchesRegularExpression(self::DOSING, $bad, $bad);
        }
        foreach (['price per milligram', 'listed price', 'a 100mg vial', 'single-vial US-dollar listings', 'how much of a compound is used'] as $ok) {
            $this->assertDoesNotMatchRegularExpression(self::DOSING, $ok, $ok);
            $this->assertDoesNotMatchRegularExpression(self::CHEAP, $ok, $ok);
        }
    }

    private function plantLive(array $override = []): Blog
    {
        $fixture = $this->fixture();
        $attributes = array_merge(Nov30::LIVE, [
            'slug' => Nov30::SLUG,
            'content' => $fixture['html'],
            'read_time' => Nov30::OLD_READ_TIME,
            'status' => 'published',
            'is_featured' => false,
            'seo_og_description' => Nov30::LIVE['seo_description'],
            'seo_og_image' => 'https://peptidemap.com'.Nov30::LIVE['image'],
            'faqs' => $fixture['faqs'],
            'seo_schema' => null,
            'author_job' => null,
        ], $override);

        $blog = new Blog;
        $blog->timestamps = false;
        $blog->forceFill($attributes + [
            'created_at' => '2026-11-19 09:00:00',
            'updated_at' => '2026-11-19 20:44:06',
        ]);
        $blog->save();

        return Blog::findOrFail($blog->id);
    }

    private function otherBlog(): Blog
    {
        return Blog::create([
            'title' => 'Another post',
            'slug' => 'another-post',
            'status' => 'published',
            'published_at' => '2026-11-01',
            'content' => '<p>Untouched.</p>',
            'read_time' => '3 Min Read',
        ]);
    }

    /**
     * @return array{html: string, sha256: string, read_time: string, faqs: list<array{question: string, answer: string}>, updated_at: string}
     */
    private function fixture(): array
    {
        $decoded = json_decode((string) file_get_contents(base_path('tests/fixtures/nov30-retatrutide-cost-live.json')), true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function renderedWordCount(string $html): int
    {
        $text = html_entity_decode(preg_replace('/<[^>]+>/', ' ', $html) ?? $html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match_all('/\S+/', $text);
    }

    /**
     * @return list<string>
     */
    private function warnings(): array
    {
        return array_values(array_map(
            fn ($e) => $e['message'],
            array_filter($this->logged, fn ($e) => $e['level'] === 'warning' && str_starts_with($e['message'], Nov30::MIGRATION))
        ));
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
}
