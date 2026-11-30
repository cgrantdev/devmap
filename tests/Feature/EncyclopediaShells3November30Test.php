<?php

namespace Tests\Feature;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\EncyclopediaShellParser;
use App\Support\FaqPage;
use App\Support\GuardedFieldWriter;
use Database\Seeders\EncyclopediaShells3November30Seeder as Shells;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * 2026_11_30_170000 fills the blank BPC-157-TB-500, Melanotan-I, and
 * CJC-1295-Ipamorelin encyclopedia posts from the pinned payloads.
 */
class EncyclopediaShells3November30Test extends TestCase
{
    use RefreshDatabase;

    private const SEQUENCE = 'Ac-Ser-Tyr-Ser-Nle-Glu-His-D-Phe-Arg-Trp-Gly-Lys-Pro-Val-NH2';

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

    public function test_payloads_shells_images_and_stream_guards_are_pinned(): void
    {
        $this->assertFileExists(database_path('migrations/2026_11_30_170000_encyclopedia_shells3_fill.php'));
        $migration = (string) file_get_contents(database_path('migrations/2026_11_30_170000_encyclopedia_shells3_fill.php'));
        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaShells3November30Seeder.php'));
        $this->assertStringContainsString('EncyclopediaShells3November30Seeder', $migration);
        $this->assertStringContainsString('Previous field values are not restored.', $migration);
        $this->assertStringContainsString('EncyclopediaPostMatch::find', $seeder);
        $this->assertStringContainsString('GuardedFieldWriter', $seeder);
        $this->assertStringContainsString('DB::transaction', $seeder);
        $this->assertStringContainsString('saveQuietly()', $seeder);
        $this->assertSame(1, substr_count($seeder, 'DB::transaction('));
        $this->assertStringContainsString("defined('STDOUT') ? STDOUT : null", $seeder);
        $this->assertStringContainsString("defined('STDERR') ? STDERR : null", $seeder);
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

        ob_start();
        Shells::write(null, 'should-not-appear');
        $this->assertSame('', ob_get_clean());

        foreach (Shells::SLUGS as $slug => $spec) {
            $this->assertSame($spec['sha256'], hash_file('sha256', database_path($spec['path'])));
            $this->assertFileExists(public_path(ltrim($spec['image'], '/')));
            $payload = (new Shells)->payload($slug);
            $this->assertSame($spec['id'], $payload['product_category_id']);
            $this->assertSame($slug, $payload['slug']);
            $this->assertSame($spec['read_time'], $payload['read_time']);
            $this->assertSame($spec['image'], $payload['seo_og_image']);
            $this->assertSame('published', $payload['status']);
            $this->assertTrue($payload['show_in_encyclopedia']);
            $this->assertNull($payload['human_use_intro']);
            $this->assertSame([], $payload['human_use_subsections']);
            $this->assertCount(6, $payload['faqs']);
            $this->assertArrayNotHasKey('published_at', $payload);

            $body = (string) file_get_contents(database_path('seeders/data/encyclopedia-shells/'.$slug.'/body.md'));
            $meta = (string) file_get_contents(database_path('seeders/data/encyclopedia-shells/'.$slug.'/meta.md'));
            preg_match('/```json\n(.*)\n```/s', $meta, $jsonLd);
            $page = json_decode($jsonLd[1], true, 512, JSON_THROW_ON_ERROR);
            $this->assertCount(6, $page['mainEntity'], $slug);
            foreach ($payload['faqs'] as $index => $faq) {
                $this->assertSame($page['mainEntity'][$index]['name'], $faq['question'], $slug);
                $this->assertSame($page['mainEntity'][$index]['acceptedAnswer']['text'], $faq['answer'], $slug);
            }

            $blob = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach ([$body, $meta, $blob] as $haystack) {
                $this->assertStringNotContainsString('503A', (string) $haystack, $slug);
                $this->assertStringNotContainsString('HHS', (string) $haystack, $slug);
                $this->assertStringNotContainsString('Greenwich', (string) $haystack, $slug);
                $this->assertStringNotContainsString('Health Canada', (string) $haystack, $slug);
                $this->assertStringNotContainsString('67724-34-9', (string) $haystack, $slug);
                $this->assertDoesNotMatchRegularExpression('/\b(mg|mcg|µg)\b/i', (string) $haystack, $slug);
                $this->assertStringNotContainsString('%', (string) $haystack, $slug);
            }
            preg_match_all('#https?://[^"\s\\\\]+#', (string) $blob, $urls);
            $fda = array_values(array_filter($urls[0], fn ($url) => str_contains($url, 'www.fda.gov')));
            if ($slug === 'BPC-157-TB-500') {
                $this->assertSame(['https://www.fda.gov/media/193349/download'], array_values(array_unique($fda)));
            } else {
                $this->assertSame([], $fda, $slug);
            }
        }

        $bpc = (new Shells)->payload('BPC-157-TB-500');
        $this->assertSame(Shells::BPC_FULL_NAME, $bpc['peptide_full_name']);
        $this->assertSame(53, mb_strlen($bpc['seo_page_title']));
        $this->assertSame(147, mb_strlen($bpc['seo_description']));
        $this->assertNull($bpc['cas_registry_number']);
        $this->assertNull($bpc['amino_acid_sequence']);

        $melanotan = (new Shells)->payload('Melanotan-I');
        $this->assertSame(self::SEQUENCE, $melanotan['amino_acid_sequence']);
        $this->assertSame('C78H111N21O19', $melanotan['molecular_formula']);
        $this->assertSame('1646.85 g/mol (anhydrous free base)', $melanotan['molecular_weight']);
        $this->assertSame('75921-69-6', $melanotan['cas_registry_number']);
        $this->assertSame(49, mb_strlen($melanotan['seo_page_title']));
        $this->assertSame(146, mb_strlen($melanotan['seo_description']));
        $melanotanBody = (string) file_get_contents(database_path('seeders/data/encyclopedia-shells/Melanotan-I/body.md'));
        $melanotanMeta = (string) file_get_contents(database_path('seeders/data/encyclopedia-shells/Melanotan-I/meta.md'));
        $parsed = (new EncyclopediaShellParser)->parse('Melanotan-I', $melanotanBody, $melanotanMeta);
        $this->assertNull($parsed['amino_acid_sequence']);
        $this->assertSame(self::SEQUENCE, $melanotan['amino_acid_sequence']);
        $this->assertStringContainsString(self::SEQUENCE, $melanotanBody);

        $cjc = (new Shells)->payload('CJC-1295-Ipamorelin');
        $this->assertSame(54, mb_strlen($cjc['seo_page_title']));
        $this->assertSame(151, mb_strlen($cjc['seo_description']));
        $this->assertNull($cjc['amino_acid_sequence']);
        $this->assertSame('11', $bpc['read_time']);
        $this->assertSame('8', $melanotan['read_time']);
        $this->assertSame('10', $cjc['read_time']);
    }

