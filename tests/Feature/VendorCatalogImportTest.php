<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\VendorsController;
use App\Jobs\RunJsonLdIngestJob;
use App\Jobs\RunPageScraperJob;
use App\Jobs\RunPythonScraperJob;
use App\Models\Brand;
use App\Models\CategoryAlias;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ScrapingConfig;
use App\Models\VendorSetting;
use App\Services\IngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Capital Precision Labs listed 3 of the 242 products in their sitemap
 * (24 Nov 2026): "Discover Products" had read their homepage once, and
 * the daily page scrape only refreshes products we already list. The
 * JSON-LD importer now reads sitemaps, and products named after their URL
 * take the vendor's own name.
 */
class VendorCatalogImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    public function test_a_sitemap_lists_the_whole_catalog(): void
    {
        $config = $this->jsonLdConfig('https://shop.example.com/sitemap.xml');
        Http::fake([
            'shop.example.com/sitemap.xml' => Http::response($this->sitemap([
                'https://shop.example.com/',
                'https://shop.example.com/shop',
                'https://shop.example.com/products/bpc-157-10mg',
                'https://shop.example.com/products/bpc-tb4-5-5',
                'https://shop.example.com/research/bpc-157-peptide-research',
            ])),
            'shop.example.com/products/bpc-157-10mg' => Http::response($this->productPage('BPC-157 10mg', 32, 244)),
            'shop.example.com/products/bpc-tb4-5-5' => Http::response($this->productPage('BPC-157 + TB-500 Blend 5mg + 5mg', 58, 443)),
            '*' => Http::response('', 404),
        ]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        // The sitemap and the two product pages; not the other pages.
        Http::assertSentCount(3);

        $single = Product::where('product_url', 'https://shop.example.com/products/bpc-157-10mg')->firstOrFail();
        $this->assertSame('BPC-157 10mg', $single->name);
        $this->assertEquals(32, (float) $single->price); // the single vial, not the kit of 10
        $this->assertSame('10mg', $single->size_mg);

        $blend = Product::where('product_url', 'https://shop.example.com/products/bpc-tb4-5-5')->firstOrFail();
        $this->assertSame('5mg/5mg', $blend->size_mg);

        $this->assertNull($config->fresh()->last_error);
    }

    public function test_a_store_root_reads_its_sitemap_index(): void
    {
        $config = $this->jsonLdConfig('https://shop.example.com');
        Http::fake([
            'shop.example.com/sitemap.xml' => Http::response(
                '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
                .'<sitemap><loc>https://shop.example.com/sitemap_pages_1.xml</loc></sitemap>'
                .'<sitemap><loc>https://shop.example.com/sitemap_products_1.xml</loc></sitemap>'
                .'</sitemapindex>'
            ),
            'shop.example.com/sitemap_products_1.xml' => Http::response($this->sitemap([
                'https://shop.example.com/products/semaglutide-10mg',
            ])),
            'shop.example.com/products/semaglutide-10mg' => Http::response($this->productPage('Semaglutide 10mg', 33, 255)),
            '*' => Http::response('', 404),
        ]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        // The index, the product sitemap and the product page.
        Http::assertSentCount(3);
        $this->assertDatabaseHas('products', ['name' => 'Semaglutide 10mg', 'brand_id' => $config->vendor_id]);
    }

    public function test_a_store_root_without_a_sitemap_reads_the_links_on_the_page(): void
    {
        $config = $this->jsonLdConfig('https://shop.example.com/');
        Http::fake([
            'shop.example.com/sitemap.xml' => Http::response('', 404),
            'shop.example.com/products/tb-500-10mg' => Http::response($this->productPage('TB-500 10mg', 40, 300)),
            'shop.example.com/' => Http::response('<a href="/products/tb-500-10mg">TB-500</a>'),
            '*' => Http::response('', 404),
        ]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $this->assertDatabaseHas('products', ['name' => 'TB-500 10mg', 'brand_id' => $config->vendor_id]);
    }

    public function test_a_rate_limited_product_page_stops_the_run(): void
    {
        $config = $this->jsonLdConfig('https://shop.example.com/sitemap.xml');
        Http::fake([
            'shop.example.com/sitemap.xml' => Http::response($this->sitemap([
                'https://shop.example.com/products/a-10mg',
                'https://shop.example.com/products/b-10mg',
                'https://shop.example.com/products/c-10mg',
            ])),
            'shop.example.com/products/*' => Http::response('', 429),
            '*' => Http::response('', 404),
        ]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        // The sitemap and the first product page, not one call per product.
        Http::assertSentCount(2);
        $fresh = $config->fresh();
        $this->assertStringContainsString('Rate limited (429)', $fresh->last_error);
        $this->assertTrue($fresh->next_run_at->greaterThan(now()->addHours(5)));
    }

    public function test_the_size_comes_from_the_end_of_the_name(): void
    {
        $this->assertSame('10mg', RunJsonLdIngestJob::sizeFromName('Semaglutide 10mg'));
        $this->assertSame('10mg', RunJsonLdIngestJob::sizeFromName('Retatrutide 10 mg'));
        $this->assertSame('0.1mg', RunJsonLdIngestJob::sizeFromName('IGF-1 LR3 0.1mg'));
        $this->assertSame('500mg', RunJsonLdIngestJob::sizeFromName('NAD+ 500mg'));
        $this->assertSame('5mg/5mg', RunJsonLdIngestJob::sizeFromName('BPC-157 + TB-500 Blend 5mg + 5mg'));
        $this->assertSame('6mg/3mg/3mg', RunJsonLdIngestJob::sizeFromName('Tesa + Ipa + CJC Blend 6mg + 3mg + 3mg'));
        // Bench Grade: a blend's ratio, then the first compound's size.
        $this->assertSame('5mg/5mg', RunJsonLdIngestJob::sizeFromName('BPC-157 / TB-500 5/5 5mg'));
        $this->assertSame('10mg/10mg', RunJsonLdIngestJob::sizeFromName('BPC-157 / TB-500 10/10 10mg'));
        $this->assertSame('10mg', RunJsonLdIngestJob::sizeFromName('GLP-2 T 10mg'));
        $this->assertNull(RunJsonLdIngestJob::sizeFromName('BPC-157 / TB-500 5/5'));
        $this->assertNull(RunJsonLdIngestJob::sizeFromName('GHK-Cu Face Serum 1.5%'));
        $this->assertNull(RunJsonLdIngestJob::sizeFromName('BPC-157 10mg x 10'));
        $this->assertNull(RunJsonLdIngestJob::sizeFromName(null));
    }

    public function test_a_product_named_after_its_url_takes_the_vendors_name_and_compound(): void
    {
        $semaglutide = ProductCategory::firstOrCreate(['slug' => 'semaglutide'], ['name' => 'Semaglutide', 'is_active' => true]);
        CategoryAlias::updateOrCreate(['keyword' => 'semaglutide'], ['product_category_id' => $semaglutide->id]);
        $uncategorized = ProductCategory::firstOrCreate(['slug' => 'uncategorized'], ['name' => 'Uncategorized', 'is_active' => false]);

        $config = $this->jsonLdConfig('https://shop.example.com/sitemap.xml');
        // What "Discover Products" made from a homepage link.
        $product = Product::create([
            'name' => 'Cp1 Sg 10mg',
            'slug' => 'cp1-sg-10mg-acme-peptides',
            'brand_id' => $config->vendor_id,
            'product_category_id' => $uncategorized->id,
            'price' => 0,
            'product_url' => 'https://shop.example.com/products/cp1-sg-10mg',
            'status' => 'active',
            'hidden' => true,
            'auto_scraped' => true,
        ]);

        $this->stage($config, 'cp1-sg-10mg', 'Semaglutide 10mg', 33);

        $product->refresh();
        $this->assertSame('Semaglutide 10mg', $product->name);
        $this->assertEquals($semaglutide->id, $product->product_category_id);
        $this->assertFalse((bool) $product->hidden);
        $this->assertSame('10mg', $product->size_mg);
        $this->assertEquals(33, (float) $product->price);
    }

    public function test_a_name_a_person_chose_is_kept(): void
    {
        $config = $this->jsonLdConfig('https://shop.example.com/sitemap.xml');
        $product = Product::create([
            'name' => 'Semaglutide (10mg vial)',
            'slug' => 'semaglutide-10mg-vial-acme-peptides',
            'brand_id' => $config->vendor_id,
            'size_mg' => '10mg',
            'price' => 30,
            'product_url' => 'https://shop.example.com/products/cp1-sg-10mg',
            'status' => 'active',
            'hidden' => false,
        ]);

        $this->stage($config, 'cp1-sg-10mg', 'Semaglutide 10mg', 33);

        $product->refresh();
        $this->assertSame('Semaglutide (10mg vial)', $product->name);
        $this->assertEquals(33, (float) $product->price);
    }

    public function test_the_scheduler_runs_each_config_on_its_importer(): void
    {
        Queue::fake();
        $due = ['next_run_at' => now()->subMinute()];
        $jsonLd = $this->config('json-ld-vendor', ['type' => ScrapingConfig::TYPE_JSON_LD] + $due);
        $css = $this->config('css-vendor', [
            'type' => ScrapingConfig::TYPE_CSS_SCRAPE,
            'selectors' => ['product_container' => '.card', 'name' => 'h1', 'price' => '.price', 'image' => 'img', 'link' => 'a'],
        ] + $due);

        Artisan::call('scraping:run-scheduled');

        Queue::assertPushed(RunJsonLdIngestJob::class, fn ($job) => $job->config->id === $jsonLd->id);
        Queue::assertPushed(RunPythonScraperJob::class, fn ($job) => $job->config->id === $css->id);
        Queue::assertPushed(RunJsonLdIngestJob::class, 1);
        Queue::assertPushed(RunPythonScraperJob::class, 1);
    }

    public function test_saving_the_vendor_form_keeps_a_json_ld_import(): void
    {
        $config = $this->jsonLdConfig('https://shop.example.com/sitemap.xml');
        $brand = Brand::findOrFail($config->vendor_id);
        $settings = new VendorSetting(['api_platform' => 'page_scrape', 'shop_url' => 'https://shop.example.com']);

        $sync = new \ReflectionMethod(VendorsController::class, 'syncScrapingConfig');
        $sync->invoke(app(VendorsController::class), $brand, $settings);

        $fresh = $config->fresh();
        $this->assertSame(ScrapingConfig::TYPE_JSON_LD, $fresh->type);
        $this->assertSame('https://shop.example.com/sitemap.xml', $fresh->products_url);
        $this->assertSame(1, ScrapingConfig::where('vendor_id', $brand->id)->count());
    }

    public function test_the_page_scraper_stops_when_the_store_refuses(): void
    {
        $config = $this->config('page-vendor', ['type' => ScrapingConfig::TYPE_PAGE_SCRAPE]);
        foreach (['a-10mg', 'b-10mg'] as $slug) {
            Product::create([
                'name' => 'Product '.$slug,
                'slug' => $slug.'-page-vendor',
                'brand_id' => $config->vendor_id,
                'price' => 10,
                'product_url' => 'https://shop.example.com/products/'.$slug,
                'status' => 'active',
            ]);
        }
        Http::fake([
            'shop.example.com/products/*' => Http::response('', 403),
            '*' => Http::response('', 404),
        ]);

        (new RunPageScraperJob($config))->handle(app(IngestionService::class));

        Http::assertSentCount(1);
        $fresh = $config->fresh();
        $this->assertStringContainsString('Refused (403)', $fresh->last_error);
        $this->assertTrue($fresh->next_run_at->greaterThan(now()->addHours(23)));
    }

    public function test_the_page_scraper_skips_a_page_two_sizes_share(): void
    {
        $config = $this->config('shared-page-vendor', ['type' => ScrapingConfig::TYPE_PAGE_SCRAPE]);
        $make = fn (string $name, string $url) => Product::create([
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name).'-shared-page-vendor',
            'brand_id' => $config->vendor_id,
            'price' => 10,
            'product_url' => $url,
            'status' => 'active',
        ]);
        $small = $make('BPC-157 5mg', 'https://shop.example.com/products/bpc-157');
        $large = $make('BPC-157 10mg', 'https://shop.example.com/products/bpc-157');
        $own = $make('TB-500 10mg', 'https://shop.example.com/products/tb-500-10mg');
        Http::fake([
            'shop.example.com/products/*' => Http::response(
                '<script type="application/ld+json">{"@type":"Product","name":"Page product",'
                .'"image":"https://shop.example.com/img/p.jpg","offers":{"@type":"Offer","price":"55.00"}}</script>'
            ),
            '*' => Http::response('', 404),
        ]);

        (new RunPageScraperJob($config))->handle(app(IngestionService::class));

        Http::assertNotSent(fn ($request) => $request->url() === 'https://shop.example.com/products/bpc-157');
        $this->assertEquals(10.0, (float) $small->fresh()->price);
        $this->assertEquals(10.0, (float) $large->fresh()->price);
        $this->assertEquals(55.0, (float) $own->fresh()->price);
        $this->assertStringContainsString('2 skipped', $config->fresh()->last_error);
    }

    public function test_the_migration_moves_capital_precision_labs_to_its_sitemap(): void
    {
        $brand = Brand::create(['name' => 'Capital Precision Labs', 'slug' => 'capital-precision-labs', 'is_active' => true]);
        $base = [
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'type' => ScrapingConfig::TYPE_PAGE_SCRAPE,
            'products_url' => 'https://capitalprecisionlabs.com',
            'store_url' => 'https://capitalprecisionlabs.com',
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => true,
            'next_run_at' => now()->addHours(5),
        ];
        $old = ScrapingConfig::create($base);
        $second = ScrapingConfig::create($base);

        $migration = require database_path('migrations/2026_11_24_100000_capital_precision_labs_sitemap_import.php');
        $migration->up();

        $fresh = $old->fresh();
        $this->assertSame(ScrapingConfig::TYPE_JSON_LD, $fresh->type);
        $this->assertSame('https://capitalprecisionlabs.com/sitemap.xml', $fresh->products_url);
        $this->assertSame(400, $fresh->selectors['max_products']);
        $this->assertSame('AUD', $fresh->auth_credentials['currency_code']);
        $this->assertTrue($fresh->enabled);
        $this->assertTrue($fresh->auto_promote);
        $this->assertFalse($fresh->next_run_at->isFuture());
        $this->assertFalse($second->fresh()->enabled);

        $migration->down();

        $this->assertSame(ScrapingConfig::TYPE_PAGE_SCRAPE, $old->fresh()->type);
        $this->assertSame('https://capitalprecisionlabs.com', $old->fresh()->products_url);
        $this->assertTrue($second->fresh()->enabled);
    }

    public function test_the_compound_migration_files_capital_precision_products(): void
    {
        $brand = Brand::create(['name' => 'Capital Precision Labs', 'slug' => 'capital-precision-labs', 'is_active' => true]);
        $category = function (string $slug, string $name, bool $active = true): ProductCategory {
            $row = ProductCategory::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_active' => $active]);
            $row->update(['is_active' => $active]);

            return $row;
        };
        $semaglutide = $category('semaglutide', 'Semaglutide');
        $semax = $category('semax', 'Semax');
        $tb500 = $category('tb-500', 'TB-500');
        $klow = $category('klow-blend-ghk-cu-bpc-157-tb-500-kpv', 'KLOW');
        $uncategorized = $category('uncategorized', 'Uncategorized', false);
        $product = fn (string $name, ?int $categoryId, bool $hidden = false) => Product::create([
            'name' => $name,
            'slug' => strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $name)).'-cpl',
            'brand_id' => $brand->id,
            'product_category_id' => $categoryId,
            'price' => 30,
            'status' => 'active',
            'hidden' => $hidden,
        ]);
        $semaxRow = $product('Semax 10mg', $semaglutide->id);
        $semaglutideRow = $product('Semaglutide 10mg', $semaglutide->id);
        $fragment = $product('TB-500 Fragment 10mg', $tb500->id);
        $klowHidden = $product('KLOW Blend 80mg', $uncategorized->id, true);
        $noPage = $product('Liraglutide 10mg', null);
        $aliasBefore = CategoryAlias::where('keyword', 'semax')->value('product_category_id');

        $migration = require database_path('migrations/2026_11_24_120000_capital_precision_labs_compounds.php');
        $migration->up();

        $this->assertEquals($semax->id, $semaxRow->fresh()->product_category_id);
        $this->assertEquals($semaglutide->id, $semaglutideRow->fresh()->product_category_id);
        $this->assertNull($fragment->fresh()->product_category_id);
        $this->assertEquals($klow->id, $klowHidden->fresh()->product_category_id);
        $this->assertFalse((bool) $klowHidden->fresh()->hidden);
        $this->assertNull($noPage->fresh()->product_category_id);
        $this->assertEquals($semax->id, CategoryAlias::where('keyword', 'semax')->value('product_category_id'));

        $migration->down();

        $this->assertEquals($semaglutide->id, $semaxRow->fresh()->product_category_id);
        $this->assertEquals($tb500->id, $fragment->fresh()->product_category_id);
        $this->assertEquals($uncategorized->id, $klowHidden->fresh()->product_category_id);
        $this->assertTrue((bool) $klowHidden->fresh()->hidden);
        $this->assertEquals($aliasBefore, CategoryAlias::where('keyword', 'semax')->value('product_category_id'));
    }

    public function test_the_cardiogen_migration_files_only_an_unfiled_row(): void
    {
        $brand = Brand::create(['name' => 'Capital Precision Labs', 'slug' => 'capital-precision-labs', 'is_active' => true]);
        $cardiogen = ProductCategory::firstOrCreate(['slug' => 'cardiogen'], ['name' => 'Cardiogen', 'is_active' => true]);
        $cardiogen->update(['is_active' => true]);
        $row = Product::create([
            'name' => 'Cardiogen 20mg',
            'slug' => 'cardiogen-20mg-cpl',
            'brand_id' => $brand->id,
            'price' => 40,
            'status' => 'active',
        ]);

        $migration = require database_path('migrations/2026_11_24_130000_capital_precision_labs_cardiogen.php');
        $migration->up();
        $this->assertEquals($cardiogen->id, $row->fresh()->product_category_id);

        $migration->down();
        $this->assertNull($row->fresh()->product_category_id);
    }

    public function test_the_compound_migration_files_jupiter_and_summit_products(): void
    {
        $jupiter = Brand::create(['name' => 'Jupiter Peptides', 'slug' => 'jupiter-peptides', 'is_active' => true]);
        $summit = Brand::create(['name' => 'Summit Research', 'slug' => 'summit-research', 'is_active' => true]);
        $other = Brand::create(['name' => 'Other Vendor', 'slug' => 'other-vendor-jss', 'is_active' => true]);
        $category = function (string $slug, string $name): ProductCategory {
            $row = ProductCategory::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_active' => true]);
            $row->update(['is_active' => true]);

            return $row;
        };
        $bpc = $category('bpc-157', 'BPC-157');
        $blend = $category('bpc-157-tb-500', 'BPC-157 / TB-500 Blend');
        $ipamorelin = $category('ipamorelin', 'Ipamorelin');
        $cjcIpa = $category('cjc-1295-ipamorelin', 'CJC-1295 / Ipamorelin Blend');
        $cerebrolysin = $category('cerebrolysin', 'Cerebrolysin');
        $product = fn (Brand $brand, string $name, ?int $categoryId) => Product::create([
            'name' => $name,
            'slug' => strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $name)).'-'.$brand->slug,
            'brand_id' => $brand->id,
            'product_category_id' => $categoryId,
            'price' => 50,
            'status' => 'active',
        ]);
        $jupiterBlend = $product($jupiter, 'BPC-157 + TB-500 · 20 mg total - 10-Pack', $bpc->id);
        $jupiterBpc = $product($jupiter, 'BPC-157 · 10 mg - Single', $bpc->id);
        $unfiled = $product($jupiter, 'Cerebrolysin · 60 mg - Single 60mg', null);
        $summitBlend = $product($summit, 'CJC/Ipa 10mg', $ipamorelin->id);
        $otherBlend = $product($other, 'BPC-157 + TB-500 Wolverine 10mg', $bpc->id);
        $aliasBefore = CategoryAlias::where('keyword', 'bpc-157 + tb-500')->value('product_category_id');

        $migration = require database_path('migrations/2026_12_04_160000_jupiter_summit_compounds.php');
        $migration->up();

        $this->assertEquals($blend->id, $jupiterBlend->fresh()->product_category_id);
        $this->assertEquals($bpc->id, $jupiterBpc->fresh()->product_category_id);
        $this->assertEquals($cerebrolysin->id, $unfiled->fresh()->product_category_id);
        $this->assertEquals($cjcIpa->id, $summitBlend->fresh()->product_category_id);
        $this->assertEquals($bpc->id, $otherBlend->fresh()->product_category_id, 'other vendors are left alone');
        $this->assertEquals($blend->id, CategoryAlias::where('keyword', 'bpc-157 + tb-500')->value('product_category_id'));

        $migration->down();

        $this->assertEquals($bpc->id, $jupiterBlend->fresh()->product_category_id);
        $this->assertNull($unfiled->fresh()->product_category_id);
        $this->assertEquals($ipamorelin->id, $summitBlend->fresh()->product_category_id);
        $this->assertEquals($aliasBefore, CategoryAlias::where('keyword', 'bpc-157 + tb-500')->value('product_category_id'));
    }

    public function test_the_migration_moves_bench_grade_to_its_sitemap(): void
    {
        $brand = Brand::create(['name' => 'Bench Grade Peptides', 'slug' => 'bench-grade-peptides', 'is_active' => true]);
        $base = [
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'type' => ScrapingConfig::TYPE_PAGE_SCRAPE,
            'products_url' => 'https://www.benchgradepeptides.com/',
            'store_url' => 'https://www.benchgradepeptides.com/',
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => true,
            'next_run_at' => now()->addHours(5),
        ];
        $old = ScrapingConfig::create($base);
        $second = ScrapingConfig::create($base);
        $tirzepatide = ProductCategory::firstOrCreate(['slug' => 'tirzepatide'], ['name' => 'Tirzepatide', 'is_active' => true]);
        $tirzepatide->update(['is_active' => true]);
        $blend = ProductCategory::firstOrCreate(['slug' => 'bpc-157-tb-500'], ['name' => 'BPC-157 / TB-500 Blend', 'is_active' => true]);
        $blend->update(['is_active' => true]);
        $aliasBefore = CategoryAlias::where('keyword', 'glp-2 t')->value('product_category_id');

        $migration = require database_path('migrations/2026_12_11_100000_bench_grade_catalog_import.php');
        $migration->up();

        $fresh = $old->fresh();
        $this->assertSame(ScrapingConfig::TYPE_JSON_LD, $fresh->type);
        $this->assertSame('https://www.benchgradepeptides.com/sitemap.xml', $fresh->products_url);
        $this->assertSame('USD', $fresh->auth_credentials['currency_code']);
        $this->assertTrue($fresh->enabled);
        $this->assertTrue($fresh->auto_promote);
        $this->assertFalse($fresh->next_run_at->isFuture());
        $this->assertFalse($second->fresh()->enabled);

        // Product pages only: not the category pages or the stacks.
        $pattern = $fresh->selectors['url_pattern'];
        $this->assertSame(1, preg_match($pattern, '/catalogue/tissue-repair/bpc-157'));
        $this->assertSame(1, preg_match($pattern, '/catalogue/incretin-receptor-agonists/glp2t'));
        $this->assertSame(0, preg_match($pattern, '/catalogue/cognitive'));
        $this->assertSame(0, preg_match($pattern, '/catalogue/stacks/vitality-stack'));
        $this->assertSame(0, preg_match($pattern, '/journal/bpc-157-research'));

        $this->assertEquals($tirzepatide->id, CategoryAlias::where('keyword', 'glp-2 t')->value('product_category_id'));
        $this->assertEquals($blend->id, CategoryAlias::where('keyword', 'bpc-157 / tb-500')->value('product_category_id'));

        $migration->down();

        $this->assertSame(ScrapingConfig::TYPE_PAGE_SCRAPE, $old->fresh()->type);
        $this->assertSame('https://www.benchgradepeptides.com/', $old->fresh()->products_url);
        $this->assertTrue($second->fresh()->enabled);
        $this->assertEquals($aliasBefore, CategoryAlias::where('keyword', 'glp-2 t')->value('product_category_id'));
    }

    public function test_vendor_page_paging_has_a_unique_tiebreaker(): void
    {
        $brand = Brand::create(['name' => 'Tied Prices', 'slug' => 'tied-prices', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $brand->id, 'approval_status' => 'approved', 'status' => 1]);
        foreach (range(1, 30) as $i) {
            Product::create([
                'name' => 'Bioregulator '.$i.' 20mg',
                'slug' => 'bioregulator-'.$i.'-tied',
                'brand_id' => $brand->id,
                'price' => 45,
                'status' => 'active',
            ]);
        }

        DB::enableQueryLog();
        $seen = [];
        foreach ([1, 2, 3] as $page) {
            $props = $this->get('/brand/tied-prices?page='.$page)->assertOk()->viewData('page')['props'];
            foreach ($props['products']['data'] as $row) {
                $seen[] = $row['id'];
            }
        }
        $listing = collect(DB::getQueryLog())->pluck('query')
            ->first(fn (string $sql) => str_contains($sql, 'from "products"') && str_contains($sql, 'limit 12'));

        // Equal prices and no reviews tie on every sort key; MySQL may
        // order ties differently per page query unless a unique key ends it.
        $this->assertNotNull($listing);
        $this->assertMatchesRegularExpression('/order by .*"products"\."id" asc limit 12/i', $listing);
        $this->assertCount(30, $seen);
        $this->assertCount(30, array_unique($seen));
    }

    private function stage(ScrapingConfig $config, string $slug, string $name, float $price): void
    {
        $url = 'https://shop.example.com/products/'.$slug;
        app(IngestionService::class)->upsertStaged($config, [
            'external_id' => $url,
            'source_url' => $url,
            'name' => $name,
            'price' => $price,
            'dosage' => RunJsonLdIngestJob::sizeFromName($name),
        ]);
    }

    private function jsonLdConfig(string $productsUrl): ScrapingConfig
    {
        return $this->config('acme-peptides', [
            'type' => ScrapingConfig::TYPE_JSON_LD,
            'products_url' => $productsUrl,
            'auth_credentials' => ['currency_code' => 'AUD'],
        ]);
    }

    private function config(string $brandSlug, array $overrides): ScrapingConfig
    {
        $brand = Brand::create(['name' => ucwords(str_replace('-', ' ', $brandSlug)), 'slug' => $brandSlug, 'is_active' => true]);

        return ScrapingConfig::create(array_merge([
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'products_url' => 'https://shop.example.com',
            'store_url' => 'https://shop.example.com',
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => true,
            'next_run_at' => now()->addDay(),
        ], $overrides));
    }

    private function sitemap(array $urls): string
    {
        $entries = array_map(fn (string $url) => '<url><loc>'.$url.'</loc></url>', $urls);

        return '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.implode('', $entries).'</urlset>';
    }

    private function productPage(string $name, float $single, float $kit): string
    {
        $offer = fn (string $label, float $price) => [
            '@type' => 'Offer',
            'name' => $label,
            'price' => $price,
            'priceCurrency' => 'AUD',
            'availability' => 'https://schema.org/InStock',
        ];
        $product = json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $name,
            'image' => 'https://shop.example.com/img.png',
            'offers' => [$offer('Single vial', $single), $offer('Kit of 10 vials', $kit)],
        ]);

        return '<html><head>'
            .'<script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization","name":"Shop"}</script>'
            .'<script type="application/ld+json">'.$product.'</script>'
            .'</head><body><h1>'.$name.'</h1></body></html>';
    }
}
