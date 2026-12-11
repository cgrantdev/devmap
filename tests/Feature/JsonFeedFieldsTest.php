<?php

namespace Tests\Feature;

use App\Jobs\RunJsonFeedIngestJob;
use App\Models\Brand;
use App\Models\CategoryAlias;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ScrapingConfig;
use App\Services\IngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ThePeptide.ca sent a JSON feed with its own field names (12 Dec 2026):
 * "title", and per size "title", "mg", "priceCad", "inStock" and "sku".
 * selectors.fields maps them onto ours, and each size becomes a listing.
 */
class JsonFeedFieldsTest extends TestCase
{
    use RefreshDatabase;

    private const FIELDS = [
        'name' => 'title',
        'price' => 'priceCad',
        'size' => 'title',
        'amount' => 'mg',
        'in_stock' => 'inStock',
        'sku' => 'sku',
    ];

    public function test_a_feed_with_its_own_field_names_is_listed_size_by_size(): void
    {
        $config = $this->config('thepeptide-test', ['fields' => self::FIELDS]);
        $size = fn (string $title, ?int $mg, float $price, bool $inStock, string $sku) => [
            'sku' => $sku, 'title' => $title, 'mg' => $mg, 'priceCad' => $price,
            'inStock' => $inStock, 'inventory' => $inStock ? 5 : 0, 'purity' => '99.8%',
        ];
        $product = fn (string $handle, string $title, array $sizes) => [
            'handle' => $handle,
            'title' => $title,
            'url' => 'https://shop.example.com/products/'.$handle,
            'type' => 'Research',
            'variants' => $sizes,
        ];
        Http::fake([
            'shop.example.com/catalogue.json' => Http::response([
                '@context' => 'https://schema.org',
                'currency' => 'CAD',
                'collections' => [['handle' => 'all', 'productHandles' => ['retatrutide-10mg']]],
                'products' => [
                    $product('retatrutide-10mg', 'Retatrutide 10mg', [$size('10mg', 10, 90, false, 'RETA-10MG')]),
                    $product('cjc-1295-ipamorelin', 'CJC-1295 (no DAC) + Ipamorelin 10mg', [$size('10mg (5mg+5mg)', 10, 79, true, 'CJC-IPAM-10MG')]),
                    $product('tesamorelin-ipamorelin', 'Tesamorelin + Ipamorelin Blend', [
                        $size('10mg + 10mg', 20, 139.99, true, 'TESA-IPA-1010'),
                        $size('5mg + 5mg', 10, 89.99, false, 'TESA-IPA-55'),
                    ]),
                    $product('ipamorelin-10mg', 'Ipamorelin 10mg', [$size('Default Title', 10, 74.99, true, 'IPAM-10MG')]),
                    $product('glow-blend', 'GLOW Blend (GHK-Cu + BPC-157 + TB-500)', [$size('Default Title', null, 119.99, true, 'GLOW-70MG')]),
                    $product('bacteriostatic-water-3ml', 'Bacteriostatic Water 3mL — Sterile Laboratory Water (0.9% Benzyl Alcohol)', [$size('3mL', null, 12.99, true, 'BAC-3ML')]),
                ],
            ]),
            '*' => Http::response('', 404),
        ]);

        (new RunJsonFeedIngestJob($config))->handle(app(IngestionService::class));

        // One request reads the whole catalog.
        Http::assertSentCount(1);
        $listed = Product::where('brand_id', $config->vendor_id)->get()->keyBy('name');
        $this->assertEqualsCanonicalizing([
            'Retatrutide 10mg',
            'CJC-1295 (no DAC) + Ipamorelin 10mg — 5mg/5mg',
            'Tesamorelin + Ipamorelin Blend — 10mg/10mg',
            'Tesamorelin + Ipamorelin Blend — 5mg/5mg',
            'Ipamorelin 10mg',
            'GLOW Blend (GHK-Cu + BPC-157 + TB-500) — 70mg',
            'Bacteriostatic Water 3mL — Sterile Laboratory Water (0.9% Benzyl Alcohol)',
        ], $listed->keys()->all());

        $reta = $listed['Retatrutide 10mg'];
        $this->assertSame('10mg', $reta->size_mg);
        $this->assertEquals(90, (float) $reta->price);
        $this->assertSame('https://shop.example.com/products/retatrutide-10mg', $reta->product_url);
        $this->assertSame('5mg/5mg', $listed['CJC-1295 (no DAC) + Ipamorelin 10mg — 5mg/5mg']->size_mg);
        $this->assertSame('10mg', $listed['Ipamorelin 10mg']->size_mg);
        $this->assertSame('70mg', $listed['GLOW Blend (GHK-Cu + BPC-157 + TB-500) — 70mg']->size_mg);
        $this->assertSame('3ml', $listed['Bacteriostatic Water 3mL — Sterile Laboratory Water (0.9% Benzyl Alcohol)']->size_mg);

        // Two sizes on one page each get their own link and price.
        $big = $listed['Tesamorelin + Ipamorelin Blend — 10mg/10mg'];
        $small = $listed['Tesamorelin + Ipamorelin Blend — 5mg/5mg'];
        $this->assertSame('https://shop.example.com/products/tesamorelin-ipamorelin#10mg-10mg', $big->product_url);
        $this->assertSame('https://shop.example.com/products/tesamorelin-ipamorelin#5mg-5mg', $small->product_url);
        $this->assertEquals(139.99, (float) $big->price);
        $this->assertEquals(89.99, (float) $small->price);

        $this->assertNull($config->fresh()->last_error);

        // The next day's run updates the same listings.
        $this->travel(25)->hours();
        (new RunJsonFeedIngestJob($config->fresh()))->handle(app(IngestionService::class));
        $this->assertSame(7, Product::where('brand_id', $config->vendor_id)->count());
    }

