<?php

namespace Tests\Feature;

use App\Http\Controllers\Frontend\EncyclopediaController;
use App\Models\CategoryAlias;
use App\Models\EducationPost;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\EncyclopediaShellParser;
use App\Support\FaqPage;
use Database\Seeders\EncyclopediaCategoryCreateSeeder;
use FilesystemIterator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class GhkCuKpvEncyclopediaTest extends TestCase
{
    use RefreshDatabase;

    private const SLUG = 'ghk-cu-kpv';

    private const H1 = 'GHK-Cu + KPV';

    private const SUBTITLE = 'A two-component marketplace blend of GHK-Cu and KPV';

    private const SEO_TITLE = 'What is GHK-Cu + KPV? A Two-Component Blend';

    private const SEO_DESCRIPTION = 'GHK-Cu + KPV is a two-component catalog blend, not KLOW (which also names BPC-157 and TB-500). No clinical trial of the combination was identified.';

    private const HALF_LIFE = 'Not established for the combination.';

    private const KPV_CAS = '67727-97-3';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_category_is_created_inactive_and_rerun_does_not_reactivate_or_touch_products(): void
    {
        $this->assertBlendEntry();

        $ghk = ProductCategory::create([
            'name' => 'GHK-Cu',
            'slug' => 'GHK-Cu',
            'is_active' => true,
            'description' => 'GHK-CU-LISTINGS-STAY',
        ]);
        $listingIds = [];
        for ($i = 1; $i <= 13; $i++) {
            $listingIds[] = Product::create([
                'name' => 'GHK-Cu + KPV listing '.$i,
                'slug' => 'ghk-cu-kpv-listing-'.$i,
                'product_category_id' => $ghk->id,
                'status' => 'active',
                'hidden' => false,
            ])->id;
        }
        $iron = new Product;
        $iron->forceFill([
            'id' => 4249,
            'name' => 'Iron Protocol',
            'slug' => 'iron-protocol',
            'product_category_id' => null,
            'status' => 'active',
            'hidden' => false,
        ]);
        $iron->save();
        $three = ProductCategory::create([
            'name' => 'GHK-CU/BPC 157/KPV',
            'slug' => 'ghk-cu-bpc-157-kpv',
            'is_active' => true,
            'description' => 'THREE-COMPONENT-KEEP',
        ]);
        EducationPost::create([
            'title' => 'GHK-CU/BPC 157/KPV',
            'slug' => 'ghk-cu-bpc-157-kpv',
            'product_category_id' => $three->id,
            'status' => 'published',
            'show_in_encyclopedia' => true,
            'overview' => 'THREE-COMPONENT-OVERVIEW-KEEP',
        ]);

        $category = ProductCategory::query()->where('slug', self::SLUG)->firstOrFail();
        $post = EducationPost::query()->where('product_category_id', $category->id)->firstOrFail();
        $categoryStamp = $category->updated_at?->toJSON();
        $postStamp = $post->updated_at?->toJSON();
        $postSnapshot = $post->getAttributes();
        $categorySnapshot = $category->getAttributes();
        $others = $this->otherPosts();
        $otherCategories = $this->otherCategories();
        $products = $this->productRows();
        $aliases = $this->aliasRows();

        $this->travel(5)->seconds();
        $seeder = new EncyclopediaCategoryCreateSeeder;
        $seeder->run();

        $this->assertContains(self::SLUG, $seeder->report['skipped_already_filled']);
        $this->assertNotContains(self::SLUG, $seeder->report['filled']);
        $this->assertNotContains(self::SLUG, $seeder->report['created_categories']);
        $this->assertSame($categoryStamp, $category->fresh()->updated_at?->toJSON());
        $this->assertSame($postStamp, $post->fresh()->updated_at?->toJSON());
        $this->assertSame($postSnapshot, $post->fresh()->getAttributes());
        $this->assertSame($categorySnapshot, $category->fresh()->getAttributes());
        $this->assertFalse($category->fresh()->is_active);
        $this->assertSame($others, $this->otherPosts());
        $this->assertSame($otherCategories, $this->otherCategories());
        $this->assertSame($products, $this->productRows());
        $this->assertSame($aliases, $this->aliasRows());
        $this->assertSame($ghk->id, Product::query()->whereIn('id', $listingIds)->pluck('product_category_id')->unique()->sole());
        $this->assertNull(Product::query()->findOrFail(4249)->product_category_id);
        $this->assertSame('Iron Protocol', Product::query()->findOrFail(4249)->name);
        $this->assertSame(0, Product::query()->where('product_category_id', $category->id)->count());
        $this->assertSame('THREE-COMPONENT-KEEP', $three->fresh()->description);
        $this->assertTrue($three->fresh()->is_active);
        $this->assertSame('THREE-COMPONENT-OVERVIEW-KEEP', EducationPost::query()->where('slug', 'ghk-cu-bpc-157-kpv')->value('overview'));
        $this->assertSame('GHK-CU-LISTINGS-STAY', $ghk->fresh()->description);

        $this->forgetBlend();
        $products = $this->productRows();
        $others = $this->otherPosts();
        $otherCategories = $this->otherCategories();
        $aliases = $this->aliasRows();

        $this->migrateUp();

        $this->assertBlendEntry();
        $this->assertSame($products, $this->productRows());
        $this->assertSame($others, $this->otherPosts());
        $this->assertSame($otherCategories, $this->otherCategories());
        $this->assertSame($aliases, $this->aliasRows());
        $this->assertSame($ghk->id, Product::query()->whereIn('id', $listingIds)->pluck('product_category_id')->unique()->sole());
        $this->assertNull(Product::query()->findOrFail(4249)->product_category_id);
        $this->assertSame(0, Product::query()->where('product_category_id', ProductCategory::query()->where('slug', self::SLUG)->value('id'))->count());

        $category = ProductCategory::query()->where('slug', self::SLUG)->firstOrFail();
        $post = EducationPost::query()->where('product_category_id', $category->id)->firstOrFail();
        $categoryStamp = $category->updated_at?->toJSON();
        $postStamp = $post->updated_at?->toJSON();
        $postSnapshot = $post->getAttributes();
        $categorySnapshot = $category->getAttributes();

        $this->travel(5)->seconds();
        $this->migrateUp();

        $this->assertSame($categoryStamp, $category->fresh()->updated_at?->toJSON());
        $this->assertSame($postStamp, $post->fresh()->updated_at?->toJSON());
        $this->assertSame($postSnapshot, $post->fresh()->getAttributes());
        $this->assertSame($categorySnapshot, $category->fresh()->getAttributes());
        $this->assertFalse($category->fresh()->is_active);
        $this->assertSame(1, ProductCategory::query()->whereRaw('LOWER(slug) = ?', [self::SLUG])->count());
        $this->assertSame(1, EducationPost::query()->where('product_category_id', $category->id)->count());

        $migration = require database_path('migrations/2026_11_30_160000_create_ghk_cu_kpv_encyclopedia_entry.php');
        $migration->down();
        $this->assertFalse($category->fresh()->is_active);
        $this->assertNotNull($post->fresh());
        $this->assertSame($postSnapshot, $post->fresh()->getAttributes());
        $this->assertNull(Product::query()->findOrFail(4249)->product_category_id);
    }

    public function test_parser_stores_seo_identity_and_faqs_match_json_ld(): void
    {
        $body = (string) file_get_contents(database_path('seeders/data/encyclopedia-shells/ghk-cu-kpv/body.md'));
        $meta = (string) file_get_contents(database_path('seeders/data/encyclopedia-shells/ghk-cu-kpv/meta.md'));
        $parsed = (new EncyclopediaShellParser)->parse(self::SLUG, $body, $meta);
        $jsonFaqs = $this->jsonFaqs($meta);

        $this->assertSame(self::H1, $parsed['title']);
        $this->assertNotSame(self::SLUG, $parsed['title']);
        $this->assertSame(self::H1, $parsed['seo_h1']);
        $this->assertSame(self::SUBTITLE, $parsed['peptide_full_name']);
        $this->assertSame(self::SEO_TITLE, $parsed['seo_page_title']);
        $this->assertSame(43, mb_strlen((string) $parsed['seo_page_title']));
        $this->assertSame(self::SEO_DESCRIPTION, $parsed['seo_description']);
        $this->assertSame(147, mb_strlen((string) $parsed['seo_description']));
        $this->assertSame(self::SEO_TITLE, $parsed['seo_og_title']);
        $this->assertSame(self::SEO_DESCRIPTION, $parsed['seo_og_description']);
        $this->assertNull($parsed['description']);
        $this->assertNull($parsed['cas_registry_number']);
        $this->assertNull($parsed['molecular_formula']);
        $this->assertNull($parsed['molecular_weight']);
        $this->assertNull($parsed['amino_acid_sequence']);
        $this->assertSame(self::HALF_LIFE, $parsed['half_life']);
        $this->assertSame([], $parsed['tags']);
        $this->assertCount(6, $parsed['faqs']);
        $this->assertSame($jsonFaqs, $parsed['faqs']);
        $this->assertCount(4, $parsed['references']);
        $this->assertSame(
            'https://pubchem.ncbi.nlm.nih.gov/compound/125672',
            $parsed['references'][3]['links'][0]['url']
        );
        $this->assertStringNotContainsString('## Field: overviewShort', $body);
        $this->assertStringNotContainsString('This draft does not change that category.', $body);
        $this->assertStringNotContainsString('Do not assign a single half-life', $body);

        $category = ProductCategory::query()->where('slug', self::SLUG)->firstOrFail();
        $post = EducationPost::query()->where('product_category_id', $category->id)->firstOrFail();
        $this->assertSame(self::H1, $post->title);
        $this->assertSame(self::H1, $post->seo_h1);
        $this->assertSame(self::SUBTITLE, $post->peptide_full_name);
        $this->assertSame(self::SEO_TITLE, $post->seo_page_title);
        $this->assertSame(self::SEO_DESCRIPTION, $post->seo_description);
        $this->assertSame(self::SEO_TITLE, $category->meta_title);
        $this->assertSame(self::SEO_DESCRIPTION, $category->meta_description);
        $this->assertSame($jsonFaqs, $post->faqs);
        $this->assertNull($post->read_time);
        $this->assertNull($post->seo_og_image);
        $this->assertNull($post->cas_registry_number);
        $this->assertNull($post->molecular_formula);
        $this->assertNull($post->molecular_weight);
        $this->assertNull($post->amino_acid_sequence);
        $this->assertSame(self::HALF_LIFE, $post->half_life);
        $this->assertStringContainsString('sources checked on 30 November 2026', (string) $post->preclinical_intro);

        $blurb = (new \ReflectionMethod(EncyclopediaController::class, 'truncateToSentences'))
            ->invoke(new EncyclopediaController, $post->overview, 450);
        $this->assertStringContainsString('No published clinical trial of a GHK-Cu and KPV combination was identified.', $blurb);
        $this->assertStringContainsString('Educational only.', $blurb);

        $schema = FaqPage::schema($post->faqs, url('/encyclopedia/'.self::SLUG.'#faq'));
        $this->assertSame('FAQPage', $schema['@type']);
        $this->assertCount(6, $schema['mainEntity']);
        foreach ($post->faqs as $index => $faq) {
            $this->assertSame($faq['question'], $schema['mainEntity'][$index]['name']);
            $this->assertSame($faq['answer'], $schema['mainEntity'][$index]['acceptedAnswer']['text']);
        }

        $visible = (new \ReflectionMethod(EncyclopediaController::class, 'visibleFaqs'))
            ->invoke(new EncyclopediaController, $post, null, self::SLUG);
        $this->assertSame($post->faqs, $visible);
        $this->assertSame('', (new \ReflectionMethod(EncyclopediaController::class, 'clinicalLabel'))
            ->invoke(new EncyclopediaController, $category, 'status'));

        $haystack = $body."\n".$meta."\n".json_encode($post->only([
            'title', 'overview', 'description', 'background', 'conclusion', 'faqs', 'key_points',
            'seo_h1', 'seo_page_title', 'seo_description', 'seo_og_title', 'seo_og_description',
            'peptide_full_name', 'mechanism_subsections', 'regulatory_subsections', 'references',
            'half_life', 'preclinical_intro', 'areas_of_research_intro',
        ]), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString(self::KPV_CAS, $haystack);
        $this->assertStringNotContainsString('67724-34-9', $haystack);
        $this->assertStringNotContainsString('503A', $haystack);
        $this->assertStringNotContainsString('HHS', $haystack);
        $this->assertStringNotContainsString('Iron Protocol', $haystack);
        $this->assertStringNotContainsString('/product/', $haystack);
        $this->assertDoesNotMatchRegularExpression('/\bmg\b/i', $haystack);
        $this->assertDoesNotMatchRegularExpression('/\b4249\b/', $haystack);

        $seeder = (string) file_get_contents(database_path('seeders/EncyclopediaCategoryCreateSeeder.php'));
        $this->assertStringContainsString("defined('STDERR') ? STDERR : null", $seeder);
        $this->assertStringContainsString("defined('STDOUT') ? STDOUT : null", $seeder);
        $this->assertDoesNotMatchRegularExpression('/fwrite\(STD(ERR|OUT)/', $seeder);
        $this->assertStringContainsString('DB::transaction', $seeder);
        $this->assertStringContainsString('saveQuietly()', $seeder);
        $this->assertFileDoesNotExist(public_path('images/encyclopedia/ghk-cu-kpv-featured.png'));
    }

    public function test_inactive_category_is_404_and_absent_from_index_sitemap_and_search(): void
    {
        $category = ProductCategory::query()->where('slug', self::SLUG)->firstOrFail();
        $this->assertFalse($category->is_active);

        $this->get('/encyclopedia/'.self::SLUG)->assertNotFound();
        $this->get('/encyclopedia/GHK-Cu-KPV')->assertNotFound();
        $this->get('/compare/'.self::SLUG)->assertNotFound();

        $this->get('/encyclopedia')
            ->assertOk()
            ->assertDontSee('/encyclopedia/'.self::SLUG, false)
            ->assertInertia(fn ($page) => $page->where('encyclopediaEntries', function ($entries) {
                return ! collect($entries)->pluck('slug')->contains(self::SLUG);
            }));

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringNotContainsString('/encyclopedia/'.self::SLUG, $xml);
        $this->assertStringNotContainsString('/compare/'.self::SLUG, $xml);

        $this->get('/search?q='.self::SLUG)
            ->assertOk()
            ->assertDontSee('/encyclopedia/'.self::SLUG, false)
            ->assertInertia(fn ($page) => $page->where('results.encyclopedia', function ($entries) {
                return ! collect($entries)->pluck('slug')->contains(self::SLUG);
            }));

        $suggest = $this->getJson('/api/search/suggest?q='.self::SLUG)->assertOk()->json();
        $this->assertStringNotContainsString(self::SLUG, json_encode($suggest));

        $this->assertSlugAbsentFromApplicationCode();
    }

    public function test_assembled_page_faq_json_ld_matches_visible_faqs(): void
    {
        $category = ProductCategory::query()->where('slug', self::SLUG)->firstOrFail();
        $category->is_active = true;
        $category->save();

        $this->get('/encyclopedia/'.self::SLUG)
            ->assertOk()
            ->assertInertia(function ($page) {
                $props = $page->toArray()['props'];
                $this->assertSame(self::H1, $props['name']);
                $this->assertSame(self::H1, $props['seo']['h1']);
                $this->assertSame(self::SEO_TITLE, $props['seo']['title']);
                $this->assertSame(self::SEO_DESCRIPTION, $props['seo']['description']);
                $this->assertSame(self::SUBTITLE, $props['subtitle']);
                $this->assertCount(6, $props['faqs']);
                $faqSchema = collect($props['seo']['schema'])->firstWhere('@type', 'FAQPage');
                $this->assertIsArray($faqSchema);
                $this->assertCount(6, $faqSchema['mainEntity']);
                foreach ($props['faqs'] as $index => $faq) {
                    $this->assertSame($faq['question'], $faqSchema['mainEntity'][$index]['name']);
                    $this->assertSame($faq['answer'], $faqSchema['mainEntity'][$index]['acceptedAnswer']['text']);
                }
                $this->assertSame('', $props['drugStatus']);
                $this->assertSame([], $props['routes']);
                $this->assertSame(self::HALF_LIFE, $props['halfLife']);
                $this->assertSame('', $props['aminoAcidSequence']['sequence']);
                $this->assertSame(0, $props['aminoAcidSequence']['residueCount']);
                $this->assertSame('', $props['molecularInfo']['casNumber']);
                $this->assertSame('', $props['molecularInfo']['formula']);
                $this->assertNull($props['featuredImage']);
                $this->assertSame([], $props['products']);
                $this->assertSame(0, $props['vendorCount']);
                $this->assertSame([], $props['relatedPages']);
                $this->assertNull(EducationPost::query()->where('slug', self::SLUG)->firstOrFail()->seo_og_image);
                $this->assertNull(EducationPost::query()->where('slug', self::SLUG)->firstOrFail()->read_time);
                $blob = json_encode($props, JSON_UNESCAPED_UNICODE);
                $this->assertStringContainsString(self::KPV_CAS, $blob);
                $this->assertStringNotContainsString('67724-34-9', $blob);
                $this->assertStringNotContainsString('503A', $blob);
                $this->assertStringNotContainsString('HHS', $blob);
                $this->assertStringNotContainsString('/product/', $blob);
                $this->assertDoesNotMatchRegularExpression('/\bmg\b/i', $blob);

                return true;
            });
    }

    public function test_existing_active_row_stays_active_and_iron_protocol_stays_uncategorized(): void
    {
        $this->forgetBlend();
        $category = ProductCategory::create([
            'name' => 'GHK-Cu + KPV',
            'slug' => self::SLUG,
            'description' => 'Catalog blurb that must stay.',
            'is_active' => true,
        ]);
        $before = $category->only(['name', 'slug', 'description', 'is_active', 'research_area', 'meta_title', 'meta_description']);
        $updated = $category->updated_at?->toJSON();
        $ghk = ProductCategory::create([
            'name' => 'GHK-Cu',
            'slug' => 'GHK-Cu',
            'is_active' => true,
        ]);
        $listingIds = [];
        for ($i = 1; $i <= 13; $i++) {
            $listingIds[] = Product::create([
                'name' => 'GHK-Cu + KPV listing '.$i,
                'slug' => 'ghk-cu-kpv-held-'.$i,
                'product_category_id' => $ghk->id,
            ])->id;
        }
        $iron = new Product;
        $iron->forceFill([
            'id' => 4249,
            'name' => 'Iron Protocol',
            'slug' => 'iron-protocol',
            'product_category_id' => null,
        ]);
        $iron->save();
        $products = $this->productRows();
        $others = $this->otherPosts();

        $this->travel(5)->seconds();
        $seeder = new EncyclopediaCategoryCreateSeeder;
        $seeder->run();

        $this->assertContains(self::SLUG, $seeder->report['reused_categories']);
        $this->assertContains(self::SLUG, $seeder->report['filled']);
        $this->assertNotContains(self::SLUG, $seeder->report['created_categories']);
        $category->refresh();
        $this->assertTrue($category->is_active);
        $this->assertSame($before, $category->only(['name', 'slug', 'description', 'is_active', 'research_area', 'meta_title', 'meta_description']));
        $this->assertSame($updated, $category->updated_at?->toJSON());
        $this->assertSame(0, $category->aliases()->count());
        $post = EducationPost::query()->where('product_category_id', $category->id)->firstOrFail();
        $this->assertSame(self::SLUG, $post->slug);
        $this->assertSame(self::H1, $post->seo_h1);
        $this->assertSame(self::SEO_TITLE, $post->seo_page_title);
        $this->assertNull($post->cas_registry_number);
        $this->assertSame($ghk->id, Product::query()->whereIn('id', $listingIds)->pluck('product_category_id')->unique()->sole());
        $this->assertNull(Product::query()->findOrFail(4249)->product_category_id);
        $this->assertSame(0, Product::query()->where('product_category_id', $category->id)->count());
        $this->assertSame(
            collect($products)->pluck('product_category_id', 'id')->all(),
            collect($this->productRows())->pluck('product_category_id', 'id')->all()
        );

        $stamp = $post->updated_at?->toJSON();
        $categoryStamp = $category->updated_at?->toJSON();
        $this->travel(5)->seconds();
        $again = new EncyclopediaCategoryCreateSeeder;
        $again->run();

        $this->assertContains(self::SLUG, $again->report['skipped_already_filled']);
        $this->assertNotContains(self::SLUG, $again->report['filled']);
        $this->assertTrue($category->fresh()->is_active);
        $this->assertSame($stamp, $post->fresh()->updated_at?->toJSON());
        $this->assertSame($categoryStamp, $category->fresh()->updated_at?->toJSON());
        $this->assertSame('Catalog blurb that must stay.', $category->fresh()->description);
        $this->assertNull(Product::query()->findOrFail(4249)->product_category_id);
        $this->assertSame($others, $this->otherPosts());
    }

    private function assertBlendEntry(): void
    {
        $this->assertSame(1, ProductCategory::query()->whereRaw('LOWER(slug) = ?', [self::SLUG])->count());
        $category = ProductCategory::query()->where('slug', self::SLUG)->firstOrFail();
        $this->assertSame(self::H1, $category->name);
        $this->assertFalse($category->is_active);
        $this->assertSame(0, $category->aliases()->count());
        $posts = EducationPost::query()->where('product_category_id', $category->id)->get();
        $this->assertCount(1, $posts);
        $post = $posts->first();
        $this->assertSame(self::SLUG, $post->slug);
        $this->assertSame(self::H1, $post->title);
        $this->assertSame(self::H1, $post->seo_h1);
        $this->assertSame(self::SUBTITLE, $post->peptide_full_name);
        $this->assertSame(self::SEO_TITLE, $post->seo_page_title);
        $this->assertSame(self::SEO_DESCRIPTION, $post->seo_description);
        $this->assertSame('published', $post->status);
        $this->assertTrue($post->show_in_encyclopedia);
        $this->assertNull($post->read_time);
        $this->assertNull($post->seo_og_image);
        $this->assertNull($post->amino_acid_sequence);
        $this->assertNull($post->cas_registry_number);
        $this->assertNull($post->molecular_formula);
        $this->assertNull($post->molecular_weight);
        $this->assertSame(self::HALF_LIFE, $post->half_life);
        $this->assertCount(6, $post->faqs);
        $this->assertSame(0, Product::query()->where('product_category_id', $category->id)->count());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function otherPosts(): array
    {
        return EducationPost::query()
            ->whereRaw('LOWER(slug) != ?', [self::SLUG])
            ->orderBy('id')
            ->get()
            ->map(fn (EducationPost $post) => $post->getAttributes())
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function otherCategories(): array
    {
        return ProductCategory::query()
            ->whereRaw('LOWER(slug) != ?', [self::SLUG])
            ->orderBy('id')
            ->get()
            ->map(fn (ProductCategory $category) => $category->getAttributes())
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function productRows(): array
    {
        return Product::query()
            ->orderBy('id')
            ->get()
            ->map(fn (Product $product) => $product->getAttributes())
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function aliasRows(): array
    {
        return CategoryAlias::query()
            ->orderBy('id')
            ->get()
            ->map(fn (CategoryAlias $alias) => $alias->getAttributes())
            ->all();
    }

    private function forgetBlend(): void
    {
        $ids = ProductCategory::query()->whereRaw('LOWER(slug) = ?', [self::SLUG])->pluck('id');
        EducationPost::query()->where(function ($query) use ($ids) {
            $query->whereIn('product_category_id', $ids)
                ->orWhereRaw('LOWER(slug) = ?', [self::SLUG]);
        })->delete();
        ProductCategory::query()->whereIn('id', $ids)->delete();
    }

    private function migrateUp(): void
    {
        $migration = require database_path('migrations/2026_11_30_160000_create_ghk_cu_kpv_encyclopedia_entry.php');
        $migration->up();
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    private function jsonFaqs(string $meta): array
    {
        $this->assertSame(1, preg_match('/```json\s*(\{.*\})\s*```/s', $meta, $match));
        $decoded = json_decode($match[1], true);
        $this->assertIsArray($decoded);
        $faqs = [];
        foreach ($decoded['mainEntity'] as $entity) {
            $faqs[] = [
                'question' => $entity['name'],
                'answer' => $entity['acceptedAnswer']['text'],
            ];
        }

        return $faqs;
    }

    private function assertSlugAbsentFromApplicationCode(): void
    {
        $roots = [app_path(), resource_path(), base_path('routes'), base_path('config')];
        $extensions = ['php', 'vue', 'js', 'ts', 'json', 'css'];
        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if (! $file->isFile() || str_contains($file->getPathname(), 'node_modules')) {
                    continue;
                }
                if (! in_array(strtolower($file->getExtension()), $extensions, true)) {
                    continue;
                }
                $this->assertStringNotContainsString(
                    self::SLUG,
                    (string) file_get_contents($file->getPathname()),
                    $file->getPathname()
                );
            }
        }
    }
}