    public function test_fill_on_empty_is_idempotent_and_leaves_other_posts_alone(): void
    {
        $this->categories();
        $decoy = $this->decoy();
        $posts = [];
        foreach (Shells::SLUGS as $slug => $spec) {
            $posts[$slug] = EducationPost::create([
                'title' => 'What is '.$this->names()[$slug].' - Peptide Encyclopedia - Peptidemap',
                'slug' => $slug,
                'product_category_id' => $spec['id'],
                'status' => 'published',
                'show_in_encyclopedia' => false,
                'overview' => 'stub',
                'seo_page_title' => 'What is '.$this->names()[$slug].' - Peptide Encyclopedia - Peptidemap',
                'seo_description' => 'Comprehensive guide to '.$this->names()[$slug].' peptides.',
                'faqs' => [],
                'key_points' => [],
                'seo_og_image' => null,
                'published_at' => null,
            ]);
        }
        $others = $this->snapshotExcept(array_map(fn (EducationPost $post) => $post->id, $posts));
        $categories = $this->categorySnapshot();

        $seeder = new Shells;
        $seeder->run();

        foreach (Shells::SLUGS as $slug => $spec) {
            $posts[$slug]->refresh();
            $this->assertFilled($posts[$slug], $slug);
            $this->assertSame(['filled'], $seeder->outcomes[$slug], $slug);
            $this->assertSame(GuardedFieldWriter::UPDATED, $seeder->results[$slug.'.overview'], $slug);
            $this->assertTrue($this->hasLog('info', Shells::MIGRATION.' '.$slug.': filled'), $slug);
        }
        $this->assertEqualsCanonicalizing(array_keys(Shells::SLUGS), $seeder->transactions);
        $this->assertSame($others, $this->snapshotExcept(array_map(fn (EducationPost $post) => $post->id, $posts)));
        $this->assertSame($categories, $this->categorySnapshot());
        $this->assertSame('KEEP-ADAMAX-OVERVIEW', $decoy->fresh()->overview);

        foreach (Shells::SLUGS as $slug => $spec) {
            $post = $posts[$slug]->fresh();
            $schema = FaqPage::schema($post->faqs, url('/encyclopedia/'.$slug.'#faq'));
            $this->assertSame('FAQPage', $schema['@type'], $slug);
            $this->assertCount(6, $schema['mainEntity'], $slug);
            foreach ($post->faqs as $index => $faq) {
                $this->assertSame($faq['question'], $schema['mainEntity'][$index]['name'], $slug);
                $this->assertSame($faq['answer'], $schema['mainEntity'][$index]['acceptedAnswer']['text'], $slug);
            }
            $this->get('/encyclopedia/'.$slug)
                ->assertOk()
                ->assertInertia(function ($page) use ($post, $slug, $spec) {
                    $props = $page->toArray()['props'];
                    $this->assertSame($post->overview, $props['overview'], $slug);
                    $this->assertSame($post->faqs, $props['faqs'], $slug);
                    $this->assertSame($spec['image'], $props['featuredImage'], $slug);
                    $this->assertSame($post->amino_acid_sequence ?? '', $props['aminoAcidSequence']['sequence'], $slug);
                    $faqSchema = collect($props['seo']['schema'])->firstWhere('@type', 'FAQPage');
                    $this->assertSame($post->faqs[0]['question'], $faqSchema['mainEntity'][0]['name'], $slug);
                    $this->assertSame($post->faqs[0]['answer'], $faqSchema['mainEntity'][0]['acceptedAnswer']['text'], $slug);

                    return true;
                });
        }

        $this->assertSame(Shells::BPC_FULL_NAME, $posts['BPC-157-TB-500']->peptide_full_name);
        $this->assertSame(self::SEQUENCE, $posts['Melanotan-I']->amino_acid_sequence);

        $stamps = [];
        $attributes = [];
        foreach ($posts as $slug => $post) {
            $stamps[$slug] = $post->fresh()->updated_at?->toJSON();
            $attributes[$slug] = $post->fresh()->getAttributes();
        }
        $this->travel(5)->seconds();
        $this->logged = [];
        $again = new Shells;
        $again->run();

        foreach (Shells::SLUGS as $slug => $spec) {
            $this->assertSame(['already_filled'], $again->outcomes[$slug], $slug);
            $this->assertSame(GuardedFieldWriter::ALREADY, $again->results[$slug.'.overview'], $slug);
            $this->assertSame($attributes[$slug], $posts[$slug]->fresh()->getAttributes(), $slug);
            $this->assertSame($stamps[$slug], $posts[$slug]->fresh()->updated_at?->toJSON(), $slug);
            $this->assertTrue($this->hasLog('info', Shells::MIGRATION.' '.$slug.': already_filled'), $slug);
        }
        $this->assertEqualsCanonicalizing(array_keys(Shells::SLUGS), $again->transactions);
        $this->assertSame($others, $this->snapshotExcept(array_map(fn (EducationPost $post) => $post->id, $posts)));
        $this->assertSame($categories, $this->categorySnapshot());
    }

