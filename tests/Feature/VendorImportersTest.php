<?php

namespace Tests\Feature;

use App\Jobs\RunJsonFeedIngestJob;
use App\Jobs\RunJsonLdIngestJob;
use App\Jobs\RunWooStoreIngestJob;
use App\Models\Brand;
use App\Models\CategoryAlias;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ScrapedProduct;
use App\Models\ScrapingConfig;
use App\Models\User;
use App\Models\VendorSetting;
use App\Services\Catalog\ProductListReader;
use App\Services\IngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Importers for vendors that declined API keys (25 Nov 2026): the JSON-LD
 * importer's per-size offers, several products per page, URL sizes and
 * WooCommerce price specs; the WooCommerce Store API importer; and feed
 * rows whose URLs are not /product/ paths. Also the JSON-LD importer's
 * ProductGroup variants and packs (Jupiter Peptides, 4 Dec 2026), and a
 * private JSON feed whose key must never be stored (Peptix USA, 5 Dec 2026).
 * And a list with a row for each size and one link for the product, whose
 * sizes shared one listing (Blank Peptides and Pioneer, 22 Dec 2026).
 */
class VendorImportersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    public function test_offers_named_by_size_become_one_listing_each(): void
    {
        // V8 Peptides: the product name has no size; each offer is a size.
        $config = $this->config('v8-test', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'USD');
        $this->fakeSite(['https://shop.example.com/products/bpc-157' => [[
            '@type' => 'Product',
            'name' => 'BPC-157',
            'sku' => 'bpc-157',
            'offers' => [
                ['@type' => 'Offer', 'name' => '5 mg', 'sku' => 'V8-BPC-5', 'price' => '49.00', 'priceCurrency' => 'USD', 'url' => 'https://shop.example.com/products/bpc-157'],
                ['@type' => 'Offer', 'name' => '10 mg', 'sku' => 'V8-BPC-10', 'price' => '69.00', 'priceCurrency' => 'USD', 'url' => 'https://shop.example.com/products/bpc-157'],
            ],
        ]]]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $five = Product::where('brand_id', $config->vendor_id)->where('name', 'BPC-157 5 mg')->firstOrFail();
        $ten = Product::where('brand_id', $config->vendor_id)->where('name', 'BPC-157 10 mg')->firstOrFail();
        $this->assertSame('5mg', $five->size_mg);
        $this->assertEquals(69, (float) $ten->price);
        $this->assertSame('https://shop.example.com/products/bpc-157#5-mg', $five->product_url);
        $this->assertSame('https://shop.example.com/products/bpc-157#10-mg', $ten->product_url);
    }

    public function test_offers_that_repeat_the_product_name_are_not_doubled(): void
    {
        // Bench Grade Peptides (11 Dec 2026): each offer is the product name
        // and its size, on its own ?sku= link; product pages sit at
        // /catalogue/{category}/{product}.
        $config = $this->config('bench-test', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'USD',
            ['url_pattern' => '~^/catalogue/(?!stacks/)[^/]+/[^/]+/?$~i']);
        $offer = fn (string $page, string $name, string $sku, string $price) => [
            '@type' => 'Offer',
            'name' => $name,
            'sku' => $sku,
            'price' => $price,
            'priceCurrency' => 'USD',
            'availability' => 'https://schema.org/InStock',
            'url' => $page.'?sku='.$sku,
        ];
        $glp = 'https://shop.example.com/catalogue/incretin-receptor-agonists/glp2t';
        $bpc = 'https://shop.example.com/catalogue/tissue-repair/bpc-157';
        $klow = 'https://shop.example.com/catalogue/specialty-blends/klow-blend-80mg';
        $blend = 'https://shop.example.com/catalogue/specialty-blends/bpc-tb-5-5mg';
        $stack = 'https://shop.example.com/catalogue/stacks/vitality-stack';
        $klowName = 'KLOW Blend 80mg (GHK-Cu / BPC-157 / TB-500 / KPV)';
        $this->fakeSite([
            $glp => [['@type' => 'Product', 'name' => 'GLP-2 T', 'sku' => 'BG-GLP2T-10', 'offers' => [
                $offer($glp, 'GLP-2 T 10mg', 'BG-GLP2T-10', '73.00'),
                $offer($glp, 'GLP-2 T 20mg', 'BG-GLP2T-20', '114.00'),
            ]]],
            $bpc => [['@type' => 'Product', 'name' => 'BPC-157', 'sku' => 'BG-BPC-10', 'offers' => [
                $offer($bpc, 'BPC-157 10mg', 'BG-BPC-10', '83.00'),
            ]]],
            $klow => [['@type' => 'Product', 'name' => $klowName, 'sku' => 'BG-KLOW-80', 'offers' => [
                $offer($klow, $klowName.' 80mg', 'BG-KLOW-80', '151.00'),
            ]]],
            $blend => [['@type' => 'Product', 'name' => 'BPC-157 / TB-500 5/5', 'sku' => 'BG-BPCTB-55', 'offers' => [
                $offer($blend, 'BPC-157 / TB-500 5/5 5mg', 'BG-BPCTB-55', '104.00'),
            ]]],
            $stack => [],
        ]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $listed = Product::where('brand_id', $config->vendor_id)->get()->keyBy('name');
        $this->assertEqualsCanonicalizing(
            ['GLP-2 T 10mg', 'GLP-2 T 20mg', 'BPC-157 10mg', $klowName, 'BPC-157 / TB-500 5/5 5mg'],
            $listed->keys()->all()
        );
        $this->assertSame('20mg', $listed['GLP-2 T 20mg']->size_mg);
        $this->assertEquals(114, (float) $listed['GLP-2 T 20mg']->price);
        $this->assertSame($glp.'?sku=BG-GLP2T-20', $listed['GLP-2 T 20mg']->product_url);
        $this->assertSame('10mg', $listed['BPC-157 10mg']->size_mg);
        $this->assertSame('80mg', $listed[$klowName]->size_mg);
        $this->assertSame('5mg/5mg', $listed['BPC-157 / TB-500 5/5 5mg']->size_mg);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/stacks/'));
    }

    public function test_a_page_listed_by_size_hides_its_old_page_listing(): void
    {
        $config = $this->config('v8-retire', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'USD');
        $page = 'https://shop.example.com/products/ghk-cu';
        // What an earlier import made for the page itself: no size.
        $old = Product::create([
            'name' => 'GHK-Cu',
            'slug' => 'ghk-cu-v8-retire',
            'brand_id' => $config->vendor_id,
            'price' => 40,
            'product_url' => $page,
            'status' => 'active',
            'hidden' => false,
        ]);
        $this->fakeSite([$page => [[
            '@type' => 'Product',
            'name' => 'GHK-Cu',
            'offers' => [
                ['@type' => 'Offer', 'name' => '50 mg', 'price' => '40.00', 'priceCurrency' => 'USD', 'url' => $page],
                ['@type' => 'Offer', 'name' => '100 mg', 'price' => '65.00', 'priceCurrency' => 'USD', 'url' => $page],
            ],
        ]]]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $this->assertTrue((bool) $old->fresh()->hidden);
        $this->assertSame(2, Product::where('brand_id', $config->vendor_id)->where('hidden', false)->count());
    }

    public function test_an_empty_size_is_filled_but_the_name_is_kept(): void
    {
        $config = $this->config('v8-size', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'USD');
        $page = 'https://shop.example.com/products/bpc-157-research-peptide';
        $old = Product::create([
            'name' => 'BPC-157',
            'slug' => 'bpc-157-v8-size',
            'brand_id' => $config->vendor_id,
            'price' => 60,
            'product_url' => $page,
            'status' => 'active',
        ]);
        $this->fakeSite([$page => [[
            '@type' => 'Product',
            'name' => 'BPC-157',
            'offers' => [['@type' => 'Offer', 'name' => '10 mg', 'price' => '69.00', 'priceCurrency' => 'USD', 'url' => $page]],
        ]]]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $fresh = $old->fresh();
        $this->assertSame('BPC-157', $fresh->name);
        $this->assertSame('10mg', $fresh->size_mg);
        $this->assertEquals(69, (float) $fresh->price);
        $this->assertFalse((bool) $fresh->hidden);
    }

    public function test_every_product_on_a_page_is_listed_with_its_pack(): void
    {
        // Vancouver Island Peptides: one Product per variant on a .html page,
        // each sold as a pack of 10 vials.
        $config = $this->config('vip-test', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'CAD',
            ['url_pattern' => '~\.html$~i']);
        $page = 'https://shop.example.com/bpc-157-canada.html';
        $variant = fn (int $n, string $name, string $price) => [
            '@type' => 'Product',
            '@id' => $page.'#variant-'.$n,
            'name' => $name,
            'sku' => 'VIP-'.$n,
            'url' => $page.'#variant-'.$n,
            'description' => $name.'. Pack: 10 vials. Vancouver, BC lab partner.',
            'offers' => ['@type' => 'Offer', 'price' => $price, 'priceCurrency' => 'CAD', 'availability' => 'https://schema.org/InStock'],
        ];
        $this->fakeSite([$page => [
            $variant(5, 'BPC-157 10 mg', '180.00'),
            $variant(18, 'BPC-157 + TB-500 Combo 10 mg + 10 mg', '330.00'),
        ]]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $single = Product::where('product_url', $page.'#variant-5')->firstOrFail();
        $this->assertSame('BPC-157 10 mg — 10 vials', $single->name);
        $this->assertSame('10mg', $single->size_mg);
        $this->assertSame('Kit', $single->product_type);
        $combo = Product::where('product_url', $page.'#variant-18')->firstOrFail();
        $this->assertSame('10mg/10mg', $combo->size_mg);
        $this->assertEquals(330, (float) $combo->price);
    }

    public function test_a_size_only_in_the_url_is_added_to_the_name(): void
    {
        // Southern Labs: "Adamax" at /product/adamax-5mg.
        $config = $this->config('southern-test', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'NZD');
        $this->fakeSite(['https://shop.example.com/product/adamax-5mg' => [[
            '@type' => 'Product',
            'name' => 'Adamax',
            'url' => 'https://shop.example.com/product/adamax-5mg',
            'offers' => ['@type' => 'Offer', 'price' => '90.00', 'priceCurrency' => 'NZD'],
        ]]]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $product = Product::where('brand_id', $config->vendor_id)->firstOrFail();
        $this->assertSame('Adamax 5mg', $product->name);
        $this->assertSame('5mg', $product->size_mg);
    }

    public function test_a_price_inside_price_specification_is_read(): void
    {
        // WooCommerce's structured data (NextSelf Labs).
        $config = $this->config('woo-ld-test', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'USD');
        $this->fakeSite(['https://shop.example.com/product/tesamorelin-20mg' => [[
            '@type' => 'Product',
            'name' => 'Tesamorelin 20mg',
            'offers' => [[
                '@type' => 'Offer',
                'priceSpecification' => [['@type' => 'UnitPriceSpecification', 'price' => '109.99', 'priceCurrency' => 'USD']],
                'availability' => 'https://schema.org/InStock',
            ]],
        ]]]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $this->assertEquals(109.99, (float) Product::where('brand_id', $config->vendor_id)->value('price'));
    }

    public function test_a_page_priced_in_two_currencies_is_read_in_the_vendors_own(): void
    {
        // Volta Peptides (22 Dec 2026): every product page gives a USD and
        // a CAD offer. The site labels a Canadian vendor's prices CAD, so
        // the CAD price is the one to list. The USD one was listed as CAD.
        $config = $this->config('two-currencies', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'USD');
        VendorSetting::create(['brand_id' => $config->vendor_id, 'location_id' => Location::create(['name' => 'Canada'])->id]);
        $page = 'https://shop.example.com/product/bpc-157-5mg';
        $this->fakeSite([$page => [[
            '@type' => 'Product',
            'name' => 'BPC-157 5mg',
            'offers' => [
                ['@type' => 'Offer', 'price' => '35.00', 'priceCurrency' => 'USD'],
                ['@type' => 'Offer', 'price' => '51.00', 'priceCurrency' => 'CAD'],
            ],
        ]]]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $listed = Product::where('brand_id', $config->vendor_id)->get();
        $this->assertCount(1, $listed);
        $this->assertEquals(51, (float) $listed[0]->price);
    }

    public function test_sizes_are_read_from_names_and_urls(): void
    {
        $this->assertSame('10mg', RunJsonLdIngestJob::sizeFromName('Semaglutide 10 mg/vial'));
        $this->assertSame('1mg', RunJsonLdIngestJob::sizeFromName('ACE-083 1 mg vial'));
        $this->assertSame('5mg', RunJsonLdIngestJob::sizeFromUrl('https://x.example/product/adamax-5mg'));
        $this->assertSame('1000mg', RunJsonLdIngestJob::sizeFromUrl('https://x.example/product/NAD-1000-mg'));
        $this->assertSame('10mg', RunJsonLdIngestJob::sizeFromUrl('https://x.example/product/SS-31-10-mg'));
        $this->assertNull(RunJsonLdIngestJob::sizeFromUrl('https://x.example/product/retatrutide'));
        $this->assertNull(RunJsonLdIngestJob::sizeFromUrl('https://x.example/bpc-157-canada.html'));
        // Jupiter Peptides' names.
        $this->assertSame('1500mg', RunJsonLdIngestJob::sizeFromName('Glutathione · 1,500 mg'));
        $this->assertSame('10000iu', RunJsonLdIngestJob::sizeFromName('HCG · 10,000 IU'));
        $this->assertSame('70mg', RunJsonLdIngestJob::sizeFromName('GLOW · 70 mg total'));
        $this->assertSame('15iu', RunJsonLdIngestJob::sizeFromName('HGH 191AA 10-Pack · 15 IU per vial'));
        $this->assertSame('5mg', RunJsonLdIngestJob::sizeFromName('AOD 9604 · 5 mg and 10 mg - Single 5MG'));
        $this->assertNull(RunJsonLdIngestJob::sizeFromName('BPC-157 · 10 mg - 10-Pack'));
    }

    public function test_packs_are_read_from_names(): void
    {
        $this->assertSame(10, RunJsonLdIngestJob::packCount('BPC-157 · 10 mg - 10-Pack'));
        $this->assertSame(10, RunJsonLdIngestJob::packCount('HGH 191AA 10-Pack · 15 IU per vial'));
        $this->assertSame(5, RunJsonLdIngestJob::packCount('Semax 10mg (Pack of 5)'));
        $this->assertSame(10, RunJsonLdIngestJob::packCount('BPC-157 10 mg — 10 vials'));
        $this->assertSame(0, RunJsonLdIngestJob::packCount('BPC-157 · 10 mg - Single'));
        $this->assertSame(0, RunJsonLdIngestJob::packCount('Kisspeptin-10 · 10 mg - Single'));
    }

    public function test_a_product_group_lists_each_variant_and_a_pack_as_a_kit(): void
    {
        // Jupiter Peptides: a ProductGroup per page; a single vial and a
        // 10-pack of each size, each offer on its own ?variant= URL.
        $config = $this->config('jupiter-test', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'CAD',
            ['url_pattern' => '~^/catalog/item-details/product/[^/]+/?$~i']);
        $page = 'https://shop.example.com/catalog/item-details/product/bpc157-10mg';
        $syringes = 'https://shop.example.com/catalog/item-details/product/syringes';
        $variant = fn (string $option, string $sku, float $price, string $id) => [
            '@type' => 'Product',
            'name' => 'BPC-157 · 10 mg - '.$option,
            'sku' => $sku,
            'offers' => ['@type' => 'Offer', 'price' => $price, 'priceCurrency' => 'CAD', 'availability' => 'https://schema.org/InStock', 'url' => $page.'?variant='.$id],
        ];
        $this->fakeSite([
            $page => [[
                '@type' => 'ProductGroup',
                'name' => 'BPC-157 · 10 mg',
                'url' => $page,
                'description' => 'BPC-157 is a pentadecapeptide.',
                'image' => ['https://shop.example.com/bpc-157.webp'],
                'offers' => ['@type' => 'AggregateOffer', 'lowPrice' => 58.99, 'highPrice' => 464.99, 'priceCurrency' => 'CAD'],
                'hasVariant' => [
                    $variant('Single', 'JP-BPC157-10MG', 58.99, 'a1'),
                    $variant('10-Pack', 'JP-BPC157-10MG-10', 464.99, 'a2'),
                ],
            ]],
            // A box of 100 syringes has no size, so it is not a kit.
            $syringes => [[
                '@type' => 'Product',
                'name' => 'Disposable Syringes — 1mL / 30G / 8mm (100 Pack)',
                'url' => $syringes,
                'offers' => ['@type' => 'Offer', 'price' => 19.99, 'priceCurrency' => 'CAD', 'url' => $syringes],
            ]],
        ]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $single = Product::where('product_url', $page.'?variant=a1')->firstOrFail();
        $this->assertSame('BPC-157 · 10 mg - Single', $single->name);
        $this->assertSame('10mg', $single->size_mg);
        $this->assertEquals(58.99, (float) $single->price);
        $this->assertNull($single->product_type);
        $pack = Product::where('product_url', $page.'?variant=a2')->firstOrFail();
        $this->assertSame('BPC-157 · 10 mg - 10-Pack', $pack->name);
        $this->assertSame('10mg', $pack->size_mg);
        $this->assertEquals(464.99, (float) $pack->price);
        $this->assertSame('Kit', $pack->product_type);
        $this->assertNull(Product::where('product_url', $syringes)->value('product_type'));
        $this->assertSame(3, Product::where('brand_id', $config->vendor_id)->count());

        // Variants carry the group's description and image.
        $staged = ScrapedProduct::where('external_id', 'JP-BPC157-10MG-10')->firstOrFail();
        $this->assertSame('BPC-157 is a pentadecapeptide.', $staged->description);
        $this->assertSame('https://shop.example.com/bpc-157.webp', $staged->image_url);
    }

    public function test_a_variant_takes_its_size_only_from_a_group_of_one_size(): void
    {
        $config = $this->config('jupiter-sizes', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'CAD',
            ['url_pattern' => '~^/catalog/item-details/product/[^/]+/?$~i']);
        $aod = 'https://shop.example.com/catalog/item-details/product/aod9604-5mg-10mg';
        $glow = 'https://shop.example.com/catalog/item-details/product/glow-blend';
        $offer = fn (string $page, string $id, float $price) => ['@type' => 'Offer', 'price' => $price, 'priceCurrency' => 'CAD', 'url' => $page.'?variant='.$id];
        $this->fakeSite([
            $aod => [[
                '@type' => 'ProductGroup',
                'name' => 'AOD 9604 · 5 mg and 10 mg',
                'hasVariant' => [
                    ['@type' => 'Product', 'name' => 'AOD 9604 · 5 mg and 10 mg - Single 5MG', 'sku' => 'JP-AOD-5', 'offers' => $offer($aod, 'b1', 59.99)],
                    ['@type' => 'Product', 'name' => 'AOD 9604 · 5 mg and 10 mg - 10-Pack', 'sku' => 'JP-AOD-X', 'offers' => $offer($aod, 'b2', 784.99)],
                ],
            ]],
            $glow => [[
                '@type' => 'ProductGroup',
                'name' => 'GLOW · 70 mg total',
                'hasVariant' => [
                    ['@type' => 'Product', 'name' => 'GLOW · 70 mg total - 10-Pack', 'sku' => 'JP-GLOW-10', 'offers' => $offer($glow, 'c1', 784.99)],
                ],
            ]],
        ]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $this->assertSame('5mg', Product::where('product_url', $aod.'?variant=b1')->value('size_mg'));
        // Two sizes in the group and none in the variant: no size is
        // guessed, and an unsized pack is not marked as a kit.
        $unsized = Product::where('product_url', $aod.'?variant=b2')->firstOrFail();
        $this->assertNull($unsized->size_mg);
        $this->assertNull($unsized->product_type);
        $glowPack = Product::where('product_url', $glow.'?variant=c1')->firstOrFail();
        $this->assertSame('70mg', $glowPack->size_mg);
        $this->assertSame('GLOW · 70 mg total - 10-Pack', $glowPack->name);
        $this->assertSame('Kit', $glowPack->product_type);
    }

    public function test_a_page_with_a_product_ignores_its_product_group(): void
    {
        // Stores already read through their Product nodes keep their listings.
        $config = $this->config('group-and-product', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'USD');
        $page = 'https://shop.example.com/products/tb-500';
        $this->fakeSite([$page => [
            ['@type' => 'Product', 'name' => 'TB-500 10mg', 'url' => $page, 'offers' => ['@type' => 'Offer', 'price' => '55.00', 'priceCurrency' => 'USD']],
            ['@type' => 'ProductGroup', 'name' => 'TB-500', 'hasVariant' => [
                ['@type' => 'Product', 'name' => 'TB-500 5mg', 'sku' => 'TB-5', 'offers' => ['@type' => 'Offer', 'price' => '35.00', 'priceCurrency' => 'USD', 'url' => $page.'?variant=5']],
            ]],
        ]]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $this->assertSame([$page], Product::where('brand_id', $config->vendor_id)->pluck('product_url')->all());
    }

    public function test_the_page_photo_replaces_a_site_wide_json_ld_image(): void
    {
        // Summit Research: every product's JSON-LD image is one share image;
        // the photo is a <picture> on the page (AVIF, with a WebP copy).
        $config = $this->config('summit-test', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'USD', [
            'image_pattern' => '~^(?:/api)?/product-images/~i',
        ]);
        $mots = 'https://shop.example.com/products/mots-c-40mg';
        $selank = 'https://shop.example.com/products/selank-10mg';
        $semax = 'https://shop.example.com/products/semax-5mg';
        $share = 'https://shop.example.com/share-images/site.jpg';
        $product = fn (string $name) => [['@type' => 'Product', 'name' => $name, 'image' => [$share], 'offers' => ['@type' => 'Offer', 'price' => '50.00', 'priceCurrency' => 'USD']]];
        $this->fakeSite([
            $mots => $product('MOTS-c 40mg'),
            $selank => $product('Selank 10mg'),
            $semax => $product('Semax 5mg'),
        ], [
            $mots => '<img src="/logo.png" alt="Shop">'
                .'<img src="/api/product-images/ab/other-640.avif" alt="KPV 10mg product image">'
                .'<picture><source type="image/webp" srcset="/api/product-images/cd/mots-320.webp 320w, /api/product-images/cd/mots-640.webp 640w">'
                .'<img src="/api/product-images/cd/mots-640.avif" alt="MOTS-c 40mg product image"></picture>',
            $selank => '<picture><source type="image/webp" srcset="/product-images/ef-640.webp 640w">'
                .'<img src="/product-images/ef-640.avif?v=20261111-mime" alt="Selank 10mg product image"></picture>',
            $semax => '<img src="/logo.png" alt="Semax 5mg">',
        ]);

        (new RunJsonLdIngestJob($config))->handle(app(IngestionService::class));

        $image = fn (string $url) => Product::where('product_url', $url)->value('image_url');
        $this->assertSame('https://shop.example.com/api/product-images/cd/mots-640.webp', $image($mots));
        $this->assertSame('https://shop.example.com/product-images/ef-640.webp', $image($selank));
        // No photo on the page: the JSON-LD image stays, as it can be the
        // product's own (East Coast Tides' Genetek water).
        $this->assertSame($share, $image($semax));
    }

    public function test_a_new_image_drops_the_copy_of_the_old_one(): void
    {
        $brand = Brand::create(['name' => 'Mirror Test', 'slug' => 'mirror-test', 'is_active' => true]);
        $product = Product::create([
            'name' => 'BPC-157 10mg',
            'slug' => 'bpc-157-mirror-test',
            'brand_id' => $brand->id,
            'price' => 50,
            'image_url' => 'https://shop.example.com/share-images/site.jpg',
            'status' => 'active',
        ]);
        $product->forceFill(['mirrored_image_url' => '/storage/vendor-mirror/old.webp', 'mirrored_image_at' => now()])->save();

        $product->update(['price' => 45]);
        $this->assertSame('/storage/vendor-mirror/old.webp', $product->fresh()->mirrored_image_url);

        $product->update(['image_url' => 'https://shop.example.com/product-images/bpc-640.webp']);
        $fresh = $product->fresh();
        $this->assertNull($fresh->mirrored_image_url);
        $this->assertNull($fresh->mirrored_image_at);

        // A copy saved together with its image is kept.
        $fresh->forceFill(['image_url' => 'https://shop.example.com/b.webp', 'mirrored_image_url' => '/storage/vendor-mirror/b.webp'])->save();
        $this->assertSame('/storage/vendor-mirror/b.webp', $fresh->fresh()->mirrored_image_url);
    }

    public function test_the_woo_store_api_lists_each_variation_and_skips_add_ons(): void
    {
        $config = $this->config('nextself-test', ScrapingConfig::TYPE_WOO_STORE, 'https://shop.example.com', null);
        $variation = fn (int $id, string $name, string $option, string $regular, string $sale, string $slug) => [
            'id' => $id,
            'name' => $name,
            'type' => 'variation',
            'permalink' => 'https://shop.example.com/product/'.$slug.'/?attribute_vial-size='.$option,
            'variation' => 'Vial Size: '.$option,
            'is_in_stock' => true,
            'prices' => ['price' => $sale, 'regular_price' => $regular, 'sale_price' => $sale, 'currency_code' => 'USD', 'currency_minor_unit' => 2],
            'images' => [['src' => 'https://shop.example.com/'.$slug.'.jpg']],
        ];
        Http::fake(function (Request $request) use ($variation) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if (!str_contains($request->url(), '/wp-json/wc/store/v1/products')) {
                return Http::response('', 404);
            }

            return match ($query['type'] ?? null) {
                'simple' => Http::response([], 200),
                'variation' => Http::response([
                    $variation(10202, 'NS-3RT', '30mg', '17999', '17999', 'ns-3rt'),
                    $variation(124, 'BPC-157', '10mg', '5999', '4999', 'bpc-157'),
                    ['id' => 11618, 'name' => 'Chilled Shipping', 'variation' => 'Service: Cold Packs',
                        'permalink' => 'https://shop.example.com/product/chilled-shipping/?attribute_service=Cold+Packs',
                        'prices' => ['price' => '299', 'regular_price' => '299', 'sale_price' => '299', 'currency_minor_unit' => 2]],
                ], 200, ['X-WP-TotalPages' => '1']),
                default => Http::response('', 400),
            };
        });

        (new RunWooStoreIngestJob($config))->handle(app(IngestionService::class));

        Http::assertSentCount(2);
        $reta = Product::where('name', 'NS-3RT 30mg')->firstOrFail();
        $this->assertEquals(179.99, (float) $reta->price);
        $this->assertSame('30mg', $reta->size_mg);
        $this->assertSame('https://shop.example.com/product/ns-3rt/?attribute_vial-size=30mg', $reta->product_url);
        $bpc = Product::where('name', 'BPC-157 10mg')->firstOrFail();
        $this->assertEquals(59.99, (float) $bpc->price);
        $this->assertEquals(49.99, (float) $bpc->discount_price);
        $this->assertFalse(Product::where('name', 'like', 'Chilled Shipping%')->exists());
        $this->assertNull($config->fresh()->last_error);
    }

    public function test_feed_rows_with_html_urls_are_promoted(): void
    {
        // Vancouver Island Peptides' feed: product pages are /x-canada.html.
        $config = $this->config('feed-test', ScrapingConfig::TYPE_JSON_FEED, 'https://shop.example.com/api/feed.json', null);

        app(IngestionService::class)->upsertStaged($config, [
            'source_type' => ScrapedProduct::SOURCE_JSON_FEED,
            'external_id' => 'VIP-5',
            'source_url' => 'https://shop.example.com/bpc-157-canada.html',
            'name' => 'BPC-157 10 mg',
            'price' => 180,
        ]);

        $this->assertDatabaseHas('products', ['product_url' => 'https://shop.example.com/bpc-157-canada.html']);
    }

    public function test_feed_variants_of_one_product_stay_separate_listings(): void
    {
        $config = $this->config('variant-feed', ScrapingConfig::TYPE_JSON_FEED, 'https://shop.example.com/feed.json', null);
        Http::fake([
            'shop.example.com/feed.json' => Http::response(['products' => [[
                'id' => 'bpc',
                'name' => 'BPC-157',
                'url' => 'https://shop.example.com/bpc-157-canada.html',
                'variants' => [
                    ['size' => '5', 'unit' => 'mg', 'price' => 30, 'in_stock' => true],
                    ['size' => '10', 'unit' => 'mg', 'price' => 50, 'in_stock' => true],
                ],
            ]]]),
            '*' => Http::response('', 404),
        ]);

        (new \App\Jobs\RunJsonFeedIngestJob($config))->handle(app(IngestionService::class));

        $five = Product::where('product_url', 'https://shop.example.com/bpc-157-canada.html#5mg')->firstOrFail();
        $ten = Product::where('product_url', 'https://shop.example.com/bpc-157-canada.html#10mg')->firstOrFail();
        $this->assertEquals(30, (float) $five->price);
        $this->assertEquals(50, (float) $ten->price);
    }

    public function test_a_list_with_a_row_for_each_size_lists_each_size(): void
    {
        // Blank Peptides (22 Dec 2026): one row for each size, every row
        // with the product's own link. The sizes took turns on one listing,
        // which showed the first size at the last size's price.
        $config = $this->config('row-per-size', ScrapingConfig::TYPE_JSON_FEED, 'https://shop.example.com/feed.json', null);
        $page = 'https://shop.example.com/product/tirzepatide/';
        Http::fake([
            'shop.example.com/feed.json' => Http::response(['products' => [
                ['sku' => 'TIRZ-10', 'name' => 'TIRZEPATIDE', 'size' => '10mg', 'price' => 95, 'url' => $page, 'in_stock' => true],
                ['sku' => 'TIRZ-30', 'name' => 'TIRZEPATIDE', 'size' => '30mg', 'price' => 195, 'url' => $page, 'in_stock' => true],
                ['sku' => 'TIRZ-60', 'name' => 'TIRZEPATIDE', 'size' => '60mg', 'regular_price' => 400, 'sale_price' => 269, 'url' => $page, 'in_stock' => false],
                ['sku' => 'KPV-10', 'name' => 'KPV', 'size' => '10mg', 'price' => 75, 'url' => 'https://shop.example.com/product/kpv/'],
            ]]),
            '*' => Http::response('', 404),
        ]);

        (new RunJsonFeedIngestJob($config))->handle(app(IngestionService::class));

        $listed = Product::where('brand_id', $config->vendor_id)->orderBy('id')->get();
        $this->assertSame(['TIRZEPATIDE — 10mg', 'TIRZEPATIDE — 30mg', 'TIRZEPATIDE — 60mg', 'KPV — 10mg'], $listed->pluck('name')->all());
        // The first size keeps the product's link. The others add their size.
        $this->assertSame([$page, $page.'#30mg', $page.'#60mg', 'https://shop.example.com/product/kpv/'], $listed->pluck('product_url')->all());
        $this->assertEquals([95, 195, 400, 75], $listed->map(fn (Product $product) => (float) $product->price)->all());
        $this->assertEquals(269, (float) $listed[2]->discount_price);
        $this->assertSame(['10mg', '30mg', '60mg', '10mg'], $listed->pluck('size_mg')->all());
    }

    public function test_sizes_an_earlier_import_put_on_one_listing_are_separated(): void
    {
        // What the import left before each size had its own link: one
        // listing, named after the first size, at the last size's price,
        // with every size's row tied to it.
        $config = $this->config('sizes-merged', ScrapingConfig::TYPE_JSON_FEED, 'https://shop.example.com/feed.json', null);
        $page = 'https://shop.example.com/product/retatrutide/';
        $merged = Product::create([
            'name' => 'RETATRUTIDE — 10mg',
            'slug' => 'retatrutide-10mg-sizes-merged',
            'brand_id' => $config->vendor_id,
            'size_mg' => '10mg',
            'price' => 400,
            'discount_price' => 319,
            'product_url' => $page,
            'status' => 'active',
        ]);
        foreach (['RETA-10' => ['10mg', 105], 'RETA-30' => ['30mg', 229], 'RETA-50' => ['50mg', 400]] as $sku => [$size, $price]) {
            ScrapedProduct::create([
                'scraping_config_id' => $config->id,
                'brand_id' => $config->vendor_id,
                'product_id' => $merged->id,
                'source_type' => ScrapedProduct::SOURCE_JSON_FEED,
                'external_id' => $sku,
                'status' => ScrapedProduct::STATUS_APPROVED,
                'name' => 'RETATRUTIDE — '.$size,
                'price' => $price,
                'dosage' => $size,
                'source_url' => $page,
            ]);
        }
        Http::fake([
            'shop.example.com/feed.json' => Http::response(['products' => [
                ['sku' => 'RETA-10', 'name' => 'RETATRUTIDE', 'size' => '10mg', 'price' => 105, 'url' => $page],
                ['sku' => 'RETA-30', 'name' => 'RETATRUTIDE', 'size' => '30mg', 'price' => 229, 'url' => $page],
                ['sku' => 'RETA-50', 'name' => 'RETATRUTIDE', 'size' => '50mg', 'regular_price' => 400, 'sale_price' => 319, 'url' => $page],
            ]]),
            '*' => Http::response('', 404),
        ]);

        (new RunJsonFeedIngestJob($config))->handle(app(IngestionService::class));

        // The listing is the 10mg again, at the 10mg price, on its link.
        $ten = $merged->fresh();
        $this->assertSame('RETATRUTIDE — 10mg', $ten->name);
        $this->assertEquals(105, (float) $ten->price);
        $this->assertNull($ten->discount_price);
        $this->assertSame($page, $ten->product_url);
        // The other sizes are listings of their own.
        $fifty = Product::where('product_url', $page.'#50mg')->firstOrFail();
        $this->assertSame('RETATRUTIDE — 50mg', $fifty->name);
        $this->assertEquals(400, (float) $fifty->price);
        $this->assertEquals(319, (float) $fifty->discount_price);
        $this->assertEquals(229, (float) Product::where('product_url', $page.'#30mg')->firstOrFail()->price);
        $this->assertSame(3, Product::where('brand_id', $config->vendor_id)->count());

        // The next day's run changes nothing.
        $this->travel(25)->hours();
        (new RunJsonFeedIngestJob($config->fresh()))->handle(app(IngestionService::class));

        $this->assertSame(3, Product::where('brand_id', $config->vendor_id)->count());
        $this->assertEquals(105, (float) $merged->fresh()->price);
        $this->assertEquals(319, (float) $fifty->fresh()->discount_price);
        $this->assertSame(3, ScrapedProduct::where('scraping_config_id', $config->id)->distinct()->count('product_id'));
    }

    public function test_the_first_size_takes_over_a_listing_the_page_already_has(): void
    {
        // Pioneer (22 Dec 2026): the page was listed once, with no size,
        // before the vendor's spreadsheet gave a row for each size.
        $config = $this->config('page-then-sizes', ScrapingConfig::TYPE_JSON_FEED, 'https://shop.example.com/list.csv', null);
        $page = 'https://shop.example.com/products/ipamorelin-uk/';
        $old = Product::create([
            'name' => 'Ipamorelin',
            'slug' => 'ipamorelin-page-then-sizes',
            'brand_id' => $config->vendor_id,
            'price' => 9,
            'product_url' => $page,
            'status' => 'active',
        ]);
        Http::fake([
            'shop.example.com/list.csv' => Http::response("name,size,price,url\nIpamorelin,2mg,9,{$page}\nIpamorelin,5mg,20,{$page}\nIpamorelin,10mg,34,{$page}\n", 200, ['Content-Type' => 'text/csv']),
            '*' => Http::response('', 404),
        ]);

        (new RunJsonFeedIngestJob($config))->handle(app(IngestionService::class));

        // No second listing for the page: the old one is the first size now.
        $first = $old->fresh();
        $this->assertSame('Ipamorelin', $first->name);
        $this->assertSame('2mg', $first->size_mg);
        $this->assertEquals(9, (float) $first->price);
        $this->assertEquals(20, (float) Product::where('product_url', $page.'#5mg')->firstOrFail()->price);
        $this->assertEquals(34, (float) Product::where('product_url', $page.'#10mg')->firstOrFail()->price);
        $this->assertSame(3, Product::where('brand_id', $config->vendor_id)->count());
    }

    public function test_rows_with_one_link_are_told_apart_by_name_when_no_size_is_given(): void
    {
        $page = 'https://shop.example.com/product/bpc-157';
        $list = ProductListReader::decode(
            "name,price,url\nBPC-157 5mg,30,{$page}\nBPC-157 10mg,50,{$page}\nBPC-157 10mg,50,{$page}\nKPV 10mg,75,https://shop.example.com/product/kpv\n",
            'text/csv'
        );

        $rows = (new ProductListReader('https://shop.example.com'))->listings($list['products']);

        // The row listed twice keeps one link, so it stays one listing.
        $this->assertSame(
            [$page, $page.'#bpc-157-10mg', $page.'#bpc-157-10mg', 'https://shop.example.com/product/kpv'],
            array_column($rows, 'source_url')
        );
        $this->assertCount(4, array_unique(array_column($rows, 'external_id')));
    }

    public function test_rows_on_different_pages_that_share_a_listing_are_left_alone(): void
    {
        // Two links for one product (a sale page and its own page), matched
        // to one listing by name: not sizes of a page, so nothing to separate.
        $config = $this->config('two-pages', ScrapingConfig::TYPE_JSON_FEED, 'https://shop.example.com/feed.json', null);
        $product = Product::create([
            'name' => 'BPC-157 10mg',
            'slug' => 'bpc-157-10mg-two-pages',
            'brand_id' => $config->vendor_id,
            'price' => 50,
            'product_url' => 'https://shop.example.com/product/bpc-157',
            'status' => 'active',
        ]);
        $rows = [];
        foreach (['A' => 'https://shop.example.com/product/bpc-157', 'B' => 'https://shop.example.com/sale/bpc-157'] as $key => $link) {
            ScrapedProduct::create([
                'scraping_config_id' => $config->id,
                'brand_id' => $config->vendor_id,
                'product_id' => $product->id,
                'source_type' => ScrapedProduct::SOURCE_JSON_FEED,
                'external_id' => $key,
                'status' => ScrapedProduct::STATUS_APPROVED,
                'name' => 'BPC-157 10mg',
                'price' => 50,
                'source_url' => $link,
            ]);
            $rows[] = ['external_id' => $key, 'source_url' => $link, 'name' => 'BPC-157 10mg', 'dosage' => null, 'price' => 50];
        }

        $this->assertSame(0, app(IngestionService::class)->separateSizes($config, $rows));
        $this->assertSame(2, ScrapedProduct::where('product_id', $product->id)->count());
    }

    public function test_the_vistara_cleanup_hides_a_legacy_duplicate(): void
    {
        $brand = Brand::create(['name' => 'Vistara Labs', 'slug' => 'vistara-labs', 'is_active' => true]);
        $base = ['brand_id' => $brand->id, 'price' => 98, 'status' => 'active', 'hidden' => false];
        $legacy = Product::create($base + [
            'name' => 'BPC-157 Nasal Spray',
            'slug' => 'bpc-157-nasal-spray-legacy',
            'size_mg' => '350mcg',
            'product_url' => 'https://vistaralabs.ca/bpc-157-nasal-spray-10mg/',
            'image_url' => 'https://vistaralabs.ca/spray.webp',
        ]);
        $synced = Product::create($base + [
            'name' => 'BPC-157 Nasal Spray',
            'slug' => 'bpc-157-nasal-spray-synced',
            'size_mg' => '10mg',
            'external_id' => 'VL-bpc-157-nasal-spray-10mg',
            'product_url' => 'https://vistaralabs.ca/bpc-157-nasal-spray-10mg/?attribute_size=10mg',
        ]);

        $migration = require database_path('migrations/2026_11_25_120000_vistara_hide_legacy_duplicates.php');
        $migration->up();

        $this->assertTrue((bool) $legacy->fresh()->hidden);
        $this->assertFalse((bool) $synced->fresh()->hidden);
        $this->assertSame('https://vistaralabs.ca/spray.webp', $synced->fresh()->image_url);

        $migration->down();
        $this->assertFalse((bool) $legacy->fresh()->hidden);
    }

    public function test_a_private_feed_sends_the_saved_key_and_never_keeps_it(): void
    {
        // Peptix USA's feed: the key goes in the query string, the photo
        // URLs carry it too, and the store pages are product_url (the
        // permalink is a back end that 404s). Two pages here.
        $config = $this->config('private-feed', ScrapingConfig::TYPE_JSON_FEED, 'https://feed.example.com/partner-catalog', null, ['key_param' => 'key']);
        VendorSetting::create(['brand_id' => $config->vendor_id, 'api_platform' => 'custom', 'api_key' => 'pk-test-4c1d']);
        $item = function (int $id, string $name, string $price, int $amount, string $unit, string $slug): array {
            $photo = 'https://feed.example.com/partner-catalog/image/'.$slug.'.png?key=pk-test-4c1d&t=tok'.$id;

            return [
                'id' => $id,
                'name' => $name,
                'permalink' => 'https://backend.example.com/product/'.$slug.'/',
                'product_url' => 'https://shop.example.com/product/'.$slug,
                'description' => '<p>Supplied for laboratory research.</p>',
                'price' => $price,
                'regular_price' => '',
                'sale_price' => '',
                'on_sale' => false,
                'stock_status' => 'instock',
                'images' => [['src' => $photo, 'srcset' => $photo.' 1024w', 'thumbnail' => $photo]],
                'attributes' => [['name' => 'Dosage', 'options' => [$amount.' '.strtoupper($unit)]]],
                'mg_per_vial' => $amount,
                'unit' => $unit,
            ];
        };
        Http::fake(function (Request $request) use ($item) {
            if (str_contains($request->url(), '/image/')) {
                return Http::response('', 404);
            }
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['page'] ?? '1') === '2'
                ? Http::response(['page' => 2, 'total_pages' => 2, 'products' => [$item(103, 'Bacteriostatic Water', '20.00', 10, 'ml', 'bac-water')]])
                : Http::response(['page' => 1, 'total_pages' => 2, 'products' => [$item(761, 'GHK-Cu', '28.00', 100, 'mg', 'ghk-cu')]]);
        });

        (new RunJsonFeedIngestJob($config))->handle(app(IngestionService::class));

        Http::assertSent(fn (Request $request) => $request->url() === 'https://feed.example.com/partner-catalog?key=pk-test-4c1d');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://feed.example.com/partner-catalog?key=pk-test-4c1d&page=2');

        $ghk = Product::where('product_url', 'https://shop.example.com/product/ghk-cu')->firstOrFail();
        $this->assertSame('GHK-Cu — 100mg', $ghk->name);
        $this->assertSame('100mg', $ghk->size_mg);
        $this->assertEquals(28, (float) $ghk->price);
        $this->assertNull($ghk->image_url, 'a photo that could not be copied is left out, never listed with the key');
        $water = Product::where('product_url', 'https://shop.example.com/product/bac-water')->firstOrFail();
        $this->assertSame('Bacteriostatic Water — 10ml', $water->name);
        $this->assertSame('10ml', $water->size_mg);

        $config->refresh();
        $this->assertSame(1, $config->success_count);
        $this->assertStringContainsString('2 photos could not be copied', (string) $config->last_error);
        $kept = json_encode([
            ScrapedProduct::all()->map->getAttributes()->all(),
            Product::all()->map->getAttributes()->all(),
            $config->getAttributes(),
        ]);
        $this->assertStringNotContainsString('pk-test-4c1d', $kept);
        $this->assertStringContainsString('[key]', $kept, 'the staged row keeps the photo URL without the key');
    }

    public function test_a_private_feed_without_a_saved_key_asks_for_it(): void
    {
        $config = $this->config('private-no-key', ScrapingConfig::TYPE_JSON_FEED, 'https://feed.example.com/partner-catalog', null, ['key_param' => 'key']);
        Http::fake();

        (new RunJsonFeedIngestJob($config))->handle(app(IngestionService::class));

        Http::assertNothingSent();
        $this->assertStringContainsString('Integration tab, API Key', (string) $config->fresh()->last_error);
    }

    public function test_a_pasted_link_gives_the_private_feed_its_key(): void
    {
        $config = $this->config('private-link', ScrapingConfig::TYPE_JSON_FEED, 'https://feed.example.com/partner-catalog', null, ['key_param' => 'key']);
        $settings = VendorSetting::create(['brand_id' => $config->vendor_id, 'api_key' => 'pending']);
        Http::fake(['*' => Http::response(['products' => []])]);
        $link = 'https://feed.example.com/partner-catalog?key=pk-test-4c1d';

        // As pasted: the key, the link, a Slack link, a Markdown link.
        foreach ([' pk-test-4c1d ', ' '.$link.' ', '<'.$link.'>', '<'.$link.'|link>', '[pk-test-4c1d]('.$link.')'] as $pasted) {
            $settings->update(['api_key' => $pasted]);
            $sent = count(Http::recorded());

            (new RunJsonFeedIngestJob($config->fresh()))->handle(app(IngestionService::class));

            $this->assertGreaterThan($sent, count(Http::recorded()), $pasted);
            $this->assertSame($link, Http::recorded()->last()[0]->url(), $pasted);
            // Each vendor is synced at most once a day (VendorSyncLimit).
            $this->travel(25)->hours();
        }
        $this->assertNull($config->fresh()->last_error);
    }

    public function test_a_refused_key_shows_what_the_feed_said_but_not_the_key(): void
    {
        $config = $this->config('private-refused', ScrapingConfig::TYPE_JSON_FEED, 'https://feed.example.com/partner-catalog', null, ['key_param' => 'key']);
        VendorSetting::create(['brand_id' => $config->vendor_id, 'api_key' => 'pk-test-4c1d']);
        Http::fake(['*' => Http::response(['error' => 'Invalid key pk-test-4c1d'], 401)]);

        (new RunJsonFeedIngestJob($config))->handle(app(IngestionService::class));

        $error = (string) $config->fresh()->last_error;
        $this->assertStringContainsString('HTTP 401 from https://feed.example.com/partner-catalog.', $error);
        $this->assertStringContainsString('The feed said: "Invalid key [key]".', $error);
        $this->assertStringContainsString('The key we sent is 12 characters long.', $error);
        $this->assertStringNotContainsString('pk-test-4c1d', $error);
    }

    public function test_a_failed_private_feed_never_shows_its_key(): void
    {
        $config = $this->config('private-down', ScrapingConfig::TYPE_JSON_FEED, 'https://feed.example.com/partner-catalog', null, ['key_param' => 'key']);
        VendorSetting::create(['brand_id' => $config->vendor_id, 'api_key' => 'pk-test-4c1d']);
        Http::fake(fn (Request $request) => throw new \RuntimeException('cURL error 28: timed out for '.$request->url()));

        (new RunJsonFeedIngestJob($config))->handle(app(IngestionService::class));

        $error = (string) $config->fresh()->last_error;
        $this->assertStringContainsString('partner-catalog?key=[key]', $error);
        $this->assertStringNotContainsString('pk-test-4c1d', $error);
    }

    public function test_peptix_gets_its_private_feed_without_its_key(): void
    {
        $brand = Brand::create(['name' => 'Peptix USA LLC', 'slug' => 'peptix-usa-llc', 'is_active' => false]);
        VendorSetting::create(['brand_id' => $brand->id, 'api_platform' => 'woocommerce']);
        $config = fn (string $type) => ScrapingConfig::create([
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'type' => $type,
            'products_url' => 'https://peptixusa.com',
            'store_url' => 'https://peptixusa.com',
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => true,
        ]);
        $first = $config(ScrapingConfig::TYPE_PAGE_SCRAPE);
        $second = $config(ScrapingConfig::TYPE_JSON_LD);
        $tirzepatide = ProductCategory::create(['name' => 'Tirzepatide', 'slug' => 'tirzepatide', 'is_active' => true]);

        $migration = require database_path('migrations/2026_12_05_120000_peptix_usa_private_feed.php');
        $migration->up();

        $feed = $first->fresh();
        $this->assertSame(ScrapingConfig::TYPE_JSON_FEED, $feed->type);
        $this->assertSame('https://tkrvivuwntdhynezjzeh.supabase.co/functions/v1/partner-catalog', $feed->products_url);
        $this->assertSame(['key_param' => 'key'], $feed->selectors);
        $this->assertFalse($second->fresh()->enabled);
        $this->assertSame('custom', VendorSetting::where('brand_id', $brand->id)->value('api_platform'));
        $this->assertEquals($tirzepatide->id, CategoryAlias::where('keyword', 'tirz (glp-2)')->value('product_category_id'));
        $this->assertFalse(CategoryAlias::where('keyword', 'tesamorlin')->exists(), 'no compare page, no alias');

        // Saving the key on the vendor form keeps the feed importer and
        // runs it within a minute.
        $feed->forceFill(['next_run_at' => now()->addDay()])->save();
        $this->actingAs($this->admin())
            ->post('/admin/vendors/'.$brand->id, ['name' => 'Peptix USA LLC', 'api_platform' => 'custom', 'api_key' => 'pk-test-4c1d'])
            ->assertSessionHasNoErrors();
        $feed->refresh();
        $this->assertSame(ScrapingConfig::TYPE_JSON_FEED, $feed->type);
        $this->assertFalse($feed->next_run_at->isFuture());
        $this->assertSame('pk-test-4c1d', VendorSetting::where('brand_id', $brand->id)->first()->api_key);

        $migration->down();

        $this->assertSame(ScrapingConfig::TYPE_PAGE_SCRAPE, $first->fresh()->type);
        $this->assertTrue($second->fresh()->enabled);
        $this->assertSame('woocommerce', VendorSetting::where('brand_id', $brand->id)->value('api_platform'));
        $this->assertFalse(CategoryAlias::where('keyword', 'tirz (glp-2)')->exists());
    }

    public function test_vancouver_island_gets_the_importer_that_can_work(): void
    {
        $migrationPath = database_path('migrations/2026_11_25_130000_vancouver_island_peptides_import.php');
        $brand = Brand::create(['name' => 'Vancouver Island Peptides', 'slug' => 'vancouver-island-peptides', 'is_active' => true]);

        // No feed anywhere: read the product pages.
        (require $migrationPath)->up();
        $config = ScrapingConfig::where('vendor_id', $brand->id)->firstOrFail();
        $this->assertSame(ScrapingConfig::TYPE_JSON_LD, $config->type);
        $this->assertSame('https://vancouverislandpeptides.com/sitemap.xml', $config->products_url);
        $this->assertSame('~\.html$~i', $config->selectors['url_pattern']);

        // A JSON feed saved in the XML-only "Product Feed" field: use it.
        VendorSetting::create(['brand_id' => $brand->id, 'feed_url' => 'https://vancouverislandpeptides.com/api/peptidemap.json']);
        (require $migrationPath)->up();
        $config->refresh();
        $this->assertSame(ScrapingConfig::TYPE_JSON_FEED, $config->type);
        $this->assertSame('https://vancouverislandpeptides.com/api/peptidemap.json', $config->products_url);

        // An enabled json_feed config is run again as it is.
        $config->update(['next_run_at' => now()->addDay()]);
        (require $migrationPath)->up();
        $config->refresh();
        $this->assertSame(ScrapingConfig::TYPE_JSON_FEED, $config->type);
        $this->assertFalse($config->next_run_at->isFuture());
    }

    public function test_the_report_lists_a_vendors_configs(): void
    {
        $config = $this->config('report-test', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml', 'USD');
        $config->update(['last_error' => 'Refused (403) at https://shop.example.com/sitemap.xml']);

        Artisan::call('scraping:report', ['brands' => ['report-test', 'no-such-brand']]);
        $output = Artisan::output();

        $this->assertStringContainsString('json_ld', $output);
        $this->assertStringContainsString('Refused (403)', $output);
        $this->assertStringContainsString('credentials: set', $output);
        $this->assertStringNotContainsString('USD', $output);
        $this->assertStringContainsString('no-such-brand: no brand', $output);
    }

    public function test_the_migration_moves_the_vendors_and_fixes_the_southern_labs_host(): void
    {
        $rc = Brand::create(['name' => 'RC Fairtrade B.V.', 'slug' => 'rc-fairtrade-bv', 'is_active' => true]);
        $southern = Brand::create(['name' => 'Southern Labs', 'slug' => 'southern-labs', 'is_active' => true]);
        $settings = VendorSetting::create([
            'brand_id' => $southern->id,
            'shop_url' => 'https://www.southernlabs.co.nz',
            'referral_url' => 'https://www.southernlabs.co.nz/?ref=PMAP',
        ]);
        $old = ScrapingConfig::create([
            'vendor_id' => $rc->id,
            'vendor_name' => $rc->name,
            'type' => ScrapingConfig::TYPE_PAGE_SCRAPE,
            'products_url' => 'https://rcpeptides.com',
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => true,
        ]);

        $migration = require database_path('migrations/2026_11_25_100000_vendor_catalog_imports.php');
        $migration->up();

        $fresh = $old->fresh();
        $this->assertSame(ScrapingConfig::TYPE_JSON_LD, $fresh->type);
        $this->assertSame('https://rcpeptides.com/sitemap.xml', $fresh->products_url);
        $this->assertSame('EUR', $fresh->auth_credentials['currency_code']);
        $this->assertFalse($fresh->next_run_at->isFuture());
        $created = ScrapingConfig::where('vendor_id', $southern->id)->firstOrFail();
        $this->assertSame('https://southernlabs.co.nz/sitemap.xml', $created->products_url);
        $this->assertSame('https://southernlabs.co.nz', $settings->fresh()->shop_url);
        $this->assertSame('https://southernlabs.co.nz/?ref=PMAP', $settings->fresh()->referral_url);

        $migration->down();

        $this->assertSame(ScrapingConfig::TYPE_PAGE_SCRAPE, $old->fresh()->type);
        $this->assertFalse(ScrapingConfig::where('vendor_id', $southern->id)->exists());
        $this->assertSame('https://www.southernlabs.co.nz', $settings->fresh()->shop_url);
    }

    /**
     * Fake a store: /sitemap.xml lists the given pages, each page carries
     * its Product nodes as separate JSON-LD blocks.
     *
     * @param  array<string, list<array<string, mixed>>>  $pages
     */
    /**
     * @param  array<string, list<array<string, mixed>>>  $pages  URL → its JSON-LD Products
     * @param  array<string, string>  $bodies  URL → the page's <body> HTML
     */
    private function fakeSite(array $pages, array $bodies = []): void
    {
        $sitemap = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .implode('', array_map(fn (string $url) => '<url><loc>'.$url.'</loc></url>', array_keys($pages)))
            .'</urlset>';
        $fakes = ['shop.example.com/sitemap.xml' => Http::response($sitemap)];
        foreach ($pages as $url => $products) {
            $blocks = implode('', array_map(
                fn (array $product) => '<script type="application/ld+json">'.json_encode(['@context' => 'https://schema.org'] + $product).'</script>',
                $products
            ));
            $fakes[(string) preg_replace('~^https?://~', '', $url)] = Http::response('<html><head>'.$blocks.'</head><body>'.($bodies[$url] ?? '').'</body></html>');
        }
        $fakes['*'] = Http::response('', 404);
        Http::fake($fakes);
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'QA Admin',
            'email' => 'qa-importers-admin@example.test',
            'password' => bcrypt('x'),
            'role' => 'admin',
        ]);
    }

    private function config(string $slug, string $type, string $productsUrl, ?string $currency, array $selectors = []): ScrapingConfig
    {
        $brand = Brand::create(['name' => ucwords(str_replace('-', ' ', $slug)), 'slug' => $slug, 'is_active' => true]);

        return ScrapingConfig::create([
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'type' => $type,
            'products_url' => $productsUrl,
            'store_url' => 'https://shop.example.com',
            'selectors' => $selectors + ['max_products' => 50],
            'auth_credentials' => $currency ? ['currency_code' => $currency] : null,
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => true,
        ]);
    }
}
