<?php

namespace Tests\Feature;

use App\Jobs\RunJsonFeedIngestJob;
use App\Jobs\RunWooStoreIngestJob;
use App\Models\Brand;
use App\Models\CategoryAlias;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ScrapedProduct;
use App\Models\ScrapingConfig;
use App\Services\IngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Imported listings get a product type (Dec 2026). Compare-page price
 * figures and the vendor-page price table count only listings typed
 * Peptide, and Peptix USA's feed and NextSelf Labs' store had created ten
 * listings with no type.
 */
class ImportedProductTypeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    public function test_a_feed_listing_of_a_known_compound_is_a_peptide(): void
    {
        // Peptix USA's feed: the amount and unit sit beside the name.
        $this->compounds(['GHK-Cu' => 'ghk-cu', 'Tirzepatide' => 'tirz (glp-2)', 'Bacteriostatic Water' => 'bacteriostatic water']);
        $config = $this->config('feed-types', ScrapingConfig::TYPE_JSON_FEED, 'https://shop.example.com/partner-catalog');
        $item = fn (int $id, string $name, int $amount, string $unit, string $slug) => [
            'id' => $id,
            'name' => $name,
            'product_url' => 'https://shop.example.com/product/'.$slug,
            'price' => '40.00',
            'stock_status' => 'instock',
            'mg_per_vial' => $amount,
            'unit' => $unit,
        ];
        Http::fake(['*' => Http::response(['products' => [
            $item(761, 'GHK-Cu', 100, 'mg', 'ghk-cu'),
            $item(762, 'Tirz (GLP-2)', 20, 'mg', 'tirz'),
            $item(763, 'Bacteriostatic Water', 10, 'ml', 'bac-water'),
            $item(764, 'Glow', 70, 'mg', 'glow'),
        ]])]);

        (new RunJsonFeedIngestJob($config))->handle(app(IngestionService::class));

        $listing = fn (string $slug) => Product::where('product_url', 'https://shop.example.com/product/'.$slug)->firstOrFail();
        $this->assertSame('GHK-Cu — 100mg', $listing('ghk-cu')->name);
        $this->assertSame('Peptide', $listing('ghk-cu')->product_type);
        $this->assertSame('Peptide', $listing('tirz')->product_type);
        // People file bacteriostatic water as Peptide too. Its ml size
        // keeps it out of the per-mg figures.
        $this->assertSame('Peptide', $listing('bac-water')->product_type);
        // No compound matched the name: left for someone to file in admin.
        $this->assertNull($listing('glow')->product_type);
    }

    public function test_a_woo_store_variation_of_a_known_compound_is_a_peptide(): void
    {
        // NextSelf Labs' store: each variation is a listing.
        $this->compounds(['BPC-157' => 'bpc-157', 'Semax' => 'semax']);
        $config = $this->config('woo-types', ScrapingConfig::TYPE_WOO_STORE, 'https://shop.example.com');
        $variation = fn (int $id, string $name, string $option, string $slug) => [
            'id' => $id,
            'name' => $name,
            'type' => 'variation',
            'permalink' => 'https://shop.example.com/product/'.$slug.'/?attribute_vial-size='.$option,
            'variation' => 'Vial Size: '.$option,
            'is_in_stock' => true,
            'prices' => ['price' => '5999', 'regular_price' => '5999', 'sale_price' => '5999', 'currency_code' => 'USD', 'currency_minor_unit' => 2],
        ];
        Http::fake(function (Request $request) use ($variation) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['type'] ?? null) === 'variation'
                ? Http::response([
                    $variation(124, 'BPC-157', '10mg', 'bpc-157'),
                    $variation(130, 'Semax Research Mist', '10mg', 'semax-research-mist'),
                ], 200, ['X-WP-TotalPages' => '1'])
                : Http::response([], 200);
        });

        (new RunWooStoreIngestJob($config))->handle(app(IngestionService::class));

        $this->assertSame('Peptide', Product::where('name', 'BPC-157 10mg')->value('product_type'));
        $this->assertSame('Nasal Spray', Product::where('name', 'Semax Research Mist 10mg')->value('product_type'));
    }

    public function test_format_words_in_the_name_set_the_type(): void
    {
        $this->compounds([
            'BPC-157' => 'bpc-157',
            'GHK-Cu' => 'ghk-cu',
            'NAD+' => 'nad+',
            'SLU-PP-332' => 'slu-pp-332',
            'Retatrutide' => 'retatrutide',
            'Thymosin Alpha-1' => 'thymosin alpha 1',
        ]);
        $config = $this->config('format-words', ScrapingConfig::TYPE_JSON_FEED, 'https://shop.example.com/feed.json');
        $expected = [
            'GHK-CU Copper Peptide Capsule Cream 50g' => 'Topical',
            'NAD+ ATOMIZED 500MG' => 'Nasal Spray',
            'BPC-157 500mcg (60 Count)' => 'Capsule',
            'SLU-PP-332 50mg (100 tabs/bottle)' => 'Capsule',
            'Retatrutide Pen 30mg' => 'Pens',
            'GHK-Cu (Raw) 1g' => 'Other',
            'Thymosin Alpha 1 BioStrips' => 'Other',
            'BPC-157 10mg Lyophilized Powder' => 'Peptide',
            // Packs are filed as Peptide by hand too. The compare figures
            // leave them out by their name.
            'BPC-157 10mg x 10 vials' => 'Peptide',
            'Disposable Syringes (100 Pack)' => null,
        ];
        foreach (array_keys($expected) as $i => $name) {
            app(IngestionService::class)->upsertStaged($config, [
                'source_type' => ScrapedProduct::SOURCE_JSON_FEED,
                'external_id' => 'row-'.$i,
                'name' => $name,
                'price' => 50,
            ]);
        }

        $this->assertSame(count($expected), Product::where('brand_id', $config->vendor_id)->count());
        foreach ($expected as $name => $type) {
            $this->assertSame($type, Product::where('name', $name)->value('product_type'), $name);
        }
    }

    public function test_a_pack_of_vials_read_from_json_ld_stays_a_kit(): void
    {
        $this->compounds(['BPC-157' => 'bpc-157']);
        $config = $this->config('pack-kit', ScrapingConfig::TYPE_JSON_LD, 'https://shop.example.com/sitemap.xml');
        foreach ([['BPC-157 · 10 mg - Single', null], ['BPC-157 · 10 mg - 10-Pack', ['vials' => 10]]] as $i => [$name, $raw]) {
            app(IngestionService::class)->upsertStaged($config, [
                'source_type' => ScrapedProduct::SOURCE_JSON_LD,
                'external_id' => 'jp-'.$i,
                'source_url' => 'https://shop.example.com/catalog/item-details/product/bpc157-10mg?variant='.$i,
                'name' => $name,
                'price' => 58.99,
                'dosage' => '10mg',
                'raw_data' => $raw,
            ]);
        }

        $this->assertSame('Peptide', Product::where('name', 'BPC-157 · 10 mg - Single')->value('product_type'));
        $this->assertSame('Kit', Product::where('name', 'BPC-157 · 10 mg - 10-Pack')->value('product_type'));
    }

    public function test_an_existing_listing_keeps_its_type(): void
    {
        $this->compounds(['BPC-157' => 'bpc-157']);
        $config = $this->config('keep-types', ScrapingConfig::TYPE_JSON_FEED, 'https://shop.example.com/feed.json');
        $listing = fn (string $name, string $slug, ?string $type) => Product::create([
            'name' => $name,
            'slug' => $slug,
            'brand_id' => $config->vendor_id,
            'price' => 40,
            'product_url' => 'https://shop.example.com/product/'.$slug,
            'status' => 'active',
            'product_type' => $type,
        ]);
        $untyped = $listing('BPC-157 10mg', 'bpc-157-10mg-keep', null);
        $kit = $listing('BPC-157 5mg', 'bpc-157-5mg-keep', 'Kit');

        foreach ([$untyped, $kit] as $product) {
            app(IngestionService::class)->upsertStaged($config, [
                'source_type' => ScrapedProduct::SOURCE_JSON_FEED,
                'external_id' => 'keep-'.$product->id,
                'source_url' => $product->product_url,
                'name' => $product->name,
                'price' => 38,
            ]);
        }

        // The import refreshes the price, never the type: a type someone
        // set stays, and a listing imported untyped is typed in admin.
        $this->assertEquals(38, (float) $untyped->fresh()->price);
        $this->assertNull($untyped->fresh()->product_type);
        $this->assertSame('Kit', $kit->fresh()->product_type);
    }

    /**
     * @param  array<string, string>  $aliases  compound name => alias keyword
     */
    private function compounds(array $aliases): void
    {
        foreach ($aliases as $name => $keyword) {
            $category = ProductCategory::create(['name' => $name, 'slug' => Str::slug($name), 'is_active' => true]);
            CategoryAlias::create(['product_category_id' => $category->id, 'keyword' => $keyword]);
        }
    }

    private function config(string $slug, string $type, string $productsUrl): ScrapingConfig
    {
        $brand = Brand::create(['name' => ucwords(str_replace('-', ' ', $slug)), 'slug' => $slug, 'is_active' => true]);

        return ScrapingConfig::create([
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'type' => $type,
            'products_url' => $productsUrl,
            'store_url' => 'https://shop.example.com',
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => true,
        ]);
    }
}
