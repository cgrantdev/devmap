<?php

namespace Tests\Feature;

use App\Jobs\RunJsonFeedIngestJob;
use App\Jobs\RunJsonLdIngestJob;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ScrapedProduct;
use App\Models\ScrapingConfig;
use App\Models\User;
use App\Models\VendorSetting;
use App\Services\Catalog\CatalogCheck;
use App\Services\Catalog\CatalogConnect;
use App\Services\Catalog\ProductListReader;
use App\Services\IngestionService;
use App\Support\PublicUrl;
use App\Support\PublicUrlRefused;
use App\Support\VendorSyncLimit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Self-serve onboarding (Colin, Dec 2026: "we are tired of doing custom
 * solutions for onboarding people"). One check reads a vendor's store or
 * product list and says what it found, or why not and what to do; one
 * click points the daily import at it. The reader the check previews with
 * is the one the import uses.
 */
class CatalogCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Sleep::fake();
    }

    protected function tearDown(): void
    {
        PublicUrl::resolveUsing(null);
        parent::tearDown();
    }

    // --- Reading product lists -------------------------------------------

    public function test_our_published_format_lists_each_size(): void
    {
        $list = ProductListReader::decode((string) json_encode(['products' => [
            [
                'external_id' => 'bpc',
                'name' => 'BPC-157',
                'url' => 'https://shop.example/bpc-157',
                'image_url' => 'https://shop.example/bpc.png',
                'variants' => [
                    ['external_id' => 'bpc-5', 'size_mg' => 5, 'price' => 30, 'sale_price' => 25, 'in_stock' => true],
                    ['external_id' => 'bpc-10', 'size_mg' => 10, 'price' => 50, 'in_stock' => false],
                ],
            ],
            ['name' => 'GHK-Cu 50mg', 'url' => 'https://shop.example/ghk', 'price' => '44.00', 'in_stock' => 'yes'],
        ]]), 'application/json');

        $rows = (new ProductListReader('https://shop.example'))->listings($list['products']);

        $this->assertCount(3, $rows);
        $this->assertSame('BPC-157 — 5mg', $rows[0]['name']);
        $this->assertSame('bpc-5', $rows[0]['external_id']);
        $this->assertSame('https://shop.example/bpc-157#5mg', $rows[0]['source_url']);
        $this->assertEquals(30, $rows[0]['price']);
        $this->assertEquals(25, $rows[0]['discount_price']);
        $this->assertSame('in_stock', $rows[0]['stock_status']);
        $this->assertSame('https://shop.example/bpc.png', $rows[0]['image_url']);
        $this->assertSame('BPC-157 — 10mg', $rows[1]['name']);
        $this->assertSame('out_of_stock', $rows[1]['stock_status']);
        $this->assertSame('https://shop.example/bpc-157#10mg', $rows[1]['source_url']);
        $this->assertSame('GHK-Cu 50mg', $rows[2]['name']);
        $this->assertEquals(44, $rows[2]['price']);
        $this->assertSame('in_stock', $rows[2]['stock_status']);
    }

    public function test_thepeptide_catalogue_reads_currency_prices_and_blend_sizes(): void
    {
        // ThePeptide.ca's own format (Dec 2026): priceCad, mg, inStock.
        $list = ProductListReader::decode((string) json_encode([
            'name' => 'ThePeptide.ca',
            'currency' => 'CAD',
            'products' => [
                [
                    'handle' => 'retatrutide-10mg',
                    'title' => 'Retatrutide 10mg',
                    'url' => 'https://thepeptide.ca/products/retatrutide-10mg',
                    'variants' => [['sku' => 'RETA-10MG', 'title' => '10mg', 'mg' => 10, 'priceCad' => 90, 'pricePerMgCad' => 9, 'inStock' => false]],
                ],
                [
                    'handle' => 'tesamorelin-ipamorelin',
                    'title' => 'Tesamorelin + Ipamorelin Blend',
                    'url' => 'https://thepeptide.ca/products/tesamorelin-ipamorelin',
                    'variants' => [
                        ['sku' => 'TESA-IPA-1010', 'title' => '10mg + 10mg', 'mg' => 20, 'priceCad' => 139.99, 'inStock' => true],
                        ['sku' => 'TESA-IPA-55', 'title' => '5mg + 5mg', 'mg' => 10, 'priceCad' => 89.99, 'inStock' => false],
                    ],
                ],
            ],
        ]), 'application/json');

        $this->assertSame('CAD', $list['currency']);
        $rows = (new ProductListReader('https://thepeptide.ca'))->listings($list['products']);

        $this->assertCount(3, $rows);
        $this->assertSame('Retatrutide 10mg', $rows[0]['name']);
        $this->assertSame('RETA-10MG', $rows[0]['external_id']);
        $this->assertSame('https://thepeptide.ca/products/retatrutide-10mg', $rows[0]['source_url']);
        $this->assertEquals(90, $rows[0]['price']);
        $this->assertSame('out_of_stock', $rows[0]['stock_status']);
        $this->assertSame('Tesamorelin + Ipamorelin Blend — 10mg/10mg', $rows[1]['name']);
        $this->assertSame('https://thepeptide.ca/products/tesamorelin-ipamorelin#10mg-10mg', $rows[1]['source_url']);
        $this->assertEquals(139.99, $rows[1]['price']);
        $this->assertSame('in_stock', $rows[1]['stock_status']);
        $this->assertSame('Tesamorelin + Ipamorelin Blend — 5mg/5mg', $rows[2]['name']);
        $this->assertEquals(89.99, $rows[2]['price']);
    }

    public function test_a_shopify_products_json_lists_each_variant(): void
    {
        $list = ProductListReader::decode((string) json_encode(['products' => [[
            'id' => 1,
            'title' => 'BPC-157',
            'handle' => 'bpc-157',
            'body_html' => '<p>For research use only.</p>',
            'images' => [['src' => 'https://cdn.example/bpc.png']],
            'variants' => [
                ['id' => 11, 'title' => '5mg', 'sku' => '', 'price' => '30.00', 'compare_at_price' => '35.00', 'available' => true],
                ['id' => 12, 'title' => '10mg', 'sku' => '', 'price' => '50.00', 'compare_at_price' => null, 'available' => false],
            ],
        ]]]), 'application/json');

        $rows = (new ProductListReader('https://shop.example'))->listings($list['products']);

        $this->assertCount(2, $rows);
        $this->assertSame('BPC-157 — 5mg', $rows[0]['name']);
        $this->assertSame('https://shop.example/products/bpc-157?variant=11', $rows[0]['source_url']);
        $this->assertSame('shopify-11', $rows[0]['external_id']);
        $this->assertEquals(35, $rows[0]['price']);
        $this->assertEquals(30, $rows[0]['discount_price']);
        $this->assertSame('https://cdn.example/bpc.png', $rows[0]['image_url']);
        $this->assertSame('For research use only.', $rows[0]['description']);
        $this->assertSame('https://shop.example/products/bpc-157?variant=12', $rows[1]['source_url']);
        $this->assertNull($rows[1]['discount_price']);
        $this->assertSame('out_of_stock', $rows[1]['stock_status']);
    }

    public function test_a_spreadsheet_with_semicolons_and_decimal_commas_is_read(): void
    {
        $csv = "Name;Size;Price;In stock;URL\r\nBPC-157;10mg;49,99;Yes;https://shop.example/bpc\r\nTB-500;5mg;1.299,00;No;https://shop.example/tb\r\n";

        $list = ProductListReader::decode($csv, 'text/csv');

        $this->assertSame('csv', $list['format']);
        $rows = (new ProductListReader('https://shop.example'))->listings($list['products']);
        $this->assertCount(2, $rows);
        $this->assertSame('BPC-157 — 10mg', $rows[0]['name']);
        $this->assertEquals(49.99, $rows[0]['price']);
        $this->assertSame('in_stock', $rows[0]['stock_status']);
        $this->assertSame('https://shop.example/bpc', $rows[0]['source_url']);
        $this->assertEquals(1299, $rows[1]['price']);
        $this->assertSame('out_of_stock', $rows[1]['stock_status']);
    }

    public function test_the_template_we_offer_vendors_reads_cleanly(): void
    {
        $list = ProductListReader::decode((string) file_get_contents(public_path('downloads/peptidemap-product-list-template.csv')), 'text/csv');

        $rows = (new ProductListReader('https://yourstore.com'))->listings($list['products']);

        $this->assertCount(3, $rows);
        $this->assertSame('BPC-157 — 5mg', $rows[0]['name']);
        $this->assertSame('BPC-5', $rows[0]['external_id']);
        $this->assertEquals(59.99, $rows[1]['price']);
        $this->assertEquals(49.99, $rows[1]['discount_price']);
        $this->assertSame('out_of_stock', $rows[2]['stock_status']);
    }

    public function test_an_xml_feed_and_records_keyed_by_id_are_read(): void
    {
        $xml = '<?xml version="1.0"?><products><product><name>BPC-157</name><price>49.99</price><size>10mg</size>'
            .'<stock>in stock</stock><url>https://shop.example/bpc</url><sku>B10</sku></product></products>';
        $rows = (new ProductListReader())->listings(ProductListReader::decode($xml, 'application/xml')['products']);
        $this->assertSame('BPC-157 — 10mg', $rows[0]['name']);
        $this->assertSame('B10', $rows[0]['external_id']);
        $this->assertSame('in_stock', $rows[0]['stock_status']);

        $keyed = ProductListReader::decode('{"products": {"761": {"name": "GHK-Cu 100mg", "price": 28}, "762": {"name": "BPC-157 10mg", "price": 40}}}');
        $this->assertCount(2, (new ProductListReader())->listings($keyed['products']));
    }

    public function test_a_web_page_or_sitemap_is_not_a_product_list(): void
    {
        $this->assertNull(ProductListReader::decode('<!DOCTYPE html><html><body>Shop</body></html>', 'text/html'));
        $this->assertNull(ProductListReader::decode("<!-- build 42 -->\n<html lang=\"en\"><head></head></html>"));
        $this->assertSame('sitemap', ProductListReader::decode('<?xml version="1.0"?><urlset><url><loc>https://a.example/x</loc></url></urlset>')['format']);
    }

    public function test_one_odd_product_does_not_stop_the_list(): void
    {
        $rows = (new ProductListReader())->listings([
            ['name' => 'BPC-157 10mg', 'price' => 40],
            ['name' => 'Odd', 'variants' => [['size' => ['10'], 'unit' => ['mg'], 'price' => 10, 'form' => ['x']]]],
            ['name' => 'TB-500 5mg', 'price' => 35],
        ]);

        $names = array_column($rows, 'name');
        $this->assertContains('BPC-157 10mg', $names);
        $this->assertContains('TB-500 5mg', $names);
    }

    // --- Only public addresses ----------------------------------------------

    public function test_addresses_inside_our_network_are_refused(): void
    {
        foreach ([
            'http://127.0.0.1/',
            'http://localhost/admin',
            'http://169.254.169.254/latest/meta-data/',
            'http://10.0.0.8/',
            'http://[::1]/',
            'https://store.example:8443/',
            'https://user:pass@store.example/',
            'ftp://store.example/list.csv',
            'http://printer/',
        ] as $url) {
            $this->assertNotNull(PublicUrl::problem($url), $url);
        }
        $this->assertNull(PublicUrl::problem('https://store.example/'));

        PublicUrl::resolveUsing(fn () => ['10.1.2.3']);
        $this->assertNotNull(PublicUrl::problem('https://points-inside.example/'));
        PublicUrl::resolveUsing(fn () => ['::ffff:169.254.169.254']);
        $this->assertNotNull(PublicUrl::problem('https://mapped.example/'));
        PublicUrl::resolveUsing(fn () => []);
        $this->assertSame('We could not find that website. Check the address.', PublicUrl::problem('https://nowhere.example/'));
    }

    public function test_a_redirect_to_a_private_address_is_refused(): void
    {
        PublicUrl::resolveUsing(fn (string $host) => $host === 'outside.example' ? ['93.184.215.14'] : ['127.0.0.1']);
        Http::fake(['outside.example/*' => Http::response('', 302, ['Location' => 'https://inside.example/secret'])]);

        try {
            PublicUrl::get('https://outside.example/start');
            $this->fail('the redirect inside was followed');
        } catch (PublicUrlRefused) {
            Http::assertSentCount(1);
        }
    }

    public function test_a_key_header_is_not_sent_to_another_host(): void
    {
        Http::fake([
            'feed.example/*' => Http::response('', 302, ['Location' => 'https://cdn.example/catalog.json']),
            'cdn.example/*' => Http::response(['products' => []]),
        ]);

        PublicUrl::get('https://feed.example/catalog', ['Authorization' => 'Bearer secret-1']);

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://feed.example') && $r->hasHeader('Authorization', 'Bearer secret-1'));
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://cdn.example') && !$r->hasHeader('Authorization'));
    }

    // --- The check --------------------------------------------------------

    public function test_product_pages_in_the_sitemap_are_found_and_imported_with_their_stock(): void
    {
        // Index Peptides (Dec 2026): a Next.js store, no WooCommerce, no
        // products.json; product pages carry schema.org data. Sold-out
        // sizes showed "In stock" and only 7 products were listed.
        $this->site([
            'https://index.example' => fn () => Http::response('<html><body><a href="/products/glp-3-rt-10mg">GLP-3</a><a href="/blog/storage">Blog</a><a href="/about">About</a></body></html>', 200, ['Content-Type' => 'text/html']),
            'https://index.example/wp-json/wc/store/v1/products?type=simple&per_page=50' => fn () => Http::response('Forbidden', 403),
            'https://index.example/robots.txt' => fn () => Http::response("User-agent: *\nSitemap: https://index.example/sitemap.xml\n"),
            'https://index.example/sitemap.xml' => fn () => Http::response($this->sitemap([
                'https://index.example/products/glp-3-rt-10mg',
                'https://index.example/products/glp-3-rt-40mg',
                'https://index.example/products/bpc-157-10mg',
                'https://index.example/blog/storage',
                'https://index.example/about',
            ]), 200, ['Content-Type' => 'application/xml']),
            'https://index.example/products/glp-3-rt-10mg' => fn () => Http::response($this->productPage('GLP-3 (RT) 10mg', '49.99', 'GBP', 'OutOfStock', 'https://index.example/products/glp-3-rt-10mg')),
            'https://index.example/products/glp-3-rt-40mg' => fn () => Http::response($this->productPage('GLP-3 (RT) 40mg', '129.99', 'GBP', 'InStock', 'https://index.example/products/glp-3-rt-40mg')),
            'https://index.example/products/bpc-157-10mg' => fn () => Http::response($this->productPage('BPC-157 10mg', '39.99', 'GBP', 'InStock', 'https://index.example/products/bpc-157-10mg')),
        ]);

        $result = (new CatalogCheck())->run('index.example');

        $this->assertSame('found', $result['status'], (string) $result['reason']);
        $this->assertSame('product_pages', $result['source']);
        $this->assertSame(3, $result['pages']);
        $this->assertSame('GBP', $result['currency']);
        $this->assertSame(ScrapingConfig::TYPE_JSON_LD, $result['config']['type']);
        $this->assertSame('https://index.example/sitemap.xml', $result['config']['products_url']);
        $pattern = $result['config']['selectors']['url_pattern'];
        $this->assertSame(1, preg_match($pattern, '/products/new-peptide-5mg'));
        $this->assertSame(0, preg_match($pattern, '/blog/storage'));
        $soldOut = collect($result['preview'])->firstWhere('name', 'GLP-3 (RT) 10mg');
        $this->assertFalse($soldOut['in_stock']);

        // Connect, then the daily import reads every product page.
        $brand = Brand::create(['name' => 'Index Peptides', 'slug' => 'index-peptides', 'is_active' => true]);
        $config = CatalogConnect::apply($brand, CatalogCheck::recall(CatalogCheck::remember($result, 'brand:'.$brand->id), 'brand:'.$brand->id));
        (new RunJsonLdIngestJob($config->fresh()))->handle(app(IngestionService::class));

        $this->assertSame(3, Product::where('brand_id', $brand->id)->count());
        $this->assertSame('out_of_stock', Product::where('product_url', 'https://index.example/products/glp-3-rt-10mg')->value('availability'));
        $this->assertSame('in_stock', Product::where('product_url', 'https://index.example/products/glp-3-rt-40mg')->value('availability'));
    }

    public function test_a_catalog_page_that_links_more_products_than_the_sitemap_is_followed(): void
    {
        // Peptide Man (Dec 2026): a static site; /peptiden.html links all
        // products, the sitemap only some.
        $links = implode('', array_map(fn ($slug) => '<a href="/producten/'.$slug.'.html">'.$slug.'</a>', ['bpc-157-10mg', 'mots-c-10mg', 'dsip-10mg', 'ahk-cu-50mg']));
        $this->site([
            'https://pman.example/peptiden.html' => fn () => Http::response('<html><body><a href="/">Home</a><a href="/kennisbank/opslag.html">Kennisbank</a>'.$links.'</body></html>', 200, ['Content-Type' => 'text/html']),
            'https://pman.example/robots.txt' => fn () => Http::response("Sitemap: https://pman.example/sitemap.xml\n"),
            'https://pman.example/sitemap.xml' => fn () => Http::response($this->sitemap([
                'https://pman.example/peptiden.html',
                'https://pman.example/producten/bpc-157-10mg.html',
                'https://pman.example/producten/mots-c-10mg.html',
                'https://pman.example/kennisbank/opslag.html',
            ])),
            'https://pman.example/producten/bpc-157-10mg.html' => fn () => Http::response($this->productPage('BPC-157 10mg', '39.95', 'EUR', 'InStock', 'https://pman.example/producten/bpc-157-10mg.html')),
            'https://pman.example/producten/mots-c-10mg.html' => fn () => Http::response($this->productPage('MOTS-c 10mg', '44.95', 'EUR', 'InStock', 'https://pman.example/producten/mots-c-10mg.html')),
            'https://pman.example/producten/dsip-10mg.html' => fn () => Http::response($this->productPage('DSIP 10mg', '34.95', 'EUR', 'OutOfStock', 'https://pman.example/producten/dsip-10mg.html')),
        ]);

        $result = (new CatalogCheck())->run('https://pman.example/peptiden.html');

        $this->assertSame('found', $result['status'], (string) $result['reason']);
        $this->assertSame('https://pman.example/peptiden.html', $result['config']['products_url']);
        $this->assertSame('EUR', $result['config']['auth_credentials']['currency_code']);
        $selectors = $result['config']['selectors'];
        $this->assertSame('https://pman.example', $selectors['base_url']);
        preg_match_all($selectors['link_pattern'], '<a href="/producten/bpc-157-10mg.html">x</a><a href="/kennisbank/opslag.html">y</a><a href=\'https://pman.example/producten/dsip-10mg.html\'>z</a>', $m);
        $this->assertSame(['/producten/bpc-157-10mg.html', '/producten/dsip-10mg.html'], $m[1]);
        $this->assertSame(4, $result['pages']);
    }

    public function test_a_woocommerce_store_is_read_without_a_key(): void
    {
        $this->site([
            'https://woo.example' => fn () => Http::response('<html><head><link rel="stylesheet" href="/wp-content/themes/x.css"></head><body></body></html>', 200, ['Content-Type' => 'text/html']),
            'https://woo.example/wp-json/wc/store/v1/products?type=simple&per_page=50' => fn () => Http::response([[
                'id' => 11,
                'name' => 'BPC-157 10mg',
                'permalink' => 'https://woo.example/product/bpc-157-10mg/',
                'prices' => ['price' => '4999', 'regular_price' => '4999', 'sale_price' => '4999', 'currency_code' => 'USD', 'currency_minor_unit' => 2],
                'is_in_stock' => true,
                'images' => [['src' => 'https://woo.example/bpc.jpg']],
            ]], 200, ['X-WP-Total' => '1']),
            'https://woo.example/wp-json/wc/store/v1/products?type=variation&per_page=50' => fn () => Http::response([], 200, ['X-WP-Total' => '0']),
        ]);

        $result = (new CatalogCheck())->run('https://woo.example');

        $this->assertSame('found', $result['status'], (string) $result['reason']);
        $this->assertSame('woo_store', $result['source']);
        $this->assertSame(ScrapingConfig::TYPE_WOO_STORE, $result['config']['type']);
        $this->assertSame('https://woo.example', $result['config']['products_url']);
        $this->assertSame('BPC-157 10mg', $result['preview'][0]['name']);
        $this->assertEquals(49.99, $result['preview'][0]['price']);
    }

    public function test_a_shopify_store_is_read_from_products_json(): void
    {
        $this->site([
            'https://shopify.example' => fn () => Http::response('<html><head><script src="https://cdn.shopify.com/s/x.js"></script></head></html>', 200, ['Content-Type' => 'text/html']),
            'https://shopify.example/products.json?limit=250' => fn () => Http::response(['products' => [[
                'id' => 1,
                'title' => 'TB-500',
                'handle' => 'tb-500',
                'body_html' => '',
                'variants' => [['id' => 7, 'title' => '5mg', 'price' => '35.00', 'available' => true]],
            ]]]),
        ]);

        $result = (new CatalogCheck())->run('shopify.example');

        $this->assertSame('found', $result['status'], (string) $result['reason']);
        $this->assertSame('shopify', $result['source']);
        $this->assertSame('https://shopify.example/products.json?limit=250', $result['config']['products_url']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/wp-json/'));
    }

    public function test_a_private_list_asks_for_its_key_then_imports_with_it_without_keeping_it(): void
    {
        // Forge Performance (Dec 2026): a private feed that takes its key
        // as a Bearer token.
        $feed = 'https://forge.example/wp-json/forge-feed/v1/catalog';
        $this->site([
            $feed => fn (Request $r) => $r->hasHeader('Authorization', 'Bearer fk-test-9a8b7c')
                ? Http::response(['products' => [['id' => 5, 'name' => 'BPC-157', 'size' => '10mg', 'price' => '45.00', 'in_stock' => true, 'url' => 'https://forge.example/product/bpc-157/']]])
                : Http::response(['error' => 'unauthorized'], 401),
        ]);

        $asked = (new CatalogCheck())->run($feed);
        $this->assertSame('needs_key', $asked['status']);

        $result = (new CatalogCheck())->run($feed, 'fk-test-9a8b7c');
        $this->assertSame('found', $result['status'], (string) $result['reason']);
        $this->assertSame(['key_header' => 'Authorization'], $result['config']['selectors']);
        $this->assertSame($feed, $result['config']['products_url']);
        $token = CatalogCheck::remember($result, 'brand:1');
        $this->assertStringNotContainsString('fk-test-9a8b7c', (string) json_encode(CatalogCheck::forBrowser($result, $token)));

        $brand = Brand::create(['name' => 'Forge Performance', 'slug' => 'forge-performance', 'is_active' => true]);
        $config = CatalogConnect::apply($brand, CatalogCheck::recall(CatalogCheck::remember($result, 'brand:'.$brand->id), 'brand:'.$brand->id));
        (new RunJsonFeedIngestJob($config->fresh()))->handle(app(IngestionService::class));

        $product = Product::where('brand_id', $brand->id)->firstOrFail();
        $this->assertSame('BPC-157 — 10mg', $product->name);
        $this->assertNull($config->fresh()->last_error);
        $kept = json_encode([
            ScrapedProduct::all()->map->getAttributes()->all(),
            Product::all()->map->getAttributes()->all(),
            ScrapingConfig::all()->map->getAttributes()->all(),
            VendorSetting::all()->map->getAttributes()->all(),
        ]);
        $this->assertStringNotContainsString('fk-test-9a8b7c', (string) $kept);
    }

    public function test_a_link_pasted_with_its_key_keeps_the_key_out_of_the_address(): void
    {
        $this->site([
            'https://feed.example/catalog?key=pk-test-4c1d' => fn () => Http::response(['products' => [['id' => 1, 'name' => 'GHK-Cu 50mg', 'price' => 30]]]),
        ]);

        $result = (new CatalogCheck())->run('https://feed.example/catalog?key=pk-test-4c1d');

        $this->assertSame('found', $result['status'], (string) $result['reason']);
        $this->assertSame('https://feed.example/catalog', $result['config']['products_url']);
        $this->assertSame(['key_param' => 'key'], $result['config']['selectors']);
        $this->assertSame(['feed_key' => 'pk-test-4c1d'], $result['config']['auth_credentials']);
        $this->assertStringNotContainsString('pk-test-4c1d', (string) json_encode(CatalogCheck::forBrowser($result, null)));
    }

    public function test_a_google_sheet_link_is_read_as_a_spreadsheet(): void
    {
        $this->assertSame(
            'https://docs.google.com/spreadsheets/d/abc123_X/export?format=csv&gid=42',
            CatalogCheck::googleSheetCsv('https://docs.google.com/spreadsheets/d/abc123_X/edit#gid=42')
        );
        $this->site([
            'https://docs.google.com/spreadsheets/d/abc123_X/export?format=csv' => fn () => Http::response("name,size,price,url\nBPC-157,10mg,49.99,https://shop.example/bpc\n", 200, ['Content-Type' => 'text/csv']),
        ]);

        $result = (new CatalogCheck())->run('https://docs.google.com/spreadsheets/d/abc123_X/edit');

        $this->assertSame('found', $result['status'], (string) $result['reason']);
        $this->assertSame('BPC-157 — 10mg', $result['preview'][0]['name']);
    }

    public function test_a_csv_file_shared_from_google_drive_is_read(): void
    {
        // Pioneer (22 Dec 2026) sent their spreadsheet as a file in Drive.
        $download = 'https://drive.google.com/uc?export=download&id=1AbC_d-9';
        $this->assertSame($download, CatalogCheck::googleSheetCsv('https://drive.google.com/file/d/1AbC_d-9/view?usp=sharing'));
        $this->assertSame($download, CatalogCheck::googleSheetCsv('https://drive.google.com/open?id=1AbC_d-9'));
        $this->assertNull(CatalogCheck::googleSheetCsv('https://drive.google.com/drive/folders/1AbC_d-9'));
        $this->site([
            $download => fn () => Http::response("name,size,price,url\nBPC-157,5mg,17,https://shop.example/bpc\nBPC-157,10mg,29.95,https://shop.example/bpc\n", 200, ['Content-Type' => 'text/csv']),
        ]);

        $result = (new CatalogCheck())->run('https://drive.google.com/file/d/1AbC_d-9/view?usp=sharing');

        $this->assertSame('found', $result['status'], (string) $result['reason']);
        $this->assertSame(2, $result['count']);
        // One link for the product in the file: the second size gets its own.
        $this->assertSame(['https://shop.example/bpc', 'https://shop.example/bpc#10mg'], array_column($result['preview'], 'url'));
    }

    public function test_a_drive_file_that_is_not_shared_says_how_to_share_it(): void
    {
        $this->site(['*' => fn () => Http::response('<html><head><title>Sign in</title></head><body></body></html>', 200, ['Content-Type' => 'text/html'])]);

        $result = (new CatalogCheck())->run('https://drive.google.com/file/d/1AbC_d-9/view');

        $this->assertSame('not_found', $result['status']);
        $this->assertStringContainsString('Google Drive', $result['reason']);
        $this->assertStringContainsString('Anyone with the link', $result['reason']);
    }

    public function test_a_drive_file_that_google_refuses_gets_the_same_answer(): void
    {
        // Not a request for a key: a Drive file has none.
        $this->site(['*' => fn () => Http::response('', 403)]);

        $result = (new CatalogCheck())->run('https://drive.google.com/file/d/1AbC_d-9/view');

        $this->assertSame('not_found', $result['status']);
        $this->assertStringContainsString('Anyone with the link', $result['reason']);
    }

    public function test_a_blocked_site_says_so_and_what_to_do(): void
    {
        $challenge = fn () => Http::response('<html><head><title>Just a moment...</title></head></html>', 403, ['Server' => 'cloudflare', 'Content-Type' => 'text/html']);
        $this->site(['*' => $challenge]);

        $result = (new CatalogCheck())->run('https://guarded.example');

        $this->assertSame('blocked', $result['status']);
        $this->assertStringContainsString('Cloudflare', $result['reason']);
        $this->assertContains('allow_bot', $result['advice']);
        $this->assertContains('product_list', $result['advice']);
    }

    public function test_a_store_without_product_data_gets_advice(): void
    {
        $this->site([
            'https://plain.example' => fn () => Http::response('<html><body><a href="/shop">Shop</a></body></html>', 200, ['Content-Type' => 'text/html']),
            'https://plain.example/shop' => fn () => Http::response('<html><body>Call us to order.</body></html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $result = (new CatalogCheck())->run('plain.example');

        $this->assertSame('not_found', $result['status']);
        $this->assertSame(['product_list'], $result['advice']);
        $this->assertNull(CatalogCheck::remember($result, 'brand:1'));
    }

    // --- Admin, vendor dashboard and signup ---------------------------------

    public function test_admin_checks_a_store_and_points_the_daily_import_at_it(): void
    {
        $brand = Brand::create(['name' => 'Acme Peptides', 'slug' => 'acme-peptides', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $brand->id, 'api_platform' => 'woocommerce', 'api_key' => 'ck_old_key', 'shop_url' => 'https://acme.example']);
        $first = $this->configFor($brand, ScrapingConfig::TYPE_PAGE_SCRAPE);
        $second = $this->configFor($brand, ScrapingConfig::TYPE_WOO_API);
        $this->site([
            'https://acme.example/catalog.json' => fn () => Http::response(['products' => [['id' => 1, 'name' => 'BPC-157 10mg', 'price' => 40]]]),
        ]);
        $admin = $this->admin();

        $check = $this->actingAs($admin)->postJson('/admin/vendors/'.$brand->id.'/catalog-check', ['url' => 'acme.example/catalog.json']);

        $check->assertOk()->assertJsonPath('status', 'found')->assertJsonMissingPath('config');
        $token = $check->json('token');
        $this->assertNotEmpty($token);

        $other = Brand::create(['name' => 'Other Labs', 'slug' => 'other-labs', 'is_active' => true]);
        $this->actingAs($admin)->postJson('/admin/vendors/'.$other->id.'/catalog-connect', ['token' => $token])->assertStatus(422);

        $this->actingAs($admin)->postJson('/admin/vendors/'.$brand->id.'/catalog-connect', ['token' => $token])->assertOk();

        $first->refresh();
        $this->assertSame(ScrapingConfig::TYPE_JSON_FEED, $first->type);
        $this->assertSame('https://acme.example/catalog.json', $first->products_url);
        $this->assertTrue($first->enabled);
        $this->assertTrue($first->auto_promote);
        $this->assertFalse($first->next_run_at->isFuture());
        $this->assertFalse($second->fresh()->enabled);
        $this->assertSame('custom', VendorSetting::where('brand_id', $brand->id)->value('api_platform'));
    }

    public function test_a_vendor_checks_and_connects_their_own_store(): void
    {
        [$user, $brand] = $this->vendor();
        $this->site([
            'https://mine.example/catalog.json' => fn () => Http::response(['products' => [['id' => 1, 'name' => 'TB-500 5mg', 'price' => 35]]]),
        ]);

        $check = $this->actingAs($user)->postJson('/vendor/integrations/catalog-check', ['url' => 'https://mine.example/catalog.json']);
        $check->assertOk()->assertJsonPath('status', 'found');
        $this->actingAs($user)->postJson('/vendor/integrations/catalog-connect', ['token' => $check->json('token')])->assertOk();

        $config = ScrapingConfig::where('vendor_id', $brand->id)->firstOrFail();
        $this->assertSame(ScrapingConfig::TYPE_JSON_FEED, $config->type);
        $this->actingAs($user)->get('/vendor/integrations')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Vendor/Integrations')
                ->where('importing.source', 'Your product list')
                ->where('importing.url', 'https://mine.example/catalog.json'));
    }

    public function test_the_signup_check_answers_visitors_and_is_rate_limited(): void
    {
        $this->site([
            'https://new-vendor.example/catalog.json' => fn () => Http::response(['products' => [['id' => 1, 'name' => 'BPC-157 10mg', 'price' => 40]]]),
        ]);

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/become-a-vendor/check-store', ['url' => 'new-vendor.example/catalog.json'])
                ->assertOk()
                ->assertJsonPath('status', 'found')
                ->assertJsonMissingPath('config');
        }
        $this->postJson('/become-a-vendor/check-store', ['url' => 'new-vendor.example/catalog.json'])->assertStatus(429);
    }

    public function test_a_store_check_on_the_signup_stands_in_for_the_woocommerce_keys(): void
    {
        $this->post('/become-a-vendor', [])
            ->assertSessionHasErrors(['apiConsumerKey', 'apiConsumerSecret']);

        $this->post('/become-a-vendor', ['catalogCheckToken' => str_repeat('a', 40)])
            ->assertSessionHasErrors(['companyName'])
            ->assertSessionDoesntHaveErrors(['apiConsumerKey', 'apiConsumerSecret']);
    }

    public function test_connecting_within_a_day_of_the_last_sync_waits_for_it(): void
    {
        $brand = Brand::create(['name' => 'Synced Labs', 'slug' => 'synced-labs', 'is_active' => true]);
        $this->assertTrue(VendorSyncLimit::claim(VendorSyncLimit::keyForBrand($brand->id), 'test'));

        $config = CatalogConnect::apply($brand, ['source' => 'product_list', 'config' => [
            'type' => ScrapingConfig::TYPE_JSON_FEED,
            'products_url' => 'https://synced.example/catalog.json',
            'store_url' => 'https://synced.example',
            'selectors' => [],
            'auth_credentials' => null,
        ]]);

        $this->assertTrue($config->next_run_at->isFuture());
    }

    // --- Stock, and the vendor form ------------------------------------------

    public function test_imports_copy_stock_but_html_scrapes_do_not(): void
    {
        $brand = Brand::create(['name' => 'Stock Labs', 'slug' => 'stock-labs', 'is_active' => true]);
        $feed = $this->configFor($brand, ScrapingConfig::TYPE_JSON_FEED, ['auto_promote' => true]);
        $ingestion = app(IngestionService::class);
        $row = fn (string $stock, string $source = ScrapedProduct::SOURCE_JSON_FEED) => [
            'source_type' => $source,
            'external_id' => 'bpc-10',
            'source_url' => 'https://stock.example/product/bpc-157-10mg',
            'name' => 'BPC-157 10mg',
            'price' => 40,
            'stock_status' => $stock,
        ];

        $ingestion->upsertStaged($feed, $row('out_of_stock'));
        $product = Product::where('brand_id', $brand->id)->firstOrFail();
        $this->assertSame('out_of_stock', $product->availability);

        $ingestion->upsertStaged($feed, $row('instock'));
        $this->assertSame('in_stock', $product->fresh()->availability);

        $ingestion->upsertStaged($feed, $row('onbackorder'));
        $this->assertSame('in_stock', $product->fresh()->availability, 'a status we do not know leaves the stock alone');

        $scrape = $this->configFor($brand, ScrapingConfig::TYPE_PAGE_SCRAPE, ['auto_promote' => true]);
        $ingestion->upsertStaged($scrape, $row('out_of_stock', ScrapedProduct::SOURCE_PAGE_SCRAPE));
        $this->assertSame('in_stock', $product->fresh()->availability);
    }

    public function test_saving_the_vendor_form_keeps_a_connected_import(): void
    {
        // Forge Performance: an old WooCommerce key was still saved, so a
        // save of the vendor form turned the connected feed back into the
        // WooCommerce API, which failed with that key.
        $brand = Brand::create(['name' => 'Kept Labs', 'slug' => 'kept-labs', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $brand->id, 'api_platform' => 'custom', 'api_key' => 'ck_old_key', 'shop_url' => 'https://kept.example']);
        $config = $this->configFor($brand, ScrapingConfig::TYPE_JSON_LD);

        $this->actingAs($this->admin())
            ->post('/admin/vendors/'.$brand->id, ['name' => 'Kept Labs', 'api_platform' => 'woocommerce'])
            ->assertSessionHasNoErrors();

        $this->assertSame(ScrapingConfig::TYPE_JSON_LD, $config->fresh()->type);
    }

    // --- Helpers --------------------------------------------------------------

    /**
     * Answers each address in $routes (exact, without a trailing slash;
     * "*" for any other), and 404 for the rest.
     *
     * @param  array<string, callable(Request): mixed>  $routes
     */
    private function site(array $routes): void
    {
        Http::fake(function (Request $request) use ($routes) {
            $url = rtrim($request->url(), '/');
            foreach ($routes as $address => $answer) {
                if ($address !== '*' && rtrim($address, '/') === $url) {
                    return $answer($request);
                }
            }

            return isset($routes['*']) ? $routes['*']($request) : Http::response('Not found', 404);
        });
    }

    /** @param  list<string>  $urls */
    private function sitemap(array $urls): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .implode('', array_map(fn (string $url) => '<url><loc>'.$url.'</loc></url>', $urls))
            .'</urlset>';
    }

    private function productPage(string $name, string $price, string $currency, string $availability, string $url): string
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $name,
            'image' => $url.'.png',
            'offers' => [
                '@type' => 'Offer',
                'price' => $price,
                'priceCurrency' => $currency,
                'availability' => 'https://schema.org/'.$availability,
                'url' => $url,
            ],
        ];

        return '<!DOCTYPE html><html><head><script type="application/ld+json">'.json_encode($data, JSON_UNESCAPED_SLASHES)
            .'</script></head><body><h1>'.e($name).'</h1></body></html>';
    }

    private function configFor(Brand $brand, string $type, array $extra = []): ScrapingConfig
    {
        return ScrapingConfig::create($extra + [
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'type' => $type,
            'products_url' => 'https://'.$brand->slug.'.example',
            'store_url' => 'https://'.$brand->slug.'.example',
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => false,
            'next_run_at' => now()->addDay(),
        ]);
    }

    private function admin(): User
    {
        $admin = User::create([
            'name' => 'QA Admin',
            'email' => 'qa-catalog-admin@example.test',
            'password' => bcrypt('x'),
            'role' => 'admin',
        ]);
        $admin->forceFill(['email_verified_at' => now()])->save();

        return $admin;
    }

    /** @return array{0: User, 1: Brand} */
    private function vendor(): array
    {
        $user = User::create([
            'name' => 'Mine Labs',
            'email' => 'mine-labs@example.test',
            'password' => bcrypt('x'),
            'role' => 'vendor',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $brand = Brand::create(['name' => 'Mine Labs', 'slug' => 'mine-labs', 'is_active' => true]);
        $brand->user_id = $user->id;
        $brand->save();
        VendorSetting::create(['brand_id' => $brand->id, 'shop_url' => 'https://mine.example']);

        return [$user, $brand];
    }
}