    public function test_orphan_slug_row_is_attached_and_filled(): void
    {
        $this->categories();
        $decoy = $this->decoy();
        $decoyBefore = $this->attributes($decoy->fresh());
        $posts = [];
        foreach (Shells::SLUGS as $slug => $spec) {
            $posts[$slug] = EducationPost::create([
                'title' => '',
                'slug' => strtolower($slug),
                'product_category_id' => null,
                'status' => 'draft',
                'show_in_encyclopedia' => false,
                'overview' => null,
            ]);
        }
        $others = $this->snapshotExcept(array_map(fn (EducationPost $post) => $post->id, $posts));

        $seeder = new Shells;
        $seeder->run();

        foreach (Shells::SLUGS as $slug => $spec) {
            $posts[$slug]->refresh();
            $this->assertSame($spec['id'], (int) $posts[$slug]->product_category_id, $slug);
            $this->assertSame($slug, $posts[$slug]->slug, $slug);
            $this->assertFilled($posts[$slug], $slug);
            $this->assertSame(['attached', 'filled'], $seeder->outcomes[$slug], $slug);
            $this->assertSame(1, EducationPost::query()->where('product_category_id', $spec['id'])->count(), $slug);
        }
        $this->assertEqualsCanonicalizing(array_keys(Shells::SLUGS), $seeder->transactions);
        $this->assertSame($others, $this->snapshotExcept(array_map(fn (EducationPost $post) => $post->id, $posts)));
        $this->assertSame($decoyBefore, $this->attributes($decoy->fresh()));

        $stamps = [];
        foreach ($posts as $slug => $post) {
            $stamps[$slug] = $post->fresh()->updated_at?->toJSON();
        }
        $this->travel(5)->seconds();
        $again = new Shells;
        $again->run();
        foreach (Shells::SLUGS as $slug => $spec) {
            $this->assertSame(['already_filled'], $again->outcomes[$slug], $slug);
            $this->assertSame($stamps[$slug], $posts[$slug]->fresh()->updated_at?->toJSON(), $slug);
        }
    }

