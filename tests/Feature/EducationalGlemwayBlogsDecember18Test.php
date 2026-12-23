<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EducationalGlemwayBlogsDecember18Seeder as Dec18;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_12_18_210000: two catalog blogs updated for the 17 December 2026
 * FDA approval of Glemway (semaglutide and cagrilintide), which Novo
 * Nordisk's release of the same date says was developed under the name
 * CagriSema. tests/fixtures/dec18-glemway-blogs-main-render.json holds the
 * accepted old state: the main d7d90d0b publisher render of each row,
 * which is also the 418bb36f render. Guard values only.
 */
class EducationalGlemwayBlogsDecember18Test extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_18_210000_blog_glemway_approval_december_18.php';

    private const FDA_URL = 'https://www.fda.gov/drugs/news-events-human-drugs/fda-approves-new-fixed-dose-combination-therapy-weight-reduction-and-long-term-maintenance';

    private const NOVO_URL = 'https://www.novonordisk-us.com/media/press-releases/fda-approves-glemway-obesity.html';

    private const NEW_READ = [
        'cagrisema-vs-tirzepatide' => [2889, '13 Min Read'],
        'cagrilintide-vs-eloralintide' => [1579, '7 Min Read'],
    ];

    private const STALE = [
        'cagrisema-vs-tirzepatide' => [
            'CagriSema is not FDA-approved',
            'CagriSema: not FDA-approved',
            'CagriSema is investigational and not FDA-approved',
            'US status (19 October 2026)',
        ],
        'cagrilintide-vs-eloralintide' => [
            'does not approve CagriSema',
            'Neither cagrilintide nor eloralintide is an approved',
        ],
    ];

    /** Copy this update added or rewrote, by slug (markdown body, key points, FAQ answer). */
    private const NEW_COPY = [
        'cagrisema-vs-tirzepatide' => [
            '| US status (18 December 2026) | FDA approved the fixed-dose combination as Glemway on 17 December 2026; Novo Nordisk says Glemway was developed under the name CagriSema. Standalone cagrilintide remains unapproved. | FDA-approved as Mounjaro (2022) and Zepbound (2023) |',
            'On 17 December 2026, the FDA approved Glemway, a fixed-dose combination of semaglutide and cagrilintide. Novo Nordisk\'s release of the same date says Glemway was developed under the name CagriSema. The FDA describes cagrilintide as a long-acting amylin analog that has not been previously FDA-approved, and standalone cagrilintide remains unapproved by the FDA.',
            '**CagriSema: approved as Glemway on 17 December 2026.**',
            '- As of 19 October 2026, no specific FDA action date had been published by Novo Nordisk or the FDA in the sources reviewed, and CagriSema did not appear on the FDA\'s Novel Drug Approvals for 2026 page (content current as of 9 October 2026).',
            '- 17 December 2026: the FDA approved Glemway (semaglutide and cagrilintide) subcutaneous injection for weight reduction and long-term maintenance in adults with obesity, or adults with overweight with at least one weight-related comorbid condition, in conjunction with a reduced-calorie diet and increased physical activity. The FDA describes Glemway as a fixed-dose combination and says cagrilintide "has not been previously FDA-approved." Novo Nordisk\'s release of the same date says Glemway was developed under the name CagriSema. The approval covers the fixed-dose combination; standalone cagrilintide remains unapproved by the FDA.',
            '**The RUO context.** Research-labelled "cagrilintide," or cagrilintide blends sold online, are not CagriSema. They are not the product tested in REDEFINE, they are not Glemway, and they are not FDA-approved.',
            'On 17 December 2026, the FDA approved Glemway, a fixed-dose combination of semaglutide and cagrilintide, for weight reduction and long-term maintenance in adults with obesity, or with overweight and at least one weight-related condition. Novo Nordisk\'s release of the same date says Glemway was developed under the name CagriSema. Standalone cagrilintide remains unapproved by the FDA.',
            'On 17 December 2026, the FDA approved Glemway, a fixed-dose combination of semaglutide and cagrilintide; Novo Nordisk says Glemway was developed under the name CagriSema. Standalone cagrilintide remains unapproved by the FDA. Tirzepatide is approved as Mounjaro (13 May 2022) and Zepbound (8 November 2023).',
        ],
        'cagrilintide-vs-eloralintide' => [
            "Standalone cagrilintide and eloralintide are not approved weight-management medicines, and eloralintide remains investigational. On 17 December 2026, the FDA approved Glemway, a fixed-dose combination of semaglutide and cagrilintide, for weight reduction and long-term maintenance in adults with obesity, or with overweight and at least one weight-related comorbid condition. Novo Nordisk's release of the same date says Glemway was developed under the name CagriSema. That approval covers only the fixed-dose combination: standalone cagrilintide remains unapproved by the FDA, and eloralintide and EloraTZP are not approved. A research-use vial is not the trial material.",
        ],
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

    public function test_slot_and_old_hashes_are_pinned(): void
    {
        $this->assertSame([self::MIGRATION], array_map('basename', glob(database_path('migrations/2026_12_18_210000*.php')) ?: []));
        $migration = (string) file_get_contents(database_path('migrations/'.self::MIGRATION));
        $this->assertStringContainsString('EducationalGlemwayBlogsDecember18Seeder', $migration);
        $this->assertSame('2026_12_18_210000', Dec18::MIGRATION);
        $fixture = $this->fixture();
        $this->assertSame(array_keys($fixture), array_keys(Dec18::PAGES));
        foreach ($fixture as $slug => $entry) {
            $this->assertSame([$entry['sha256']], array_keys(Dec18::PAGES[$slug]['old']), $slug);
            $this->assertSame($entry['sha256'], hash('sha256', $entry['html']), $slug);
            $this->assertSame($entry['read_time'], Dec18::PAGES[$slug]['old'][$entry['sha256']], $slug);
            $this->assertSame(Dec18::PAGES[$slug]['old_key_points'], $this->jsonSha($entry['key_points']), $slug);
            $this->assertSame(Dec18::PAGES[$slug]['old_faq'], $this->jsonSha($entry['faq_pairs']), $slug);
            $this->assertNotSame($entry['sha256'], hash('sha256', (new Dec18)->render($slug)), $slug);
        }
    }

    public function test_fresh_migrate_leaves_both_rows_current_and_records_the_migration(): void
    {
        $this->assertSame(1, DB::table('migrations')->where('migration', pathinfo(self::MIGRATION, PATHINFO_FILENAME))->count());
        foreach (array_keys(Dec18::PAGES) as $slug) {
            $row = $this->row($slug);
            $this->assertSame((new Dec18)->render($slug), $row->content, $slug);
            $this->assertSame(self::NEW_READ[$slug][1], $row->read_time, $slug);
        }
        $seeder = new Dec18;
        $seeder->run();
        $this->assertSame([], $this->warnings());
        foreach (array_keys(Dec18::PAGES) as $slug) {
            $this->assertSame(GuardedFieldWriter::ALREADY, $seeder->results['blog:'.$slug.'.content'], $slug);
        }
    }

    public function test_old_state_rows_are_updated_then_already_current(): void
    {
        $this->plant();
        $seeder = new Dec18;
        $seeder->run();
        $this->assertSame([], $this->warnings());
        foreach (array_keys(Dec18::PAGES) as $slug) {
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['blog:'.$slug.'.content'], $slug);
            $row = $this->row($slug);
            $entry = $this->entry($slug);
            $this->assertSame((new Dec18)->render($slug), $row->content, $slug);
            $this->assertSame(self::NEW_READ[$slug][1], $row->read_time, $slug);
            $this->assertSame($entry['key_points'], $row->key_points, $slug);
            $stored = collect($row->seo_schema)->first(fn ($b) => is_array($b) && ($b['@type'] ?? null) === 'FAQPage');
            $this->assertSame($entry['faq'], $stored, $slug);
        }
        $after = $this->snapshot();
        $again = new Dec18;
        $again->run();
        $this->assertSame($after, $this->snapshot());
        $this->assertSame([], $this->warnings());
        foreach (array_keys(Dec18::PAGES) as $slug) {
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results['blog:'.$slug.'.content'], $slug);
        }
    }

    public function test_tampered_row_is_skipped_without_stopping_the_other(): void
    {
        $this->plant();
        Blog::query()->where('slug', 'cagrisema-vs-tirzepatide')->update(['content' => 'edited by hand']);
        Blog::query()->where('slug', 'cagrilintide-vs-eloralintide')->update(['seo_page_title' => 'Agency title']);
        $seeder = new Dec18;
        $seeder->run();
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results['blog:cagrisema-vs-tirzepatide.content']);
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results['blog:cagrilintide-vs-eloralintide.content']);
        $this->assertSame('edited by hand', $this->row('cagrisema-vs-tirzepatide')->content);
        $this->assertSame('Agency title', $this->row('cagrilintide-vs-eloralintide')->seo_page_title);
        $this->assertContains(Dec18::MIGRATION.' blog:cagrisema-vs-tirzepatide.content: '.GuardedFieldWriter::MISMATCH.' (content drift)', $this->warnings());
        $this->assertContains(Dec18::MIGRATION.' blog:cagrilintide-vs-eloralintide.content: '.GuardedFieldWriter::MISMATCH.' (column drift: seo_page_title)', $this->warnings());

        // One drifted row does not stop the other.
        $this->plant();
        Blog::query()->where('slug', 'cagrilintide-vs-eloralintide')->update(['seo_page_title' => $this->entry('cagrilintide-vs-eloralintide')['seo_title']]);
        $edited = $this->row('cagrisema-vs-tirzepatide');
        $edited->forceFill(['key_points' => ['edited key point']])->saveQuietly();
        $seeder = new Dec18;
        $seeder->run();
        $this->assertSame(GuardedFieldWriter::MISMATCH, $seeder->results['blog:cagrisema-vs-tirzepatide.content']);
        $this->assertContains(Dec18::MIGRATION.' blog:cagrisema-vs-tirzepatide.content: '.GuardedFieldWriter::MISMATCH.' (column drift: key_points)', $this->warnings());
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['blog:cagrilintide-vs-eloralintide.content']);
        $this->assertSame(['edited key point'], $this->row('cagrisema-vs-tirzepatide')->key_points);
    }

    public function test_missing_and_duplicate_rows_are_skipped(): void
    {
        $this->plant();
        Blog::query()->where('slug', 'cagrisema-vs-tirzepatide')->delete();
        $row = (array) DB::table('blogs')->where('slug', 'cagrilintide-vs-eloralintide')->first();
        unset($row['id']);
        $row['slug'] = 'cagrilintide-vs-eloralintide ';
        DB::table('blogs')->insert($row);
        $seeder = new Dec18;
        $seeder->run();
        $this->assertContains(Dec18::MIGRATION.' blog:cagrisema-vs-tirzepatide.content: '.GuardedFieldWriter::MISMATCH.' (missing row)', $this->warnings());
        $this->assertContains(Dec18::MIGRATION.' blog:cagrilintide-vs-eloralintide.content: '.GuardedFieldWriter::MISMATCH.' (duplicate slugs)', $this->warnings());
    }

    public function test_title_and_seo_columns_do_not_move_and_down_is_non_destructive(): void
    {
        $this->plant();
        $cols = ['title', 'slug', 'description', 'seo_page_title', 'seo_description', 'seo_og_title', 'seo_og_description', 'tags', 'blog_type', 'status', 'published_at'];
        $before = [];
        foreach (array_keys(Dec18::PAGES) as $slug) {
            $before[$slug] = array_intersect_key($this->row($slug)->getAttributes(), array_flip($cols));
        }
        $migration = require database_path('migrations/'.self::MIGRATION);
        $migration->up();
        foreach (array_keys(Dec18::PAGES) as $slug) {
            $this->assertSame($before[$slug], array_intersect_key($this->row($slug)->getAttributes(), array_flip($cols)), $slug);
        }
        $after = $this->snapshot();
        $migration->down();
        $this->assertSame($after, $this->snapshot());
    }

    public function test_seeder_output_is_guarded_for_stdout(): void
    {
        $src = (string) file_get_contents(database_path('seeders/EducationalGlemwayBlogsDecember18Seeder.php'));
        $this->assertStringContainsString("defined('STDOUT') ? STDOUT : null", $src);
        $this->assertStringContainsString("defined('STDERR') ? STDERR : null", $src);
        $this->assertDoesNotMatchRegularExpression('/fwrite\(\s*STD(OUT|ERR)\s*,/', $src);
    }

    public function test_both_posts_record_the_approval_with_novo_attribution(): void
    {
        foreach (array_keys(Dec18::PAGES) as $slug) {
            $md = $this->markdown($slug);
            $this->assertStringContainsString('On 17 December 2026, the FDA approved Glemway', $md, $slug);
            $this->assertStringContainsString("Novo Nordisk's release of the same date says Glemway was developed under the name CagriSema", $md, $slug);
            $this->assertStringContainsString('standalone cagrilintide remains unapproved by the FDA', $md, $slug);
            $this->assertStringContainsString(self::FDA_URL, $md, $slug);
            $this->assertStringContainsString(self::NOVO_URL, $md, $slug);
            foreach (self::STALE[$slug] as $stale) {
                $this->assertStringNotContainsString($stale, $md, $slug.' stale: '.$stale);
                $this->assertStringNotContainsString($stale, (string) $this->row($slug)->content, $slug.' stale stored: '.$stale);
            }
            $page = $this->get('/blog/'.$slug)->assertOk();
            $page->assertSee('developed under the name CagriSema', false);
        }
        $cagri = $this->markdown('cagrisema-vs-tirzepatide');
        $this->assertStringContainsString('**CagriSema: approved as Glemway on 17 December 2026.**', $cagri);
        $this->assertStringContainsString('cagrilintide "has not been previously FDA-approved."', $cagri);
        $kp = $this->entry('cagrisema-vs-tirzepatide')['key_points'];
        $this->assertStringContainsString('On 17 December 2026, the FDA approved Glemway', $kp[4]);
        $this->assertStringContainsString('Novo Nordisk says Glemway was developed under the name CagriSema', $kp[4]);
        $this->assertStringContainsString('Standalone cagrilintide remains unapproved by the FDA.', $kp[4]);
        $this->assertSame($kp, $this->row('cagrisema-vs-tirzepatide')->key_points);
        $elora = $this->markdown('cagrilintide-vs-eloralintide');
        $this->assertStringContainsString('eloralintide remains investigational', $elora);
        $this->assertStringContainsString('eloralintide and EloraTZP are not approved', $elora);
    }

    public function test_md_faq_matches_catalog_json_ld_and_read_time_formula(): void
    {
        foreach (self::NEW_READ as $slug => [$words, $read]) {
            $this->assertSame($words, $this->words($this->markdown($slug)), $slug);
            $this->assertSame((int) ceil($words / 230).' Min Read', $read, $slug);
            $this->assertSame($read, $this->entry($slug)['read_time'], $slug);
            $this->assertSame($read, $this->row($slug)->read_time, $slug);

            $md = EducationalContentPublisher::prepare($this->markdown($slug));
            $this->assertSame(1, preg_match('/\n## FAQs?\n(.*?)(\n## |\z)/s', $md, $m), $slug);
            $pairs = [];
            foreach (preg_split('/\n### /', "\n".trim($m[1])) ?: [] as $block) {
                if (trim($block) === '') {
                    continue;
                }
                [$q, $a] = array_pad(explode("\n", trim($block), 2), 2, '');
                $pairs[] = [trim(ltrim($q, '# ')), str_replace('*', '', trim($a))];
            }
            $catalog = array_map(fn ($e) => [$e['name'], str_replace('*', '', $e['acceptedAnswer']['text'])], $this->entry($slug)['faq']['mainEntity']);
            $this->assertSame($catalog, $pairs, $slug.' md vs faq()');
            $stored = collect($this->row($slug)->seo_schema)->first(fn ($b) => is_array($b) && ($b['@type'] ?? null) === 'FAQPage');
            $storedPairs = array_map(fn ($e) => [$e['name'], str_replace('*', '', $e['acceptedAnswer']['text'])], $stored['mainEntity']);
            $this->assertSame($catalog, $storedPairs, $slug.' stored JSON-LD');
        }
        $faq = collect($this->entry('cagrisema-vs-tirzepatide')['faq']['mainEntity'])->firstWhere('name', 'Is CagriSema FDA-approved?');
        $this->assertIsArray($faq);
        $this->assertStringStartsWith('On 17 December 2026, the FDA approved Glemway', $faq['acceptedAnswer']['text']);
        $this->assertStringContainsString('Standalone cagrilintide remains unapproved by the FDA.', $faq['acceptedAnswer']['text']);
        $this->get('/blog/cagrisema-vs-tirzepatide')->assertOk()
            ->assertSee(json_encode($faq['acceptedAnswer']['text'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '', false)
            ->assertSee('13 Min Read', false);
    }

    public function test_new_copy_follows_content_rules_and_touches_no_catalog_or_encyclopedia_rows(): void
    {
        foreach (array_keys(Dec18::PAGES) as $slug) {
            $entry = $this->entry($slug);
            $new = implode("\n", self::NEW_COPY[$slug]);
            $this->assertNotSame('', trim($new), $slug);
            $hay = preg_replace('/\s+/', ' ', $this->markdown($slug).' '.implode(' ', $entry['key_points']).' '.implode(' ', array_column(array_column($entry['faq']['mainEntity'], 'acceptedAnswer'), 'text'))) ?? '';
            foreach (self::NEW_COPY[$slug] as $line) {
                $this->assertStringContainsString($line, $hay, $slug.' listed new copy is present');
            }
            $this->assertDoesNotMatchRegularExpression('/\d\s?mg\b/i', $new, $slug.' mg');
            $this->assertDoesNotMatchRegularExpression('/\b(better|superior|best|beat|beats)\b/i', $new, $slug.' winner words');
            $this->assertDoesNotMatchRegularExpression('/\bverified\b/i', $new, $slug.' verified');
            $this->assertDoesNotMatchRegularExpression('/%|percent/i', $new, $slug.' percent');
            // Titles and metas are unchanged by this update; the new copy adds no price/coupon/buy wording.
            $this->assertDoesNotMatchRegularExpression('/\b(buy|coupon|cheap|cheapest)\b/i', $new, $slug.' price wording');
        }
        foreach (['EducationalGlemwayBlogsDecember18Seeder.php'] as $f) {
            $src = (string) file_get_contents(database_path('seeders/'.$f));
            $this->assertStringNotContainsStringIgnoringCase('encyclopedia', $src, $f);
        }
        $this->assertSame(['blogs', 'blogs'], array_values(array_map(fn ($p) => $p['table'], Dec18::PAGES)));
    }

    /** @return array<string, array<string, mixed>> */
    private function fixture(): array
    {
        return json_decode((string) file_get_contents(base_path('tests/fixtures/dec18-glemway-blogs-main-render.json')), true);
    }

    private function plant(): void
    {
        foreach ($this->fixture() as $slug => $entry) {
            $row = Blog::query()->where('slug', $slug)->firstOrFail();
            $schema = $row->seo_schema ?? [];
            $placed = false;
            foreach ($schema as $i => $block) {
                if (is_array($block) && ($block['@type'] ?? null) === 'FAQPage') {
                    $schema[$i]['mainEntity'] = array_map(fn (array $pair) => [
                        '@type' => 'Question',
                        'name' => $pair[0],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $pair[1]],
                    ], $entry['faq_pairs']);
                    $placed = true;
                }
            }
            if (! $placed) {
                $schema = [$entry['faq']];
            }
            $row->forceFill([
                'content' => $entry['html'],
                'read_time' => $entry['read_time'],
                'key_points' => $entry['key_points'],
                'seo_schema' => $schema,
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
        return Blog::query()->whereIn('slug', array_keys(Dec18::PAGES))->orderBy('slug')->get()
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
}
