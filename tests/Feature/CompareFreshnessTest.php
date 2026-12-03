<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\VendorSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * "Prices checked" on /compare and /compare/retatrutide is the last price
 * import: products.last_scraped_at, or the vendor's feed_last_synced_at for
 * vendors synced by their own command. products.updated_at also moves when
 * the hourly image mirror or a recategorisation saves a row, so it is not a
 * price date. With no import at all the page shows no date.
 */
class CompareFreshnessTest extends TestCase
{
    use RefreshDatabase;

    private const HOW_CURRENT = 'How current are the retatrutide prices on this page?';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-04 12:00:00', 'UTC'));
    }

    public function test_hub_dates_prices_by_the_last_import_not_by_updated_at(): void
    {
        $brand = $this->brand('listed-research');
        $this->listing($brand, $this->category('BPC-157', 'bpc-157'), 'BPC-157 — 10mg', now()->subDays(3));
        // Hand-priced, never imported. The image mirror re-saves it, which
        // moves updated_at to now.
        $handPriced = $this->listing($brand, $this->category('TB-500', 'tb-500'), 'TB-500 — 10mg', null);
        $handPriced->forceFill(['mirrored_image_at' => now()])->save();

        $totals = $this->hubTotals();

        $this->assertSame(now()->subDays(3)->toIso8601String(), $totals['prices_updated_iso']);
        $this->assertSame('3 days ago', $totals['prices_updated_human']);
    }

    public function test_hub_shows_no_date_when_nothing_was_imported(): void
    {
        $brand = $this->brand('listed-research');
        $this->listing($brand, $this->category('BPC-157', 'bpc-157'), 'BPC-157 — 10mg', null);

        $totals = $this->hubTotals();

        $this->assertNull($totals['prices_updated_iso']);
        $this->assertNull($totals['prices_updated_human']);
    }

    public function test_hub_counts_a_vendor_sync_run_only_for_listed_vendors(): void
    {
        $synced = $this->brand('synced-research');
        VendorSetting::create(['brand_id' => $synced->id, 'feed_last_synced_at' => now()->subHour()]);
        $this->listing($synced, $this->category('BPC-157', 'bpc-157'), 'BPC-157 — 10mg', now()->subDays(2));

        // A vendor with no listing on the hub does not date it.
        $unlisted = $this->brand('unlisted-research');
        VendorSetting::create(['brand_id' => $unlisted->id, 'feed_last_synced_at' => now()->subMinutes(5)]);

        $this->assertSame(now()->subHour()->toIso8601String(), $this->hubTotals()['prices_updated_iso']);
    }

    public function test_retatrutide_page_dates_prices_by_the_last_import(): void
    {
        $brand = $this->brand('listed-research');
        $category = $this->category('Retatrutide', 'retatrutide');
        $this->listing($brand, $category, 'Retatrutide — 10mg', now()->subDays(3));
        // Never imported; created now, so its updated_at is the newest.
        $this->listing($brand, $category, 'Retatrutide — 20mg', null, '20mg');

        $compound = $this->compoundProps('/compare/retatrutide');
        $stats = $compound['price_stats'];

        $this->assertSame(now()->subDays(3)->toIso8601String(), $stats['prices_updated_iso']);
        $this->assertSame('3 days ago', $stats['prices_updated_human']);
        $this->assertStringContainsString('Prices last checked 3 days ago. Listed prices', $stats['summary_footnote']);
        $this->assertStringEndsWith('Prices last checked 3 days ago.', $stats['per_mg']['footer']);
        $this->assertStringContainsString(
            'The time they were last checked is shown on this page (3 days ago when this page was generated).',
            $this->faqAnswer($compound, self::HOW_CURRENT)
        );
    }

    public function test_retatrutide_page_counts_a_vendor_sync_run(): void
    {
        $brand = $this->brand('synced-research');
        VendorSetting::create(['brand_id' => $brand->id, 'feed_last_synced_at' => now()->subHours(5)]);
        $this->listing($brand, $this->category('Retatrutide', 'retatrutide'), 'Retatrutide — 10mg', null);

        $stats = $this->compoundProps('/compare/retatrutide')['price_stats'];

        $this->assertSame(now()->subHours(5)->toIso8601String(), $stats['prices_updated_iso']);
        $this->assertSame('5 hours ago', $stats['prices_updated_human']);
    }

    public function test_retatrutide_page_shows_no_date_when_nothing_was_imported(): void
    {
        $brand = $this->brand('listed-research');
        $this->listing($brand, $this->category('Retatrutide', 'retatrutide'), 'Retatrutide — 10mg', null);

        $compound = $this->compoundProps('/compare/retatrutide');
        $stats = $compound['price_stats'];

        $this->assertNull($stats['prices_updated_iso']);
        $this->assertNull($stats['prices_updated_human']);
        $this->assertStringNotContainsString('Prices last checked', $stats['summary_footnote']);
        $this->assertStringContainsString('stay in the full table. Listed prices come from vendor catalogs', $stats['summary_footnote']);
        $this->assertStringNotContainsString('Prices last checked', $stats['per_mg']['footer']);
        $this->assertSame(
            'Prices come from each vendor\'s catalog. Vendors can change prices, codes, and stock at any time, so the price on the vendor\'s site is the one that applies.',
            $this->faqAnswer($compound, self::HOW_CURRENT)
        );
        $this->assertStringNotContainsString('not yet recorded', json_encode($compound));
    }

    private function brand(string $slug): Brand
    {
        return Brand::create([
            'name' => Str::headline($slug),
            'slug' => $slug,
            'is_active' => true,
        ]);
    }

    private function category(string $name, string $slug): ProductCategory
    {
        return ProductCategory::create([
            'name' => $name,
            'slug' => $slug,
            'is_active' => true,
        ]);
    }

    private function listing(Brand $brand, ProductCategory $category, string $name, ?Carbon $importedAt, string $size = '10mg'): Product
    {
        return Product::create([
            'name' => $name,
            'slug' => Str::slug($name),
            'brand_id' => $brand->id,
            'product_category_id' => $category->id,
            'product_type' => 'Peptide',
            'size_mg' => $size,
            'price' => 40,
            'status' => 'active',
            'hidden' => false,
            'last_scraped_at' => $importedAt,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function hubTotals(): array
    {
        $totals = null;
        $this->get('/compare')->assertOk()->assertInertia(function ($page) use (&$totals) {
            $totals = $page->toArray()['props']['totals'];

            return $page->component('Frontend/Compare');
        });

        return $totals;
    }

    /**
     * @return array<string, mixed>
     */
    private function compoundProps(string $url): array
    {
        $compound = null;
        $this->get($url)->assertOk()->assertInertia(function ($page) use (&$compound) {
            $compound = $page->toArray()['props']['compound'];

            return $page;
        });

        return $compound;
    }

    /**
     * @param  array<string, mixed>  $compound
     */
    private function faqAnswer(array $compound, string $question): string
    {
        $faq = collect($compound['faqs'])->firstWhere('q', $question);
        $this->assertNotNull($faq, "Missing FAQ: {$question}");

        return $faq['a'];
    }
}