    public function test_drift_skips_without_publishing(): void
    {
        $this->categories();
        $decoy = $this->decoy();
        $posts = [];
        $bad = [
            'BPC-157-TB-500' => 'Old #81 shell. U.S. compounding policy and blends (as of 29 October 2026). Section 503A text and an 80 mg label must stay unpublished.',
            'Melanotan-I' => 'This existing Melanotan-I article already has editor text and must not be replaced or published by the fill.',
            'CJC-1295-Ipamorelin' => 'Old blend shell that still mentions a 5 mg/5 mg fill ratio and must not be published.',
        ];
        foreach (Shells::SLUGS as $slug => $spec) {
            $posts[$slug] = EducationPost::create([
                'title' => $slug.' shell',
                'slug' => strtolower($slug),
                'product_category_id' => null,
                'status' => 'draft',
                'show_in_encyclopedia' => false,
                'overview' => $bad[$slug],
                'published_at' => null,
            ]);
        }
        $before = [];
        foreach ($posts as $slug => $post) {
            $before[$slug] = $post->fresh()->getAttributes();
        }
        $others = $this->snapshotExcept(null);
        $categories = $this->categorySnapshot();

        $seeder = new Shells;
        $seeder->run();

        foreach (Shells::SLUGS as $slug => $spec) {
            $this->assertSame(['skipped_drift'], $seeder->outcomes[$slug], $slug);
            $this->assertSame($before[$slug], $posts[$slug]->fresh()->getAttributes(), $slug);
            $this->assertNull($posts[$slug]->fresh()->product_category_id, $slug);
            $this->assertSame('draft', $posts[$slug]->fresh()->status, $slug);
            $this->assertFalse($posts[$slug]->fresh()->show_in_encyclopedia, $slug);
            $this->assertNull(EducationPost::query()->where('product_category_id', $spec['id'])->first(), $slug);
            $this->assertTrue($this->hasLog('warning', Shells::MIGRATION.' '.$slug.': skipped_drift — nothing written'), $slug);
        }
        $this->assertSame([], $seeder->transactions);
        $this->assertSame($others, $this->snapshotExcept(null));
        $this->assertSame($categories, $this->categorySnapshot());
        $this->assertSame('KEEP-ADAMAX-OVERVIEW', $decoy->fresh()->overview);

        foreach ($posts as $post) {
            $post->delete();
        }
        $linked = [];
        foreach (Shells::SLUGS as $slug => $spec) {
            $linked[$slug] = EducationPost::create([
                'title' => $slug,
                'slug' => $slug,
                'product_category_id' => $spec['id'],
                'status' => 'draft',
                'show_in_encyclopedia' => false,
                'overview' => $bad[$slug],
            ]);
        }
        $linkedBefore = [];
        foreach ($linked as $slug => $post) {
            $linkedBefore[$slug] = $post->fresh()->getAttributes();
        }
        $this->logged = [];
        $again = new Shells;
        $again->run();
        foreach (Shells::SLUGS as $slug => $spec) {
            $this->assertSame(['skipped_drift'], $again->outcomes[$slug], $slug);
            $this->assertSame($linkedBefore[$slug], $linked[$slug]->fresh()->getAttributes(), $slug);
            $this->assertSame('draft', $linked[$slug]->fresh()->status, $slug);
        }
        $this->assertSame([], $again->transactions);
    }

