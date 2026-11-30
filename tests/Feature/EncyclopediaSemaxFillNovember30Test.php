<?php

namespace Tests\Feature;

use App\Http\Controllers\Frontend\EncyclopediaController;
use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\FaqPage;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EncyclopediaSemaxFillNovember30Seeder as Semax;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_11_30_100000 fills ProductCategory 539 (slug Semax) from the
 * pinned payload when the post is empty, and attaches an orphan slug row.
 */
class EncyclopediaSemaxFillNovember30Test extends TestCase
{
    use RefreshDatabase;

    private const SHA = '05a72d449d6037893a0808ab04802bc4004f6dda0c9d10b3a6fc8d1bfb86044a';

    private const GRLS = 'ЛС-002553 first registered 30 December 2011, reissued 15 August 2019; Р N000812/01 first registered 29 December 2011, reissued 15 August 2019. Holder АО «ИНПЦ «Пептоген». Both records list prescription nasal drops, pharmacotherapeutic group «ноотропное средство», ATC N06BX, open-ended circulation. Official pages read in full on 30 November 2026. Official instructions for medical use were not retrieved.';

    /** @var list<array{level: string, message: string}> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            $this->logged[] = ['level' => $event->level, 'message' => $event->message];
        });
    }

    public function test_payload_sha_shells_and_stream_guards_are_pinned(): void
    {
        $this->assertFileExists(database_path('migrations/2026_11_30_100000_fill_semax_encyclopedia_entry.php'));
        $this->assertSame(self::SHA, Semax::PAYLOAD_SHA256);
        $this->assertSame(self::SHA, hash_file('sha256', database_path(Semax::PAYLOAD_PATH)));
        $this->assertFileExists(public_path('images/encyclopedia/semax-featured.png'));

        $payload = (new Semax)->payload();
        $this->assertSame(539, $payload['product_category_id']);
        $this->assertSame('Semax', $payload['slug']);
        $this->assertSame('published', $payload['status']);
        $this->assertTrue($payload['show_in_encyclopedia']);
        $this->assertSame(Semax::OG_IMAGE, $payload['seo_og_image']);
        $this->assertSame('5', $payload['read_time']);
        $this->assertNull($payload['amino_acid_sequence']);
        $this->assertNull($payload['human_use_intro']);
        $this->assertSame([], $payload['human_use_subsections']);
        $this->assertArrayNotHasKey('published_at', $payload);
        $this->assertSame(self::GRLS, $payload['references'][3]['citation']);
        $this->assertSame(
            'https://grls.rosminzdrav.ru/Grls_View_v2.aspx?routingGuid=801d8b5d-8f9f-4c44-a6b3-ba4fcd81a581',
            $payload['references'][3]['links'][0]['url']
        );
        $this->assertSame(
            'https://grls.rosminzdrav.ru/Grls_View_v2.aspx?routingGuid=132e31dd-6d38-4c0a-92d1-e99c8f9c974d',
            $payload['references'][3]['links'][1]['url']
        );
        $this->assertCount(3, $payload['faqs']);
        $this->assertSame(43, mb_strlen($payload['seo_page_title']));
        $this->assertSame(148, mb_strlen($payload['seo_description']));

        $body = (string) file_get_contents(database_path('seeders/data/encyclopedia-shells/Semax/body.md'));
        $meta = (string) file_get_contents(database_path('seeders/data/encyclopedia-shells/Semax/meta.md'));
        $this->assertStringContainsString(self::GRLS, $body);
        $this->assertStringNotContainsString('Sequence:', $body);
        $this->assertDoesNotMatchRegularExpression('/## Field: humanUse/', $body);
        foreach ([$body, $meta, json_encode($payload, JSON_UNESCAPED_UNICODE)] as $haystack) {
            $this->assertStringNotContainsString('503A', (string) $haystack);
            $this->assertStringNotContainsString('RA-82944', (string) $haystack);
            $this->assertStringNotContainsString('U.S. compounding policy', (string) $haystack);
            $this->assertStringNotContainsString('intranasal use only', (string) $haystack);
            $this->assertDoesNotMatchRegularExpression('/\b(mg|mcg)\b/i', (string) $haystack);
            $this->assertStringNotContainsString('concentration', strtolower((string) $haystack));
        }

        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaSemaxFillNovember30Seeder.php'));
        $migration = (string) file_get_contents(database_path('migrations/2026_11_30_100000_fill_semax_encyclopedia_entry.php'));
        $this->assertStringContainsString("defined('STDOUT') ? STDOUT : null", $seeder);
        $this->assertStringContainsString("defined('STDERR') ? STDERR : null", $seeder);
        $this->assertStringContainsString('DB::transaction', $seeder);
        $this->assertStringContainsString('saveQuietly()', $seeder);
        $this->assertStringContainsString('EncyclopediaPostMatch::find', $seeder);
        $this->assertStringContainsString('GuardedFieldWriter', $seeder);
        $this->assertSame(1, substr_count($seeder, 'DB::transaction('));
        $stripped = str_replace(
            ["defined('STDOUT') ? STDOUT : null", "defined('STDERR') ? STDERR : null"],
            '',
            $seeder
        );
        $this->assertStringNotContainsString('STDOUT', $stripped);
        $this->assertStringNotContainsString('STDERR', $stripped);
        foreach ([$seeder, $migration] as $source) {
            $this->assertDoesNotMatchRegularExpression('/\b(echo|print|printf|var_dump)\b/', $source);
            $this->assertDoesNotMatchRegularExpression('/fwrite\s*\(\s*STD(OUT|ERR)\b/', $source);
        }
        $this->assertStringNotContainsString("'Semax'", (string) file_get_contents(app_path('Http/Controllers/Frontend/EncyclopediaController.php')));

        ob_start();
        Semax::write(null, 'should-not-appear');
        $this->assertSame('', ob_get_clean());
        if (! defined('STDOUT')) {
            ob_start();
            Semax::write(Semax::streamHandle('stdout'), 'silent');
            $this->assertSame('', ob_get_clean());
        }
    }

    public function test_fill_on_empty_is_idempotent_and_leaves_other_posts_alone(): void
    {
        $this->category();
        $decoy = $this->decoy();
        $post = EducationPost::create([
            'title' => '',
            'slug' => 'Semax',
            'product_category_id' => Semax::CATEGORY_ID,
            'status' => 'draft',
            'show_in_encyclopedia' => false,
            'overview' => 'stub',
            'published_at' => null,
        ]);
        $others = $this->snapshotExcept($post->id);
        $categories = $this->categorySnapshot();

        $seeder = new Semax;
        $seeder->run();

        $post->refresh();
        $this->assertFilled($post);
        $this->assertSame(['filled'], $seeder->outcomes);
        $this->assertSame([Semax::SLUG], $seeder->transactions);
        $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results['Semax.overview']);
        $this->assertTrue($this->hasLog('info', Semax::MIGRATION.' Semax: filled'));
        $this->assertSame($others, $this->snapshotExcept($post->id));
        $this->assertSame($categories, $this->categorySnapshot());
        $this->assertSame('Semax', ProductCategory::find(Semax::CATEGORY_ID)->slug);
        $this->assertSame($decoy->overview, $decoy->fresh()->overview);

        $schema = FaqPage::schema($post->faqs, url('/encyclopedia/Semax#faq'));
        $this->assertSame('FAQPage', $schema['@type']);
        foreach ($post->faqs as $index => $faq) {
            $this->assertSame($faq['question'], $schema['mainEntity'][$index]['name']);
            $this->assertSame($faq['answer'], $schema['mainEntity'][$index]['acceptedAnswer']['text']);
        }
        $category = ProductCategory::findOrFail(Semax::CATEGORY_ID);
        $this->assertSame('', (new \ReflectionMethod(EncyclopediaController::class, 'clinicalLabel'))
            ->invoke(new EncyclopediaController, $category, 'status'));

        $this->get('/encyclopedia/Semax')
            ->assertOk()
            ->assertInertia(function ($page) use ($post) {
                $props = $page->toArray()['props'];
                $this->assertSame($post->overview, $props['overview']);
                $this->assertSame($post->faqs, $props['faqs']);
                $this->assertSame(Semax::OG_IMAGE, $props['featuredImage']);
                $this->assertSame('', $props['aminoAcidSequence']['sequence']);
                $this->assertSame('', $props['drugStatus']);
                $faqSchema = collect($props['seo']['schema'])->firstWhere('@type', 'FAQPage');
                $this->assertSame($post->faqs[0]['question'], $faqSchema['mainEntity'][0]['name']);

                return true;
            });

        $stamp = $post->updated_at?->toJSON();
        $attributes = $post->getAttributes();
        $this->travel(5)->seconds();
        $this->logged = [];
        $again = new Semax;
        $again->run();

        $this->assertSame(['already_filled'], $again->outcomes);
        $this->assertSame([Semax::SLUG], $again->transactions);
        $this->assertSame(GuardedFieldWriter::ALREADY, $again->results['Semax.overview']);
        $this->assertSame($attributes, $post->fresh()->getAttributes());
        $this->assertSame($stamp, $post->fresh()->updated_at?->toJSON());
        $this->assertSame($others, $this->snapshotExcept($post->id));
        $this->assertTrue($this->hasLog('info', Semax::MIGRATION.' Semax: already_filled'));
    }

    public function test_orphan_slug_row_is_attached_and_filled(): void
    {
        $this->category();
        $decoy = $this->decoy();
        $post = EducationPost::create([
            'title' => '',
            'slug' => 'semax',
            'product_category_id' => null,
            'status' => 'draft',
            'show_in_encyclopedia' => false,
            'overview' => null,
        ]);
        $decoyBefore = $this->attributes($decoy->fresh());
        $others = $this->snapshotExcept($post->id);

        $seeder = new Semax;
        $seeder->run();

        $post->refresh();
        $this->assertSame(Semax::CATEGORY_ID, (int) $post->product_category_id);
        $this->assertSame('Semax', $post->slug);
        $this->assertFilled($post);
        $this->assertSame(['slug_taken resolved', 'filled'], $seeder->outcomes);
        $this->assertSame([Semax::SLUG], $seeder->transactions);
        $this->assertSame($others, $this->snapshotExcept($post->id));
        $this->assertSame($decoyBefore, $this->attributes($decoy->fresh()));
        $this->assertSame(1, EducationPost::query()->where('product_category_id', Semax::CATEGORY_ID)->count());

        $stamp = $post->updated_at?->toJSON();
        $this->travel(5)->seconds();
        $again = new Semax;
        $again->run();
        $this->assertSame(['already_filled'], $again->outcomes);
        $this->assertSame($stamp, $post->fresh()->updated_at?->toJSON());
    }

    public function test_drift_skips_without_writing_or_attaching(): void
    {
        $this->category();
        $decoy = $this->decoy();
        $linked = EducationPost::create([
            'title' => 'Semax',
            'slug' => 'Semax',
            'product_category_id' => Semax::CATEGORY_ID,
            'status' => 'published',
            'show_in_encyclopedia' => true,
            'overview' => 'An editor already wrote a longer Semax overview that this fill must leave untouched.',
            'background' => null,
        ]);
        $orphan = EducationPost::create([
            'title' => 'Orphan',
            'slug' => 'semax-orphan-held',
            'product_category_id' => null,
            'status' => 'draft',
            'overview' => 'This orphan overview is long enough to count as drift and must stay unlinked.',
        ]);
        $orphan->slug = 'semax';
        $orphan->saveQuietly();
        $beforeLinked = $linked->fresh()->getAttributes();
        $beforeOrphan = $orphan->fresh()->getAttributes();
        $others = $this->snapshotExcept(null);

        $seeder = new Semax;
        $seeder->run();

        $this->assertSame($beforeLinked, $linked->fresh()->getAttributes());
        $this->assertSame('guard mismatch', $seeder->results['Semax.overview']);
        $this->assertSame('entry held: another column failed its guard', $seeder->results['Semax.background']);
        $this->assertSame(['guard mismatch'], $seeder->outcomes);
        $this->assertSame([], $seeder->transactions);
        $this->assertTrue($this->hasLog('warning', Semax::MIGRATION.' Semax: guard mismatch — nothing written'));
        $this->assertSame($others, $this->snapshotExcept(null));
        $this->assertSame($decoy->overview, $decoy->fresh()->overview);

        $linked->delete();
        $beforeOrphan = $orphan->fresh()->getAttributes();
        $this->logged = [];
        $again = new Semax;
        $again->run();
        $this->assertSame($beforeOrphan, $orphan->fresh()->getAttributes());
        $this->assertNull($orphan->fresh()->product_category_id);
        $this->assertSame(['guard mismatch'], $again->outcomes);
        $this->assertSame([], $again->transactions);
    }

    public function test_slug_held_by_another_category_stops(): void
    {
        $this->category();
        $other = ProductCategory::create([
            'name' => 'Other peptide',
            'slug' => 'other-peptide',
            'is_active' => true,
        ]);
        $held = EducationPost::create([
            'title' => 'Held elsewhere',
            'slug' => 'semax',
            'product_category_id' => $other->id,
            'status' => 'published',
            'overview' => 'KEEP',
        ]);
        $decoy = $this->decoy();
        $decoyBefore = $this->attributes($decoy->fresh());
        $before = $held->fresh()->getAttributes();
        $posts = EducationPost::count();

        $seeder = new Semax;
        $seeder->run();

        $this->assertSame(['slug_taken_elsewhere'], $seeder->outcomes);
        $this->assertSame('slug_taken_elsewhere', $seeder->results['Semax.overview']);
        $this->assertSame([], $seeder->transactions);
        $this->assertSame($before, $held->fresh()->getAttributes());
        $this->assertSame($other->id, (int) $held->fresh()->product_category_id);
        $this->assertNull(EducationPost::query()->where('product_category_id', Semax::CATEGORY_ID)->first());
        $this->assertSame($posts, EducationPost::count());
        $this->assertSame($decoyBefore, $this->attributes($decoy->fresh()));
        $this->assertTrue($this->hasLog('warning', Semax::MIGRATION.' Semax: slug_taken_elsewhere — nothing written'));
        $this->assertSame('Semax', ProductCategory::find(Semax::CATEGORY_ID)->slug);
    }

    private function assertFilled(EducationPost $post): void
    {
        $payload = (new Semax)->payload();
        foreach ($payload as $field => $target) {
            if ($field === 'product_category_id') {
                $this->assertSame(Semax::CATEGORY_ID, (int) $post->product_category_id);

                continue;
            }
            $this->assertSame(
                GuardedFieldWriter::comparable($target),
                GuardedFieldWriter::comparable($post->getAttribute($field)),
                $field
            );
        }
        $this->assertSame('published', $post->status);
        $this->assertTrue($post->show_in_encyclopedia);
        $this->assertSame('5', $post->read_time);
        $this->assertNull($post->amino_acid_sequence);
        $this->assertSame(Semax::OG_IMAGE, $post->seo_og_image);
        $this->assertSame('Semax', $post->slug);
        $this->assertSame(now('Asia/Bangkok')->toDateString(), $post->published_at?->toDateString());
        $this->assertStringNotContainsString('503A', (string) $post->overview);
        $this->assertStringNotContainsString('RA-82944', json_encode($post->regulatory_subsections));
    }

    private function category(): void
    {
        DB::table('product_categories')->insert([
            'id' => Semax::CATEGORY_ID,
            'name' => 'Semax',
            'slug' => 'Semax',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function decoy(): EducationPost
    {
        $category = ProductCategory::create([
            'name' => 'Adamax',
            'slug' => 'adamax',
            'is_active' => true,
        ]);

        return EducationPost::create([
            'title' => 'Adamax',
            'slug' => 'adamax',
            'product_category_id' => $category->id,
            'status' => 'published',
            'show_in_encyclopedia' => true,
            'overview' => 'KEEP-ADAMAX-OVERVIEW',
            'seo_page_title' => 'KEEP-ADAMAX-SEO',
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function snapshotExcept(?int $id): array
    {
        return EducationPost::query()->orderBy('id')->get()
            ->reject(fn (EducationPost $post) => $id !== null && (int) $post->id === $id)
            ->map(fn (EducationPost $post) => $post->getAttributes())
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function categorySnapshot(): array
    {
        return ProductCategory::query()->orderBy('id')->get()
            ->map(fn (ProductCategory $category) => $category->getAttributes())
            ->all();
    }

    /** @return array<string, mixed> */
    private function attributes(EducationPost $post): array
    {
        $attrs = $post->getAttributes();
        ksort($attrs);

        return $attrs;
    }

    private function hasLog(string $level, string $message): bool
    {
        foreach ($this->logged as $line) {
            if ($line['level'] === $level && $line['message'] === $message) {
                return true;
            }
        }

        return false;
    }
}