    public function test_a_feed_without_field_names_reads_its_own_shape(): void
    {
        // A config without selectors.fields reads name/price as before.
        $config = $this->config('plain-feed-test', []);
        Http::fake([
            'shop.example.com/catalogue.json' => Http::response(['products' => [[
                'name' => 'BPC-157 10mg',
                'url' => 'https://shop.example.com/products/bpc-157',
                'price' => 55,
                'sku' => 'BPC-10',
            ]]]),
            '*' => Http::response('', 404),
        ]);

        (new RunJsonFeedIngestJob($config))->handle(app(IngestionService::class));

        $listed = Product::where('brand_id', $config->vendor_id)->where('name', 'BPC-157 10mg')->firstOrFail();
        $this->assertEquals(55, (float) $listed->price);
    }

    public function test_the_migration_moves_thepeptide_to_its_feed(): void
    {
        $brand = Brand::create(['name' => 'ThePeptide', 'slug' => 'thepeptide', 'is_active' => true]);
        $base = [
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'type' => ScrapingConfig::TYPE_PAGE_SCRAPE,
            'products_url' => 'https://thepeptide.ca',
            'store_url' => 'https://thepeptide.ca',
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => true,
            'next_run_at' => now()->addHours(5),
        ];
        $old = ScrapingConfig::create($base);
        $second = ScrapingConfig::create($base);
        $category = function (string $slug, string $name): ProductCategory {
            $row = ProductCategory::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_active' => true]);
            $row->update(['is_active' => true]);

            return $row;
        };
        $glow = $category('glow', 'GLOW');
        $klow = $category('klow-blend-ghk-cu-bpc-157-tb-500-kpv', 'KLOW');
        $tesaIpa = $category('tesamorelin-ipamorelin', 'Tesamorelin / Ipamorelin Blend');
        $aliasBefore = CategoryAlias::where('keyword', 'ghk-cu + bpc-157 + tb-500')->value('product_category_id');

        $migration = require database_path('migrations/2026_12_12_100000_thepeptide_json_feed.php');
        $migration->up();

        $fresh = $old->fresh();
        $this->assertSame(ScrapingConfig::TYPE_JSON_FEED, $fresh->type);
        $this->assertSame('https://thepeptide.ca/catalogue.json', $fresh->products_url);
        $this->assertSame('priceCad', $fresh->selectors['fields']['price']);
        $this->assertSame('title', $fresh->selectors['fields']['name']);
        $this->assertTrue($fresh->enabled);
        $this->assertTrue($fresh->auto_promote);
        $this->assertFalse($fresh->next_run_at->isFuture());
        $this->assertFalse($second->fresh()->enabled);

        $this->assertEquals($glow->id, CategoryAlias::where('keyword', 'ghk-cu + bpc-157 + tb-500')->value('product_category_id'));
        $this->assertEquals($klow->id, CategoryAlias::where('keyword', 'ghk-cu + bpc-157 + tb-500 + kpv')->value('product_category_id'));
        $this->assertEquals($tesaIpa->id, CategoryAlias::where('keyword', 'tesamorelin + ipamorelin')->value('product_category_id'));

        $migration->down();

        $this->assertSame(ScrapingConfig::TYPE_PAGE_SCRAPE, $old->fresh()->type);
        $this->assertSame('https://thepeptide.ca', $old->fresh()->products_url);
        $this->assertTrue($second->fresh()->enabled);
        $this->assertEquals($aliasBefore, CategoryAlias::where('keyword', 'ghk-cu + bpc-157 + tb-500')->value('product_category_id'));
    }

    private function config(string $slug, array $selectors): ScrapingConfig
    {
        $brand = Brand::create(['name' => ucwords(str_replace('-', ' ', $slug)), 'slug' => $slug, 'is_active' => true]);

        return ScrapingConfig::create([
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'type' => ScrapingConfig::TYPE_JSON_FEED,
            'products_url' => 'https://shop.example.com/catalogue.json',
            'store_url' => 'https://shop.example.com',
            'selectors' => $selectors,
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => true,
        ]);
    }
}