    public function test_slug_taken_elsewhere_writes_nothing(): void
    {
        $this->categories();
        $decoy = $this->decoy();
        $decoyBefore = $this->attributes($decoy->fresh());
        $held = [];
        $others = [];
        foreach (Shells::SLUGS as $slug => $spec) {
            $others[$slug] = ProductCategory::create([
                'name' => 'Other '.$slug,
                'slug' => 'other-'.$slug,
                'is_active' => true,
            ]);
            $held[$slug] = EducationPost::create([
                'title' => 'Held elsewhere',
                'slug' => strtolower($slug),
                'product_category_id' => $others[$slug]->id,
                'status' => 'published',
                'overview' => 'KEEP '.$slug,
            ]);
        }
        $before = [];
        foreach ($held as $slug => $post) {
            $before[$slug] = $post->fresh()->getAttributes();
        }
        $count = EducationPost::count();

        $seeder = new Shells;
        $seeder->run();

        foreach (Shells::SLUGS as $slug => $spec) {
            $this->assertSame(['slug_taken_elsewhere'], $seeder->outcomes[$slug], $slug);
            $this->assertSame($before[$slug], $held[$slug]->fresh()->getAttributes(), $slug);
            $this->assertSame($others[$slug]->id, (int) $held[$slug]->fresh()->product_category_id, $slug);
            $this->assertNull(EducationPost::query()->where('product_category_id', $spec['id'])->first(), $slug);
            $this->assertTrue($this->hasLog('warning', Shells::MIGRATION.' '.$slug.': slug_taken_elsewhere — nothing written'), $slug);
            $this->assertSame($slug, ProductCategory::find($spec['id'])->slug, $slug);
        }
        $this->assertSame([], $seeder->transactions);
        $this->assertSame($count, EducationPost::count());
        $this->assertSame($decoyBefore, $this->attributes($decoy->fresh()));
    }

    public function test_missing_category_creates_nothing(): void
    {
        $decoy = $this->decoy();
        $before = $this->attributes($decoy->fresh());
        $count = EducationPost::count();
        $seeder = new Shells;
        $seeder->run();
        foreach (array_keys(Shells::SLUGS) as $slug) {
            $this->assertSame(['missing_category'], $seeder->outcomes[$slug], $slug);
            $this->assertTrue($this->hasLog('warning', Shells::MIGRATION.' '.$slug.': missing_category — nothing written'), $slug);
        }
        $this->assertSame([], $seeder->transactions);
        $this->assertSame($count, EducationPost::count());
        $this->assertSame($before, $this->attributes($decoy->fresh()));
    }

    private function assertFilled(EducationPost $post, string $slug): void
    {
        $payload = (new Shells)->payload($slug);
        foreach ($payload as $field => $target) {
            if ($field === 'product_category_id') {
                $this->assertSame(Shells::SLUGS[$slug]['id'], (int) $post->product_category_id, $slug);

                continue;
            }
            $this->assertSame(
                GuardedFieldWriter::comparable($target),
                GuardedFieldWriter::comparable($post->getAttribute($field)),
                $slug.'.'.$field
            );
        }
        $this->assertSame('published', $post->status, $slug);
        $this->assertTrue($post->show_in_encyclopedia, $slug);
        $this->assertSame(Shells::SLUGS[$slug]['read_time'], $post->read_time, $slug);
        $this->assertSame(Shells::SLUGS[$slug]['image'], $post->seo_og_image, $slug);
        $this->assertSame($slug, $post->slug, $slug);
        $this->assertSame(now()->toDateString(), $post->published_at?->toDateString(), $slug);
        $this->assertCount(6, $post->faqs, $slug);
        if ($slug === 'BPC-157-TB-500') {
            $this->assertSame(Shells::BPC_FULL_NAME, $post->peptide_full_name);
            $this->assertNull($post->amino_acid_sequence);
        }
        if ($slug === 'Melanotan-I') {
            $this->assertSame(self::SEQUENCE, $post->amino_acid_sequence);
        }
    }

    private function categories(): void
    {
        foreach (Shells::SLUGS as $slug => $spec) {
            DB::table('product_categories')->insert([
                'id' => $spec['id'],
                'name' => $this->names()[$slug],
                'slug' => $slug,
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @return array<string, string> */
    private function names(): array
    {
        return [
            'BPC-157-TB-500' => 'BPC-157 / TB-500',
            'Melanotan-I' => 'Melanotan-I',
            'CJC-1295-Ipamorelin' => 'CJC-1295 / Ipamorelin',
        ];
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

    /**
     * @param  list<int>|null  $ids
     * @return list<array<string, mixed>>
     */
    private function snapshotExcept(?array $ids): array
    {
        return EducationPost::query()->orderBy('id')->get()
            ->reject(fn (EducationPost $post) => $ids !== null && in_array((int) $post->id, $ids, true))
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
