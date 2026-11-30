<?php

namespace Tests\Feature;

use App\Models\EducationPost;
use App\Models\ProductCategory;
use App\Support\FaqPage;
use Database\Seeders\EncyclopediaKlowNovember30Seeder as Klow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 2026_11_30_150000 fills the empty KLOW encyclopedia post from the
 * 30 November 2026 QA text. An existing slug row is attached only when
 * its article fields are empty. A stale shell is not published.
 */
class EncyclopediaKlowNovember30Test extends TestCase
{
    use RefreshDatabase;

    private const SHA = 'cad26680230ee7cd9c6fd21d896337ba268d5197de4d525c092daff1d8ee1b73';

    private const SLUG = 'klow-blend-ghk-cu-bpc-157-tb-500-kpv';

    private const TITLE = 'What is KLOW? GLOW Plus KPV, Not More GHK';

    private const DESCRIPTION = 'KLOW is a marketplace name for GLOW (GHK-Cu, BPC-157, and TB-500) plus KPV, not more GHK-Cu. No clinical trial of the combination was identified.';

    private const IMAGE = '/images/encyclopedia/klow-featured.png';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_payload_is_pinned_and_the_shell_has_no_dosing_or_compounding_notes(): void
    {
        $this->assertSame(self::SHA, Klow::PAYLOAD_SHA256);
        $this->assertSame(self::SHA, hash_file('sha256', database_path(Klow::PAYLOAD_PATH)));
        $columns = (new Klow)->columns();
        $this->assertSame(Klow::COLUMNS, array_keys($columns));
        $this->assertSame(41, mb_strlen($columns['seo_page_title']));
        $this->assertSame(145, mb_strlen($columns['seo_description']));
        $this->assertSame(self::TITLE, $columns['seo_page_title']);
        $this->assertSame(self::TITLE, $columns['seo_og_title']);
        $this->assertSame(self::DESCRIPTION, $columns['seo_description']);
        $this->assertSame(self::DESCRIPTION, $columns['seo_og_description']);
        $this->assertSame('KLOW', $columns['seo_h1']);
        $this->assertSame('KLOW', $columns['title']);
        $this->assertSame('10', $columns['read_time']);
        $this->assertSame(self::IMAGE, $columns['seo_og_image']);
        $this->assertSame('GLOW (GHK-Cu, BPC-157, and TB-500) plus KPV', $columns['peptide_full_name']);
        $this->assertCount(6, $columns['faqs']);
        $this->assertCount(7, $columns['references']);
        $this->assertStringContainsString('sources checked for this page', $columns['preclinical_intro']);
        $this->assertStringNotContainsString('this draft', $columns['preclinical_intro']);
        $this->assertStringNotContainsString('not extra GHK', $columns['overview']);
        $this->assertStringNotContainsString('fourth component', $columns['overview']);

        $blob = json_encode($columns, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertDoesNotMatchRegularExpression('/\bmg\b/i', $blob);
        $this->assertStringNotContainsString('503A', $blob);
        $this->assertStringNotContainsString('HHS', $blob);
        $this->assertStringNotContainsString('%', $blob);
        $this->assertStringNotContainsString('67724-34-9', $blob);
        $this->assertSame(1, preg_match_all('/67727-97-3/', $blob) > 0 ? 1 : 0);
        preg_match_all('/\d{2,7}-\d{2}-\d/', $blob, $cas);
        $this->assertSame(['67727-97-3'], array_values(array_unique($cas[0])));
        preg_match_all('#https?://[^\s"\\\\]+#', $blob, $urls);
        $found = array_values(array_unique($urls[0]));
        sort($found);
        $this->assertSame([
            'https://pubchem.ncbi.nlm.nih.gov/',
            'https://pubmed.ncbi.nlm.nih.gov/12750433/',
            'https://pubmed.ncbi.nlm.nih.gov/16099219/',
            'https://pubmed.ncbi.nlm.nih.gov/18061177/',
            'https://pubmed.ncbi.nlm.nih.gov/26236730/',
            'https://pubmed.ncbi.nlm.nih.gov/40756949/',
            'https://www.fda.gov/media/193349/download',
        ], $found);

        $meta = (string) file_get_contents(database_path('seeders/data/encyclopedia-shells/'.self::SLUG.'/meta.md'));
        $body = (string) file_get_contents(database_path('seeders/data/encyclopedia-shells/'.self::SLUG.'/body.md'));
        $this->assertDoesNotMatchRegularExpression('/\bmg\b/i', $meta."\n".$body);
        $this->assertStringNotContainsString('503A', $meta.$body);
        $this->assertStringNotContainsString('HHS', $meta.$body);
        preg_match('/```json\n(.*)\n```/s', $meta, $jsonLd);
        $page = json_decode($jsonLd[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(6, $page['mainEntity']);
        foreach ($columns['faqs'] as $index => $faq) {
            $this->assertSame($page['mainEntity'][$index]['name'], $faq['question']);
            $this->assertSame($page['mainEntity'][$index]['acceptedAnswer']['text'], $faq['answer']);
        }

        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaKlowNovember30Seeder.php'));
        $migration = (string) file_get_contents(database_path('migrations/2026_11_30_150000_encyclopedia_klow_fill.php'));
        $this->assertStringContainsString('EncyclopediaPostMatch::find', $seeder);
        $this->assertStringContainsString('GuardedFieldWriter', $seeder);
        $this->assertStringContainsString('DB::transaction', $seeder);
        $this->assertStringContainsString('saveQuietly()', $seeder);
        $this->assertStringContainsString("defined('STDOUT') ? STDOUT : null", $seeder);
        $this->assertStringContainsString("defined('STDERR') ? STDERR : null", $seeder);
        $this->assertDoesNotMatchRegularExpression('/fwrite\(STD(ERR|OUT)/', $seeder);
        $this->assertStringContainsString('EncyclopediaKlowNovember30Seeder', $migration);
        $this->assertFileExists(public_path(ltrim(self::IMAGE, '/')));
    }

    public function test_create_publishes_the_payload_and_a_second_run_writes_nothing(): void
    {
        $category = $this->category();
        $neighbor = $this->neighbor();
        $categories = $this->categoryAttributes();
        $posts = $this->postAttributes();

        $seeder = new Klow;
        $seeder->run();

        $this->assertSame(['created', 'filled'], $seeder->outcomes);
        $post = EducationPost::query()->where('product_category_id', $category->id)->firstOrFail();
        $this->assertFilledPost($post);
        $this->assertSame($categories, $this->categoryAttributes());
        $this->assertSame($posts, $this->postAttributes($post->id));
        $this->assertSame(1, EducationPost::query()->where('product_category_id', $category->id)->count());
        $neighbor->refresh();
        $this->assertSame('Neighbor overview that must survive the KLOW fill.', $neighbor->overview);

        $snapshot = $post->fresh()->getAttributes();
        $this->travel(5)->seconds();
        $again = new Klow;
        $again->run();

        $this->assertSame(['already_filled'], $again->outcomes);
        $this->assertSame($snapshot, $post->fresh()->getAttributes());
        $this->assertSame($categories, $this->categoryAttributes());
        $this->assertSame($posts, $this->postAttributes($post->id));
        $this->assertSame(1, EducationPost::query()->whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])->count());
    }

    public function test_attach_empty_unlinked_row_then_second_run_is_a_no_op(): void
    {
        $category = $this->category();
        $row = EducationPost::create([
            'title' => 'placeholder',
            'slug' => self::SLUG,
            'status' => 'draft',
            'show_in_encyclopedia' => false,
            'product_category_id' => null,
            'overview' => '   ',
        ]);
        $posts = $this->postAttributes($row->id);
        $categories = $this->categoryAttributes();

        $seeder = new Klow;
        $seeder->run();

        $this->assertSame(['attached', 'filled'], $seeder->outcomes);
        $row->refresh();
        $this->assertSame($category->id, $row->product_category_id);
        $this->assertFilledPost($row);
        $this->assertSame(1, EducationPost::query()->count() - count($posts));
        $this->assertSame($posts, $this->postAttributes($row->id));
        $this->assertSame($categories, $this->categoryAttributes());

        $snapshot = $row->fresh()->getAttributes();
        $this->travel(5)->seconds();
        $again = new Klow;
        $again->run();
        $this->assertSame(['already_filled'], $again->outcomes);
        $this->assertSame($snapshot, $row->fresh()->getAttributes());
        $this->assertSame($posts, $this->postAttributes($row->id));
    }

    public function test_unpublished_empty_linked_row_is_attached_and_filled(): void
    {
        $category = $this->category();
        $row = EducationPost::create([
            'title' => 'placeholder',
            'slug' => 'other-slug-for-klow',
            'status' => 'draft',
            'show_in_encyclopedia' => false,
            'product_category_id' => $category->id,
        ]);
        $posts = $this->postAttributes($row->id);

        $seeder = new Klow;
        $seeder->run();

        $this->assertSame(['attached', 'filled'], $seeder->outcomes);
        $row->refresh();
        $this->assertSame(self::SLUG, $row->slug);
        $this->assertSame($category->id, $row->product_category_id);
        $this->assertFilledPost($row);
        $this->assertSame($posts, $this->postAttributes($row->id));
    }

    public function test_drift_skips_an_unlinked_shell_without_writing(): void
    {
        $category = $this->category();
        $row = EducationPost::create([
            'title' => 'KLOW (80mg)',
            'slug' => self::SLUG,
            'status' => 'draft',
            'show_in_encyclopedia' => false,
            'product_category_id' => null,
            'overview' => 'KLOW (80mg) is a four-peptide blend. Section 503A compounding notes for KPV and TB-500 belong in the old shell.',
            'published_at' => null,
        ]);
        $before = $row->fresh()->getAttributes();
        $posts = $this->postAttributes($row->id);
        $categories = $this->categoryAttributes();

        $seeder = new Klow;
        $seeder->run();

        $this->assertSame(['drift'], $seeder->outcomes);
        $this->assertSame($before, $row->fresh()->getAttributes());
        $this->assertNull($row->fresh()->product_category_id);
        $this->assertSame('draft', $row->fresh()->status);
        $this->assertNull(EducationPost::query()->where('product_category_id', $category->id)->first());
        $this->assertSame($posts, $this->postAttributes($row->id));
        $this->assertSame($categories, $this->categoryAttributes());
    }

    public function test_unpublished_linked_shell_is_not_published(): void
    {
        $category = $this->category();
        $row = EducationPost::create([
            'title' => 'KLOW shell',
            'slug' => self::SLUG,
            'status' => 'draft',
            'show_in_encyclopedia' => false,
            'product_category_id' => $category->id,
            'overview' => 'Old KLOW shell with a 503A compounding subsection and an 80mg label.',
        ]);
        $before = $row->fresh()->getAttributes();
        $posts = $this->postAttributes($row->id);

        $seeder = new Klow;
        $seeder->run();

        $this->assertSame(['drift'], $seeder->outcomes);
        $this->assertSame($before, $row->fresh()->getAttributes());
        $this->assertSame('draft', $row->fresh()->status);
        $this->assertFalse($row->fresh()->show_in_encyclopedia);
        $this->assertSame($posts, $this->postAttributes($row->id));
    }

    public function test_slug_taken_elsewhere_writes_nothing(): void
    {
        $category = $this->category();
        $other = ProductCategory::create([
            'name' => 'Other blend',
            'slug' => 'other-blend',
            'is_active' => true,
        ]);
        $row = EducationPost::create([
            'title' => 'Held elsewhere',
            'slug' => self::SLUG,
            'status' => 'published',
            'show_in_encyclopedia' => true,
            'product_category_id' => $other->id,
            'overview' => 'This post belongs to another category and must stay there.',
        ]);
        $before = $row->fresh()->getAttributes();
        $posts = $this->postAttributes($row->id);
        $categories = $this->categoryAttributes();

        $seeder = new Klow;
        $seeder->run();

        $this->assertSame(['slug_taken_elsewhere'], $seeder->outcomes);
        $this->assertSame($before, $row->fresh()->getAttributes());
        $this->assertSame($other->id, $row->fresh()->product_category_id);
        $this->assertNull(EducationPost::query()->where('product_category_id', $category->id)->first());
        $this->assertSame($posts, $this->postAttributes($row->id));
        $this->assertSame($categories, $this->categoryAttributes());
    }

    public function test_missing_category_and_slug_collision_write_nothing(): void
    {
        $neighbor = $this->neighbor();
        $posts = $this->postAttributes();
        $categories = $this->categoryAttributes();

        $missing = new Klow;
        $missing->run();
        $this->assertSame(['missing_category'], $missing->outcomes);
        $this->assertSame($posts, $this->postAttributes());
        $this->assertSame($categories, $this->categoryAttributes());

        ProductCategory::create(['name' => 'KLOW', 'slug' => self::SLUG, 'is_active' => true]);
        ProductCategory::create(['name' => 'KLOW alt', 'slug' => strtoupper(self::SLUG), 'is_active' => false]);
        $posts = $this->postAttributes();
        $categories = $this->categoryAttributes();

        $collision = new Klow;
        $collision->run();
        $this->assertSame(['collision'], $collision->outcomes);
        $this->assertSame($posts, $this->postAttributes());
        $this->assertSame($categories, $this->categoryAttributes());
        $this->assertSame(0, EducationPost::query()->whereRaw('LOWER(TRIM(slug)) = ?', [self::SLUG])->count());
        $this->assertSame('Neighbor overview that must survive the KLOW fill.', $neighbor->fresh()->overview);
    }

    public function test_assembled_page_matches_faq_json_ld_title_and_featured_image(): void
    {
        $this->category();
        (new Klow)->run();

        $post = EducationPost::query()->where('slug', self::SLUG)->firstOrFail();
        $this->assertSame('10', $post->read_time);
        $this->assertNull($post->cas_registry_number);
        $this->assertNull($post->molecular_formula);
        $this->assertNull($post->molecular_weight);
        $this->assertNull($post->amino_acid_sequence);
        $this->assertNull($post->human_use_intro);
        $this->assertNull($post->human_use_subsections);

        $this->get('/encyclopedia/'.self::SLUG)
            ->assertOk()
            ->assertSee('<title>'.self::TITLE.'</title>', false)
            ->assertSee('name="description" content="'.self::DESCRIPTION.'"', false)
            ->assertSee('property="og:title" content="'.self::TITLE.'"', false)
            ->assertSee('property="og:description" content="'.self::DESCRIPTION.'"', false)
            ->assertSee(self::IMAGE, false)
            ->assertDontSee('503A', false)
            ->assertDontSee('80mg', false)
            ->assertDontSee('67724-34-9', false)
            ->assertDontSee('/encyclopedia/ghk-cu-kpv', false)
            ->assertInertia(function ($page) use ($post) {
                $props = $page->toArray()['props'];
                $this->assertSame('KLOW', $props['name']);
                $this->assertSame('GLOW (GHK-Cu, BPC-157, and TB-500) plus KPV', $props['subtitle']);
                $this->assertSame(self::IMAGE, $props['featuredImage']);
                $this->assertSame(self::TITLE, $props['seo']['title']);
                $this->assertSame(self::DESCRIPTION, $props['seo']['description']);
                $this->assertSame(self::TITLE, $props['seo']['og_title']);
                $this->assertSame(self::DESCRIPTION, $props['seo']['og_description']);
                $this->assertStringContainsString(self::IMAGE, (string) $props['seo']['og_image']);
                $this->assertSame('KLOW', $props['seo']['h1']);
                $this->assertSame('', $props['drugStatus']);
                $this->assertSame('', $props['molecularInfo']['casNumber']);
                $this->assertSame('', $props['molecularInfo']['formula']);
                $this->assertSame('', $props['aminoAcidSequence']['sequence']);
                $this->assertSame(0, $props['aminoAcidSequence']['residueCount']);
                $this->assertSame($post->half_life, $props['halfLife']);
                $this->assertCount(6, $props['faqs']);
                $this->assertSame($post->faqs, $props['faqs']);
                $faqSchema = collect($props['seo']['schema'])->firstWhere('@type', 'FAQPage');
                $this->assertIsArray($faqSchema);
                $this->assertCount(6, $faqSchema['mainEntity']);
                $built = FaqPage::schema($post->faqs, url('/encyclopedia/'.self::SLUG.'#faq'));
                $this->assertSame($built['mainEntity'], $faqSchema['mainEntity']);
                foreach ($post->faqs as $index => $faq) {
                    $this->assertSame($faq['question'], $faqSchema['mainEntity'][$index]['name']);
                    $this->assertSame($faq['answer'], $faqSchema['mainEntity'][$index]['acceptedAnswer']['text']);
                }
                $article = json_encode($props, JSON_UNESCAPED_UNICODE);
                $this->assertDoesNotMatchRegularExpression('/\bmg\b/i', (string) $article);
                $this->assertStringNotContainsString('503A', (string) $article);
                $this->assertStringNotContainsString('%', (string) $article);

                return true;
            });
    }

    private function assertFilledPost(EducationPost $post): void
    {
        $columns = (new Klow)->columns();
        $this->assertSame('published', $post->status);
        $this->assertTrue($post->show_in_encyclopedia);
        $this->assertNotNull($post->published_at);
        foreach (Klow::COLUMNS as $field) {
            $this->assertEquals($columns[$field], $post->{$field}, $field);
        }
        $this->assertSame(self::SLUG, $post->slug);
    }

    private function category(): ProductCategory
    {
        return ProductCategory::create([
            'name' => 'KLOW',
            'slug' => self::SLUG,
            'description' => 'Comprehensive guide to KLOW peptides.',
            'is_active' => true,
        ]);
    }

    private function neighbor(): EducationPost
    {
        $category = ProductCategory::create([
            'name' => 'Neighbor',
            'slug' => 'neighbor-peptide',
            'description' => 'Leave this category description alone.',
            'is_active' => true,
        ]);

        return EducationPost::create([
            'title' => 'Neighbor',
            'slug' => 'neighbor-peptide',
            'product_category_id' => $category->id,
            'status' => 'published',
            'show_in_encyclopedia' => true,
            'overview' => 'Neighbor overview that must survive the KLOW fill.',
            'seo_page_title' => 'Neighbor title',
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function categoryAttributes(): array
    {
        return ProductCategory::query()->orderBy('id')->get()->map(fn (ProductCategory $category) => $category->getAttributes())->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function postAttributes(?int $exceptId = null): array
    {
        $query = EducationPost::query()->orderBy('id');
        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        return $query->get()->map(fn (EducationPost $post) => $post->getAttributes())->all();
    }
}
