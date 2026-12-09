<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Models\Blog;
use App\Support\GuardedFieldWriter;
use Database\Seeders\BlogCoaHomeKitsDecember07Seeder;
use Database\Seeders\BlogCoaTitleMetaDecember07Seeder;
use Database\Seeders\BlogRetatrutideTestingTitleDecember07Seeder;
use Database\Seeders\BlogRetatrutideTestingUsp905December07Seeder;
use Database\Seeders\EducationalRetatrutideSemaglutideDecember07Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Production migrate order for the 7 Dec 2026 slots: 210000
 * (TRANSCEND body), 215000 (retatrutide-testing title/og:title),
 * 220000 (USP <905> body), 230000 (COA home-kits body), 240000
 * (COA title/H1/meta). 215000 must sort before 220000 because
 * 220000's column-drift check compares title and SEO columns to
 * the deployed catalog, not to hardcoded before-values. 240000
 * can sort after 230000 because 230000 never reads title, SEO or
 * OG columns.
 */
class December07MigrationsEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private const SLOTS = [
        '2026_12_07_210000_blog_retatrutide_vs_semaglutide_transcend_evidence_december_07',
        '2026_12_07_215000_blog_retatrutide_testing_title_december_07',
        '2026_12_07_220000_blog_retatrutide_testing_usp905_december_07',
        '2026_12_07_230000_blog_coa_home_kits_december_07',
        '2026_12_07_240000_blog_coa_title_meta_december_07',
    ];

    private const RETA_VS_SEMA = 'retatrutide-vs-semaglutide';

    private const RETA_TESTING = 'retatrutide-testing-coa-limits';

    private const COA = 'how-to-verify-a-peptide-vendor-certificate-of-analysis';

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

    public function test_a_single_migrate_through_240000_applies_every_dec07_slot_to_live_pre_state_rows(): void
    {
        $this->plantLivePreStates();
        DB::table('migrations')->whereIn('migration', self::SLOTS)->delete();
        $this->assertSame(0, DB::table('migrations')->whereIn('migration', self::SLOTS)->count());

        $exit = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $exit, Artisan::output());

        $this->assertSame(5, DB::table('migrations')->whereIn('migration', self::SLOTS)->count());
        $this->assertSame([], $this->mismatchLines());

        $this->assertTrue($this->hasLog('info', '2026_12_07_210000 blog:'.self::RETA_VS_SEMA.'.content: updated'));
        $this->assertTrue($this->hasLog('info', '2026_12_07_215000 '.self::RETA_TESTING.'.seo_page_title: updated'));
        $this->assertTrue($this->hasLog('info', '2026_12_07_215000 '.self::RETA_TESTING.'.seo_og_title: updated'));
        $this->assertTrue($this->hasLog('info', '2026_12_07_220000 blog:'.self::RETA_TESTING.'.content: updated'));
        $this->assertTrue($this->hasLog('info', '2026_12_07_230000 blog:'.self::COA.'.content: updated'));
        foreach (array_keys(BlogCoaTitleMetaDecember07Seeder::FIELDS) as $field) {
            $this->assertTrue($this->hasLog('info', '2026_12_07_240000 '.self::COA.'.'.$field.': updated'), $field);
        }

        $retaVs = $this->row(self::RETA_VS_SEMA);
        $this->assertSame((new EducationalRetatrutideSemaglutideDecember07Seeder)->render(self::RETA_VS_SEMA), $retaVs->content);
        $this->assertSame('22 Min Read', $retaVs->read_time);
        $this->assertSame($this->catalogEntry(self::RETA_VS_SEMA)['faq'], $retaVs->seo_schema[0] ?? null);

        $reta = $this->row(self::RETA_TESTING);
        $this->assertSame(BlogRetatrutideTestingTitleDecember07Seeder::NEW_TITLE, $reta->seo_page_title);
        $this->assertSame(BlogRetatrutideTestingTitleDecember07Seeder::NEW_TITLE, $reta->seo_og_title);
        $this->assertSame(BlogRetatrutideTestingTitleDecember07Seeder::OLD_TITLE, $reta->title);
        $this->assertSame((new BlogRetatrutideTestingUsp905December07Seeder)->render(self::RETA_TESTING), $reta->content);
        $this->assertSame('10 Min Read', $reta->read_time);
        $this->assertSame($this->catalogEntry(self::RETA_TESTING)['faq'], $reta->seo_schema[0] ?? null);
        $this->assertCount(6, $this->catalogEntry(self::RETA_TESTING)['faq']['mainEntity']);

        $coa = $this->row(self::COA);
        $this->assertSame(BlogCoaTitleMetaDecember07Seeder::NEW_TITLE, $coa->title);
        $this->assertSame(BlogCoaTitleMetaDecember07Seeder::NEW_TITLE, $coa->seo_page_title);
        $this->assertSame(BlogCoaTitleMetaDecember07Seeder::NEW_TITLE, $coa->seo_og_title);
        $this->assertSame(BlogCoaTitleMetaDecember07Seeder::NEW_META, $coa->description);
        $this->assertSame(BlogCoaTitleMetaDecember07Seeder::NEW_META, $coa->seo_description);
        $this->assertSame(BlogCoaTitleMetaDecember07Seeder::NEW_META, $coa->seo_og_description);
        $this->assertSame((new BlogCoaHomeKitsDecember07Seeder)->render(), $coa->content);
        $this->assertSame('11 Min Read', $coa->read_time);
        $this->assertSame($this->catalogEntry(self::COA)['faq'], $coa->seo_schema[0] ?? null);
        $this->assertCount(6, $this->catalogEntry(self::COA)['faq']['mainEntity']);
        if (Schema::hasColumn('blogs', 'faqs') && $coa->faqs !== null) {
            $this->assertCount(6, $coa->faqs);
        }
    }

    private function plantLivePreStates(): void
    {
        $retaVs = $this->fixture('dec07-main-renders.json', self::RETA_VS_SEMA);
        $this->row(self::RETA_VS_SEMA)->forceFill([
            'content' => $retaVs['html'],
            'read_time' => $retaVs['read_time'],
        ])->save();

        $retaOld = $this->fixture('dec07-reta-usp905-main-render.json', self::RETA_TESTING);
        $this->row(self::RETA_TESTING)->forceFill([
            'title' => BlogRetatrutideTestingTitleDecember07Seeder::OLD_TITLE,
            'seo_page_title' => BlogRetatrutideTestingTitleDecember07Seeder::OLD_TITLE,
            'seo_og_title' => BlogRetatrutideTestingTitleDecember07Seeder::OLD_TITLE,
            'content' => $retaOld['html'],
            'read_time' => $retaOld['read_time'],
            'faqs' => BlogRetatrutideTestingUsp905December07Seeder::oldFaqPairs(),
        ])->save();

        $coaOld = $this->fixture('dec07-coa-kits-main-render.json', self::COA);
        $this->row(self::COA)->forceFill([
            'title' => BlogCoaTitleMetaDecember07Seeder::OLD_TITLE,
            'description' => BlogCoaTitleMetaDecember07Seeder::OLD_META,
            'seo_page_title' => BlogCoaTitleMetaDecember07Seeder::OLD_TITLE,
            'seo_description' => BlogCoaTitleMetaDecember07Seeder::OLD_META,
            'seo_og_title' => BlogCoaTitleMetaDecember07Seeder::OLD_TITLE,
            'seo_og_description' => BlogCoaTitleMetaDecember07Seeder::OLD_META,
            'content' => $coaOld['html'],
            'read_time' => $coaOld['read_time'],
            'faqs' => BlogCoaHomeKitsDecember07Seeder::oldFaqPairs(),
        ])->save();
    }

    private function row(string $slug): Blog
    {
        return Blog::query()->where('slug', $slug)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function fixture(string $file, string $slug): array
    {
        $decoded = json_decode((string) file_get_contents(base_path('tests/fixtures/'.$file)), true);
        $this->assertIsArray($decoded);
        $entry = $decoded[$slug];
        $this->assertIsArray($entry);

        return $entry;
    }

    /** @return array<string, mixed> */
    private function catalogEntry(string $slug): array
    {
        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
        $entry = collect($catalog)->firstWhere('slug', $slug);
        $this->assertIsArray($entry);

        return $entry;
    }

    /** @return list<string> */
    private function mismatchLines(): array
    {
        return array_values(array_filter(
            array_column($this->logged, 'message'),
            fn (string $message) => str_contains($message, '2026_12_07_')
                && (str_contains($message, GuardedFieldWriter::MISMATCH)
                    || str_contains($message, 'nothing written'))
        ));
    }

    private function hasLog(string $level, string $needle): bool
    {
        foreach ($this->logged as $entry) {
            if ($entry['level'] === $level && str_contains($entry['message'], $needle)) {
                return true;
            }
        }

        return false;
    }
}
