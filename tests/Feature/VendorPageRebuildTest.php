<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ExternalReview;
use App\Models\Location;
use App\Models\PageContent;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\VendorCoa;
use App\Models\VendorReview;
use App\Models\VendorSetting;
use App\Support\VendorPage\PriceRanks;
use App\Support\VendorPage\PriceTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * /brand/{slug} after the vendor page rebuild (Advantage Collective spec,
 * Dec 7 2026): a vendor with full data, one with gaps and broken data,
 * and one with nothing. A section without data is null, never a
 * placeholder, and every rating goes through the one rating check.
 */
class VendorPageRebuildTest extends TestCase
{
    use RefreshDatabase;

    private ProductCategory $bpc;

    private ProductCategory $tb;

    private Location $us;

    private Location $canada;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        PriceRanks::forget();

        $this->bpc = ProductCategory::create(['name' => 'BPC-157', 'slug' => 'bpc-157', 'is_active' => true]);
        $this->tb = ProductCategory::create(['name' => 'TB-500', 'slug' => 'tb-500', 'is_active' => true]);
        $this->us = Location::firstOrCreate(['name' => 'United States']);
        $this->canada = Location::firstOrCreate(['name' => 'Canada']);
    }

    public function test_a_vendor_with_full_data_gets_every_section(): void
    {
        [, $glowBpc, $glowTb, $glowKit] = $this->glowLabs();
        $this->otherVendors();

        $props = $this->props('glow-labs');
        $page = $props['vendorPage'];

        // Trust line: legal name, city and country, year, each source that
        // counts (no link out to Trustpilot while the switch is off).
        $this->assertSame(['Glow Labs LLC', 'Austin, United States', 'selling since 2021'], $page['trust']['facts']);
        $this->assertSame([
            ['key' => 'peptidemap', 'label' => 'Peptidemap 4.5 · 2 reviews', 'url' => '#reviews'],
            ['key' => 'trustpilot', 'label' => 'Trustpilot 4.6 · 1,250 reviews', 'url' => null],
        ], $page['trust']['sources']);
        $this->assertSame('Prices checked '.now()->subDays(2)->format('j M Y'), $page['trust']['checked']);

        // Price table: single vials only, the most-listed compound and size
        // first; ranks among the USD listings the compare page counts.
        $table = $page['price_table'];
        $this->assertSame('Glow Labs prices with code GLOW10', $table['heading']);
        $this->assertSame(['BPC-157 10mg', 'TB-500 5mg'], array_column($table['rows'], 'label'));
        $first = $table['rows'][0];
        $this->assertSame('$50.00', $first['price']);
        $this->assertSame('$45.00', $first['final']);
        $this->assertSame('$4.50/mg', $first['per_mg']);
        $this->assertSame('#1 of 3 listings', $first['rank']['label']);
        $this->assertSame('/compare/bpc-157', $first['rank']['url']);
        $this->assertSame("/product/glow-labs/{$glowBpc->slug}/{$glowBpc->id}", $first['url']);
        $this->assertNull($first['coa']);
        $this->assertSame('#1 of 2 listings', $table['rows'][1]['rank']['label']);
        $this->assertSame('See all 3 Glow Labs listings', $table['all_label']);
        $this->assertSame(PriceTable::FOOTNOTE, $table['footnote']);
        $this->assertSame(3, $page['listing_count']);

        // Similar vendors: same country, closest listing count first.
        $similar = $page['similar'];
        $this->assertSame('Glow Labs compared with similar US vendors', $similar['heading']);
        $this->assertSame(['Glow Labs', 'Beta Peptides', 'Alpha Research'], array_column($similar['rows'], 'name'));
        $this->assertSame([true, false, false], array_column($similar['rows'], 'self'));
        $this->assertSame([3, 2, 1], array_column($similar['rows'], 'listings'));
        $this->assertSame(['$45.00', '$48.00', '$48.00'], array_column($similar['rows'], 'reference'));
        $this->assertSame(['10% off', '20% off', null], array_column($similar['rows'], 'code'));
        $this->assertSame([2021, null, null], array_column($similar['rows'], 'since'));
        $this->assertSame(['Unopened vials within 30 days', null, null], array_column($similar['rows'], 'returns'));
        $this->assertSame('/brand/beta-peptides', $similar['rows'][1]['url']);
        $this->assertSame('BPC-157 10mg with code', $similar['reference_heading']);
        // Maple Labs (Canada) is not a similar vendor, but it lists the product.
        $this->assertSame(['label' => 'Compare BPC-157 10mg across all 4 vendors', 'url' => '/compare/bpc-157'], $similar['compare']);

        // Reputation: a card per source that counts.
        $reputation = $page['reputation'];
        $this->assertSame(['Peptidemap', 'Trustpilot'], array_column($reputation['cards'], 'name'));
        $this->assertSame(['4.5', '4.6'], array_column($reputation['cards'], 'rating'));
        $this->assertSame(['2 reviews', '1,250 reviews'], array_column($reputation['cards'], 'reviews'));
        $this->assertSame('Reviewers mention fast shipping and careful packing.', $reputation['summary']);
        $this->assertSame('Checked '.now()->subDays(3)->format('j M Y').'.', $reputation['checked']);
        $this->assertSame(['rating' => '4.5', 'reviews' => '2 reviews'], $page['own_rating']);

        // Imported reviews only from sources that count.
        $this->assertSame(['trustpilot'], array_values(array_unique(array_column($props['externalReviews'], 'source'))));

        // Schema: the rating comes only from Peptidemap's own reviews; the
        // FAQPage is exactly the FAQs shown.
        $organization = $this->schemaNode($props['seo']['schema'], 'Organization');
        $this->assertSame('4.5', $organization['aggregateRating']['ratingValue']);
        $this->assertSame(2, $organization['aggregateRating']['reviewCount']);
        $questions = array_column($props['brand']['faqs'], 'question');
        $this->assertContains('Is Glow Labs reputable?', $questions);
        $this->assertSame($questions, $this->faqQuestions($props['seo']['schema']));

        // Default order: single vials by how many listings share them, then
        // the rest; the ItemList follows the grid.
        $this->assertSame([$glowBpc->id, $glowTb->id, $glowKit->id], array_column($props['products']['data'], 'id'));
        $itemList = $this->schemaNode($props['seo']['schema'], 'ItemList');
        $this->assertStringEndsWith("/{$glowBpc->id}", $itemList['itemListElement'][0]['url']);

        // "Ships internationally" comes from where it ships.
        $this->assertSame(['fast_shipping', 'international'], $props['brand']['usps']);

        $this->assertSame([
            'heading' => 'Is this your company?',
            'text' => 'Add your lab reports and keep your details current from the vendor dashboard.',
            'button' => 'Update this listing',
            'url' => '/become-a-vendor',
        ], $page['company']);
    }

    public function test_an_approved_lab_report_for_a_listing_fills_its_price_row(): void
    {
        [$glow, $glowBpc, $glowTb] = $this->glowLabs();
        $approved = VendorCoa::create([
            'brand_id' => $glow->id,
            'compound' => 'BPC-157 10mg',
            'lab' => 'Janoshik',
            'purity' => '99.1%',
            'tested_on' => now()->subDays(5)->toDateString(),
            'image_path' => 'vendor-coas/'.$glow->id.'/bpc.png',
        ]);
        $approved->forceFill(['product_id' => $glowBpc->id, 'batch' => 'B-77'])->save();
        // Still waiting for review: not shown.
        $waiting = VendorCoa::create([
            'brand_id' => $glow->id,
            'compound' => 'TB-500 5mg',
            'image_path' => 'vendor-coas/'.$glow->id.'/tb.png',
        ]);
        $waiting->forceFill(['product_id' => $glowTb->id, 'status' => 'pending'])->save();

        $table = $this->props('glow-labs')['vendorPage']['price_table'];

        $this->assertSame('Glow Labs prices with code GLOW10, and the latest lab test', $table['heading']);
        $this->assertSame('B-77', $table['rows'][0]['coa']['batch']);
        $this->assertSame('99.1%', $table['rows'][0]['coa']['purity']);
        $this->assertSame('Janoshik', $table['rows'][0]['coa']['lab']);
        $this->assertNull($table['rows'][1]['coa']);
    }

    public function test_missing_or_broken_data_leaves_sections_out(): void
    {
        $brand = Brand::create(['name' => 'Gap Labs', 'slug' => 'gap-labs', 'is_active' => true]);
        $settings = VendorSetting::create([
            'brand_id' => $brand->id,
            'approval_status' => 'approved',
            'status' => 1,
            'location_id' => $this->us->id,
            'usps' => ['international'],
            'trustpilot_url' => 'https://www.trustpilot.com/review/gap.example',
            'reviews_io_url' => 'https://evil.example/reviews',
            'external_rating_avg' => 4.9,
            'external_rating_count' => 500,
            'external_ratings_json' => [
                // No reviews counted.
                'trustpilot' => ['rating' => 4.9, 'count' => 0],
                // A link that is not on Reviews.io.
                'reviews_io' => ['rating' => 4.8, 'count' => 500],
                // No score.
                'google' => ['rating' => 0, 'count' => 12, 'url' => 'https://www.google.com/maps/place/Gap'],
            ],
        ]);
        // Home country only: not "ships internationally".
        $settings->shipsToLocations()->attach([$this->us->id]);
        // Only a 5-vial pack: no single-vial price row.
        $this->listing($brand, $this->bpc, 'BPC-157 10mg 5-pack', 200);
        // A review still waiting for approval, and an imported one from a
        // source that does not count.
        VendorReview::create(['brand_id' => $brand->id, 'user_name' => 'Sam', 'rating' => 5, 'review' => 'Great.', 'status' => 'pending', 'is_approved' => false]);
        ExternalReview::create(['brand_id' => $brand->id, 'source' => 'reviews_io', 'source_review_id' => 'gap-1', 'rating' => 5, 'body' => 'Great.', 'imported_at' => now()]);

        $props = $this->props('gap-labs');
        $page = $props['vendorPage'];

        $this->assertSame(['Gap Labs', 'United States'], $page['trust']['facts']);
        $this->assertSame([], $page['trust']['sources']);
        $this->assertNull($page['trust']['checked']);
        $this->assertNull($page['reputation']);
        $this->assertNull($page['own_rating']);
        $this->assertNull($page['price_table']);
        $this->assertNull($page['similar']);
        $this->assertSame([], $props['externalReviews']);
        $this->assertSame([], $props['brand']['usps']);

        $organization = $this->schemaNode($props['seo']['schema'], 'Organization');
        $this->assertArrayNotHasKey('aggregateRating', $organization);
        $questions = array_column($props['brand']['faqs'], 'question');
        $this->assertNotContains('Is Gap Labs reputable?', $questions);
        $this->assertSame($questions, $this->faqQuestions($props['seo']['schema']));
    }

    public function test_a_vendor_with_nothing_shows_only_its_name_and_the_company_box(): void
    {
        $brand = Brand::create(['name' => 'Empty Co', 'slug' => 'empty-co', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $brand->id]);

        $props = $this->props('empty-co');
        $page = $props['vendorPage'];

        $this->assertSame(['Empty Co'], $page['trust']['facts']);
        $this->assertSame([], $page['trust']['sources']);
        $this->assertNull($page['trust']['checked']);
        $this->assertNull($page['price_table']);
        $this->assertNull($page['similar']);
        $this->assertNull($page['reputation']);
        $this->assertNull($page['own_rating']);
        $this->assertSame(0, $page['listing_count']);
        $this->assertSame([], $props['brand']['faqs']);
        $this->assertNull($this->schemaNode($props['seo']['schema'], 'FAQPage'));
        $this->assertSame('/become-a-vendor', $page['company']['url']);
    }

    public function test_copy_saved_before_the_cleaner_is_cleaned_when_shown(): void
    {
        $brand = Brand::create(['name' => 'Copy Labs', 'slug' => 'copy-labs', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $brand->id]);
        PageContent::create([
            'page_type' => PageContent::BRAND,
            'page_key' => (string) $brand->id,
            'intro_html' => '<ul class="chips"><li>Ships from the US</li><li class="chip-warn" onclick="x()">No lab report yet</li></ul><script>alert(1)</script>',
            'body_html' => '<h2>About Copy Labs</h2><iframe src="https://evil.example"></iframe><p style="color:red">Copy.</p>',
            'faqs' => [['question' => '<b>Where is it based?</b>', 'answer' => '<p>In Austin.</p>']],
        ]);

        $props = $this->props('copy-labs');
        $brandProps = $props['brand'];

        $this->assertStringContainsString('<ul class="chips">', $brandProps['intro_html']);
        $this->assertStringContainsString('class="chip-warn"', $brandProps['intro_html']);
        $this->assertStringNotContainsString('onclick', $brandProps['intro_html']);
        $this->assertStringNotContainsString('<script', $brandProps['intro_html']);
        $this->assertStringContainsString('<h2>About Copy Labs</h2>', $brandProps['body_html']);
        $this->assertStringNotContainsString('<iframe', $brandProps['body_html']);
        $this->assertStringNotContainsString('style=', $brandProps['body_html']);
        $this->assertSame([['question' => 'Where is it based?', 'answer' => 'In Austin.']], $brandProps['faqs']);
        $this->assertSame(['Where is it based?'], $this->faqQuestions($props['seo']['schema']));
    }

    public function test_the_page_template_keeps_the_rules_of_the_spec(): void
    {
        $vue = (string) file_get_contents(base_path('resources/js/Pages/Frontend/BrandProducts.vue'));
        $template = (string) strstr($vue, '<script', true);

        // Mockup labels and the old placeholders never render.
        foreach (['Needs Colin', 'Data fix', 'We can do this now', 'Already on the page', 'No reviews yet', '0.0 / 5', 'Product: BPC-157 5mg'] as $phrase) {
            $this->assertStringNotContainsString($phrase, $template, $phrase);
        }
        // Exactly one H1 element in the page component.
        $this->assertSame(1, substr_count($template, '<h1'));
        // The grid keeps the anchor the price table links to.
        $this->assertStringContainsString('id="all-products"', $template);
        // A vendor with no listings shows no "Products (0)" and no "0 listed".
        $this->assertStringContainsString('<span v-if="products.total > 0" class="ui-mono">({{ products.total }})</span>', $template);
        $this->assertSame(2, substr_count($template, 'v-if="products.total > 0"'));
        // No SSR was added.
        $this->assertFileDoesNotExist(base_path('resources/js/ssr.js'));
        // Shared pagination changes only through its new prop, off by default.
        $start = strpos($template, '<Pagination');
        $this->assertNotFalse($start);
        $tag = substr($template, $start, strpos($template, '/>', $start) - $start);
        $this->assertMatchesRegularExpression('/\swrap\s/', $tag);
        $pagination = (string) file_get_contents(base_path('resources/js/components/Pagination.vue'));
        $this->assertMatchesRegularExpression('/wrap:\s*\{\s*type:\s*Boolean,\s*default:\s*false/', $pagination);
    }

    /** @return array{0: Brand, 1: Product, 2: Product, 3: Product} */
    private function glowLabs(): array
    {
        $glow = Brand::create(['name' => 'Glow Labs', 'slug' => 'glow-labs', 'is_active' => true]);
        $settings = VendorSetting::create([
            'brand_id' => $glow->id,
            'approval_status' => 'approved',
            'status' => 1,
            'location_id' => $this->us->id,
            'coupon_code' => 'GLOW10',
            'coupon_discount_percent' => 10,
            'founded_year' => 2021,
            'usps' => ['international', 'fast_shipping'],
            'trustpilot_url' => 'https://www.trustpilot.com/review/glow.example',
            'external_ratings_json' => [
                'trustpilot' => [
                    'url' => 'https://www.trustpilot.com/review/glow.example',
                    'platform' => 'Trustpilot',
                    'rating' => 4.6,
                    'count' => 1250,
                    'manual' => true,
                    'last_checked' => now()->subDays(3)->toDateString(),
                ],
            ],
        ]);
        $settings->forceFill([
            'legal_name' => 'Glow Labs LLC',
            'city' => 'Austin',
            'region' => 'Texas',
            'returns_summary' => 'Unopened vials within 30 days',
            'reviews_summary' => 'Reviewers mention fast shipping and careful packing.',
        ])->save();
        $settings->shipsToLocations()->attach([$this->us->id, $this->canada->id]);

        $bpc = $this->listing($glow, $this->bpc, 'BPC-157 10mg', 50, ['last_scraped_at' => now()->subDays(2)->setTime(12, 0)]);
        $tb = $this->listing($glow, $this->tb, 'TB-500 5mg', 40);
        $kit = $this->listing($glow, $this->bpc, 'BPC-157 10mg 5-pack', 200);

        VendorReview::create(['brand_id' => $glow->id, 'user_name' => 'Ana', 'rating' => 5, 'review' => 'Fast.', 'status' => 'approved', 'is_approved' => true]);
        VendorReview::create(['brand_id' => $glow->id, 'user_name' => 'Ben', 'rating' => 4, 'review' => 'Good.', 'status' => 'approved', 'is_approved' => true]);
        // Waiting for approval: does not count.
        VendorReview::create(['brand_id' => $glow->id, 'user_name' => 'Cy', 'rating' => 1, 'review' => 'Slow.', 'status' => 'pending', 'is_approved' => false]);

        ExternalReview::create(['brand_id' => $glow->id, 'source' => 'trustpilot', 'source_review_id' => 'tp-1', 'rating' => 5, 'body' => 'Quick.', 'published_at' => now()->subDays(4), 'imported_at' => now()->subDays(3)]);
        // Reviews.io does not count for this vendor (no link, no score).
        ExternalReview::create(['brand_id' => $glow->id, 'source' => 'reviews_io', 'source_review_id' => 'rio-1', 'rating' => 2, 'body' => 'Hmm.', 'published_at' => now()->subDays(4), 'imported_at' => now()->subDays(3)]);

        return [$glow, $bpc, $tb, $kit];
    }

    /** Two more US vendors and one in Canada. */
    private function otherVendors(): void
    {
        $alpha = Brand::create(['name' => 'Alpha Research', 'slug' => 'alpha-research', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $alpha->id, 'approval_status' => 'approved', 'status' => 1, 'location_id' => $this->us->id]);
        $this->listing($alpha, $this->bpc, 'BPC-157 10mg', 48);

        $beta = Brand::create(['name' => 'Beta Peptides', 'slug' => 'beta-peptides', 'is_active' => true]);
        VendorSetting::create([
            'brand_id' => $beta->id,
            'approval_status' => 'approved',
            'status' => 1,
            'location_id' => $this->us->id,
            'coupon_code' => 'BETA20',
            'coupon_discount_percent' => 20,
        ]);
        $this->listing($beta, $this->bpc, 'BPC-157 10mg', 60);
        $this->listing($beta, $this->tb, 'TB-500 5mg', 45);

        $maple = Brand::create(['name' => 'Maple Labs', 'slug' => 'maple-labs', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $maple->id, 'approval_status' => 'approved', 'status' => 1, 'location_id' => $this->canada->id]);
        $this->listing($maple, $this->bpc, 'BPC-157 10mg', 55);
    }

    /** @param  array<string, mixed>  $extra */
    private function listing(Brand $brand, ProductCategory $category, string $name, float $price, array $extra = []): Product
    {
        // Slugs are unique across the site.
        $slug = Str::slug($name).'-'.$brand->id;
        preg_match('/(\d+)\s*mg/i', $name, $size);

        return Product::create([
            'name' => $name,
            'slug' => $slug,
            'brand_id' => $brand->id,
            'product_category_id' => $category->id,
            'product_type' => 'Peptide',
            'size_mg' => $size[1].'mg',
            'price' => $price,
            'status' => 'active',
            'hidden' => false,
            'product_url' => "https://{$brand->slug}.example/{$slug}",
        ] + $extra);
    }

    /** @return array<string, mixed> */
    private function props(string $slug): array
    {
        return $this->get('/brand/'.$slug)->assertOk()->viewData('page')['props'];
    }

    /** @return array<string, mixed>|null */
    private function schemaNode(array $schema, string $type): ?array
    {
        foreach ($schema as $node) {
            if (($node['@type'] ?? null) === $type) {
                return $node;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function faqQuestions(array $schema): array
    {
        $faq = $this->schemaNode($schema, 'FAQPage');

        return $faq ? array_map(fn ($entity) => $entity['name'], $faq['mainEntity']) : [];
    }
}
