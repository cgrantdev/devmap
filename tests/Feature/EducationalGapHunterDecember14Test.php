<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EducationalEloratzpDecember14Seeder as Elora;
use Database\Seeders\EducationalGapHunterDecember14Seeder as Dec14;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_14_210000 (four blog refreshes) and 2026_12_14_220000 (new
 * EloraTZP explainer), Gap Hunter brief of 14 Dec 2026.
 * tests/fixtures/dec14-gap-main-render.json holds the accepted old state:
 * the main 1aa64105 publisher render of each row. Guard values only.
 */
class EducationalGapHunterDecember14Test extends TestCase
{
    use RefreshDatabase;

    private const MIG_REFRESH = '2026_12_14_210000_blog_gap_hunter_refresh_december_14.php';

    private const MIG_NEW = '2026_12_14_220000_blog_eloratzp_explainer_december_14.php';

    private const NEW_READ = [
        'retatrutide-cagrilintide-blend' => '7 Min Read',
        'selank-vs-semax' => '21 Min Read',
        'bpc-157-vs-tb-500-evidence' => '20 Min Read',
        'eloralintide-tirzepatide-vs-retatrutide' => '8 Min Read',
        'eloratzp-eloralintide-plus-tirzepatide-what-is-published' => '6 Min Read',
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

    public function test_slots_and_old_hashes_are_pinned(): void
    {
        $this->assertSame([self::MIG_REFRESH], array_map('basename', glob(database_path('migrations/2026_12_14_210000*.php')) ?: []));
        $this->assertSame([self::MIG_NEW], array_map('basename', glob(database_path('migrations/2026_12_14_220000*.php')) ?: []));
        $this->assertStringContainsString('EducationalGapHunterDecember14Seeder', (string) file_get_contents(database_path('migrations/'.self::MIG_REFRESH)));
        $this->assertStringContainsString('EducationalEloratzpDecember14Seeder', (string) file_get_contents(database_path('migrations/'.self::MIG_NEW)));
        $this->assertSame('2026_12_14_210000', Dec14::MIGRATION);
        $this->assertSame('2026_12_14_220000', Elora::MIGRATION);
        $fixture = $this->fixture();
        $this->assertSame(array_keys($fixture), array_keys(Dec14::PAGES));
        foreach ($fixture as $slug => $entry) {
            $this->assertSame([$entry['sha256']], array_keys(Dec14::PAGES[$slug]['old']), $slug);
            $this->assertSame($entry['sha256'], hash('sha256', $entry['html']), $slug);
            $this->assertSame($entry['read_time'], Dec14::PAGES[$slug]['old'][$entry['sha256']], $slug);
            $this->assertSame(Dec14::PAGES[$slug]['old_key_points'], $this->jsonSha($entry['key_points']), $slug);
            $this->assertSame(Dec14::PAGES[$slug]['old_faq'], $this->jsonSha($entry['faq_pairs']), $slug);
            $this->assertNotSame($entry['sha256'], hash('sha256', (new Dec14)->render($slug)), $slug);
        }
    }

    public function test_old_state_rows_are_updated_then_already_current(): void
    {
        $this->plant();
        $seeder = new Dec14;
        $seeder->run();
        $this->assertSame([], $this->warnings());
        foreach (array_keys(Dec14::PAGES) as $slug) {
            $key = 'blog:'.$slug.'.content';
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key], $slug);
            $row = $this->row($slug);
            $entry = $this->entry($slug);
            $this->assertSame((new Dec14)->render($slug), $row->content, $slug);
            $this->assertSame(self::NEW_READ[$slug], $row->read_time, $slug);
            $this->assertSame($entry['key_points'], $row->key_points, $slug);
            $this->assertSame($entry['faq'], $row->seo_schema[0] ?? null, $slug);
        }
        $lines = $seeder->lines;
        $after = $this->snapshot();
        $again = new Dec14;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        foreach (array_keys(Dec14::PAGES) as $slug) {
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results['blog:'.$slug.'.content'], $slug);
        }
        $this->dryRunLog(array_merge(['-- first run (old state planted)'], $lines, ['-- second run'], $again->lines));
    }

    public function test_tampered_row_is_skipped_without_stopping_the_others(): void
    {
        $this->plant();
        Blog::query()->where('slug', 'selank-vs-semax')->update(['content' => 'edited by hand']);
        Blog::query()->where('slug', 'bpc-157-vs-tb-500-evidence')->update(['seo_page_title' => 'Agency title']);
        $seeder = new Dec14;
        $seeder->run();
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results['blog:selank-vs-semax.content']);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results['blog:bpc-157-vs-tb-500-evidence.content']);
        $this->assertSame('edited by hand', $this->row('selank-vs-semax')->content);
        $this->assertSame('Agency title', $this->row('bpc-157-vs-tb-500-evidence')->seo_page_title);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['blog:retatrutide-cagrilintide-blend.content']);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['blog:eloralintide-tirzepatide-vs-retatrutide.content']);
        $this->assertContains(Dec14::MIGRATION.' blog:selank-vs-semax.content: '.GuardedFieldWriter::MISMATCH.' (content drift)', $this->warnings());
        $this->assertContains(Dec14::MIGRATION.' blog:bpc-157-vs-tb-500-evidence.content: '.GuardedFieldWriter::MISMATCH.' (column drift: seo_page_title)', $this->warnings());
        $this->dryRunLog(array_merge(['-- tampered run (selank content edited, bpc SEO title edited)'], $seeder->lines));
    }

    public function test_missing_and_duplicate_rows_are_skipped(): void
    {
        $this->plant();
        Blog::query()->where('slug', 'retatrutide-cagrilintide-blend')->delete();
        $row = (array) DB::table('blogs')->where('slug', 'eloralintide-tirzepatide-vs-retatrutide')->first();
        unset($row['id']);
        $row['slug'] = 'eloralintide-tirzepatide-vs-retatrutide ';
        DB::table('blogs')->insert($row);
        $seeder = new Dec14;
        $seeder->run();
        $this->assertContains(Dec14::MIGRATION.' blog:retatrutide-cagrilintide-blend.content: '.GuardedFieldWriter::MISMATCH.' (missing row)', $this->warnings());
        $this->assertContains(Dec14::MIGRATION.' blog:eloralintide-tirzepatide-vs-retatrutide.content: '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)', $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['blog:selank-vs-semax.content']);
    }

    public function test_title_and_seo_columns_do_not_move(): void
    {
        $this->plant();
        $cols = ['title', 'slug', 'description', 'seo_page_title', 'seo_description', 'seo_og_title', 'seo_og_description', 'tags', 'blog_type', 'status'];
        $before = [];
        foreach (array_keys(Dec14::PAGES) as $slug) {
            $before[$slug] = array_intersect_key($this->row($slug)->getAttributes(), array_flip($cols));
        }
        (new Dec14)->run();
        foreach (array_keys(Dec14::PAGES) as $slug) {
            $this->assertSame($before[$slug], array_intersect_key($this->row($slug)->getAttributes(), array_flip($cols)), $slug);
        }
    }

    public function test_new_post_is_published_once_and_guarded(): void
    {
        Blog::query()->where('slug', Elora::SLUG)->delete();
        $seeder = new Elora;
        $seeder->run();
        $key = 'blog:'.Elora::SLUG.'.content';
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$key]);
        $row = $this->row(Elora::SLUG);
        $this->assertSame((new Elora)->render(), $row->content);
        $this->assertSame('6 Min Read', $row->read_time);
        $this->assertSame('published', $row->status);
        $again = new Elora;
        $again->run();
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$key]);
        Blog::query()->where('slug', Elora::SLUG)->update(['content' => 'agency copy']);
        $third = new Elora;
        $third->run();
        $this->assertSame(GuardedFieldWriter::MISMATCH, $third->results[$key]);
        $this->assertSame('agency copy', $this->row(Elora::SLUG)->content);
        $this->dryRunLog(array_merge(['-- new post: missing row, second run, then edited row'], $seeder->lines, $again->lines, $third->lines));
    }

    public function test_new_post_meta_and_copy_rules(): void
    {
        $entry = $this->entry(Elora::SLUG);
        $this->assertLessThanOrEqual(60, mb_strlen($entry['seo_title']));
        $this->assertLessThanOrEqual(155, mb_strlen($entry['seo_description']));
        foreach (['seo_title', 'seo_description', 'og_title', 'og_description', 'h1', 'lede'] as $f) {
            $this->assertDoesNotMatchRegularExpression('/\b(buy|price|prices|coupon|cheap|deal|verified|best)\b/i', $entry[$f], $f);
        }
        $md = $this->markdown(Elora::SLUG);
        $this->assertDoesNotMatchRegularExpression('/\d\s?mg\b/i', $md);
        $this->assertDoesNotMatchRegularExpression('/\b(better|superior|best|beat|beats)\b/i', $md);
        $this->assertStringNotContainsString('/compare/', $md);
        $this->assertStringContainsString('[company-reported]', $md);
    }

    public function test_md_faq_matches_catalog_and_read_time_formula(): void
    {
        foreach (self::NEW_READ as $slug => $read) {
            $entry = $this->entry($slug);
            $this->assertSame($read, $entry['read_time'], $slug);
            $md = EducationalContentPublisher::prepare($this->markdown($slug));
            $words = $this->words($this->markdown($slug));
            $this->assertSame((int) ceil($words / 230).' Min Read', $read, $slug.' words='.$words);
            if (! preg_match('/\n## FAQs?\n(.*?)\n## /s', $md, $m)) {
                continue; // the blend post has no FAQ section; its faq() is unchanged
            }
            $pairs = [];
            foreach (preg_split('/\n### /', "\n".trim($m[1])) ?: [] as $block) {
                if (trim($block) === '') {
                    continue;
                }
                [$q, $a] = array_pad(explode("\n", trim($block), 2), 2, '');
                $pairs[] = [trim(ltrim($q, '# ')), str_replace('*', '', trim($a))]; // md emphasis only
            }
            $catalog = array_map(fn ($e) => [$e['name'], str_replace('*', '', $e['acceptedAnswer']['text'])], $entry['faq']['mainEntity']);
            $this->assertSame($catalog, $pairs, $slug);
        }
    }

    public function test_no_encyclopedia_row_is_touched(): void
    {
        foreach (['EducationalGapHunterDecember14Seeder.php', 'EducationalEloratzpDecember14Seeder.php'] as $f) {
            $src = (string) file_get_contents(database_path('seeders/'.$f));
            $this->assertStringNotContainsStringIgnoringCase('encyclopedia', str_replace('No encyclopedia row', '', $src), $f);
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function fixture(): array
    {
        return json_decode((string) file_get_contents(base_path('tests/fixtures/dec14-gap-main-render.json')), true);
    }

    private function plant(): void
    {
        foreach ($this->fixture() as $slug => $entry) {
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

    /** @return array<string, mixed> */
    private function entry(string $slug): array
    {
        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);

        return collect($catalog)->firstWhere('slug', $slug);
    }

    private function markdown(string $slug): string
    {
        return (string) file_get_contents(resource_path('content/educational/'.$this->entry($slug)['file']));
    }

    private function words(string $markdown): int
    {
        $html = \App\Support\SimpleMarkdown::toHtml($markdown);
        $text = html_entity_decode(preg_replace('/<[^>]+>/', ' ', $html) ?? $html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match_all('/\S+/', $text);
    }

    private function row(string $slug): Blog
    {
        return Blog::query()->where('slug', $slug)->firstOrFail();
    }

    private function snapshot(): string
    {
        return Blog::query()->whereIn('slug', array_keys(Dec14::PAGES))->orderBy('slug')->get()
            ->map(fn ($r) => $r->content.'|'.$r->read_time.'|'.json_encode($r->key_points).'|'.json_encode($r->seo_schema))->implode("\n");
    }

    private function jsonSha(mixed $value): string
    {
        return hash('sha256', (string) json_encode(GuardedFieldWriter::comparable($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return list<string> */
    private function warnings(): array
    {
        return array_values(array_map(fn ($e) => $e['message'], array_filter($this->logged, fn ($e) => $e['level'] === 'warning')));
    }

    /** @param list<string> $lines */
    private function dryRunLog(array $lines): void
    {
        $path = getenv('DEC14_DRYRUN_LOG');
        if (is_string($path) && $path !== '') {
            file_put_contents($path, implode("\n", $lines)."\n", FILE_APPEND);
        }
    }
}
