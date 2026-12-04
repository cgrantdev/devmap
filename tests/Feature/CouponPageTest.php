<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ExternalReview;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\VendorCertificationClaim;
use App\Models\VendorCoa;
use App\Models\VendorPromotion;
use App\Models\VendorSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * /coupon/{slug} blocks from the agency's Dec 2026 mockup and spec: live
 * sale banner, proof strip, every price with the code applied, vendor
 * COAs and other vendors' codes.
 */
class CouponPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_prices_show_the_code_applied_most_expensive_first(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'pmap', 10);
        $tesamorelin = $this->product($brand, 'Tesamorelin', 'Tesamorelin 10mg', 90, '10mg');
        $this->product($brand, 'Tirzepatide', 'GLP-2 TZ 25MG', 100, '3mL');
        $this->product($brand, 'BPC-157', 'Wolverine Blend', 40, null);
        $tesamorelin->forceFill(['last_scraped_at' => now()->subDays(2)])->save();

        $props = $this->props('/coupon/acme');
        $rows = collect($props['prices'])->keyBy('name');

        $this->assertSame([100.0, 90.0, 40.0], array_column($props['prices'], 'price'));
        // Every row is in the page, so the button says "Show all 3 prices".
        $this->assertSame(3, $props['pricesTotal']);
        $this->assertSame(['GLP-2 TZ 25MG', 'Tesamorelin 10mg', 'Wolverine Blend'], array_column($props['highlights'], 'name'));
        $this->assertEquals(90.0, $rows['GLP-2 TZ 25MG']['final_price']);
        $this->assertEquals(10.0, $rows['GLP-2 TZ 25MG']['saves']);
        // The vendor's own label for a GLP compound never gets the pharma
        // name next to it.
        $this->assertNull($rows['GLP-2 TZ 25MG']['compound']);
        $this->assertSame('BPC-157', $rows['Wolverine Blend']['compound']);
        $this->assertEquals(8.1, collect($props['prices'])->firstWhere('price', 90.0)['per_mg']);
        // Names open the product's page on Peptidemap, not the store.
        $this->assertSame('/product/acme/tesamorelin-10mg-acme/'.$tesamorelin->id, $rows['Tesamorelin 10mg']['url']);
        // The date is the last import, not the last time a row was saved.
        $this->assertSame(now()->subDays(2)->format('M j, Y'), $props['pricesChecked']);
        $this->assertTrue($props['pricesAuto']);
    }

    public function test_hand_entered_prices_get_no_date_and_no_automatic_claim(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $this->product($brand, 'BPC-157', 'BPC-157 10mg', 50, '10mg');

        $props = $this->props('/coupon/acme');

        $this->assertCount(1, $props['prices']);
        $this->assertNull($props['pricesChecked']);
        $this->assertFalse($props['pricesAuto']);
    }

    public function test_a_vendor_sync_command_run_dates_the_prices(): void
    {
        // vistara:sync and the like write products directly and record the
        // run on the vendor, not on each product.
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $this->product($brand, 'BPC-157', 'BPC-157 10mg', 50, '10mg');
        VendorSetting::where('brand_id', $brand->id)->update(['feed_last_synced_at' => now()->subDay()]);

        $props = $this->props('/coupon/acme');

        $this->assertSame(now()->subDay()->format('M j, Y'), $props['pricesChecked']);
        $this->assertTrue($props['pricesAuto']);
    }

    public function test_a_check_by_hand_dates_the_prices_but_never_claims_automatic_updates(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $this->product($brand, 'BPC-157', 'BPC-157 10mg', 50, '10mg')
            ->forceFill(['last_scraped_at' => now()->subDays(40)])->save();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/admin/vendors/'.$brand->id.'/prices-checked')
            ->assertSessionHasNoErrors();

        $props = $this->props('/coupon/acme');
        $this->assertSame(now()->format('M j, Y'), $props['pricesChecked']);
        $this->assertFalse($props['pricesAuto']);

        $state = $this->actingAs($admin)->get('/admin/vendors/'.$brand->id.'/edit')
            ->assertOk()->viewData('page')['props']['priceCheck'];
        $this->assertSame(now()->format('M j, Y'), $state['shown']);
        $this->assertSame('the last check by hand', $state['source']);
        $this->assertSame(now()->subDays(40)->format('M j, Y'), $state['imported']);
        $this->assertNull($state['synced']);

        // Removing it brings back the import's date.
        $this->actingAs($admin)
            ->delete('/admin/vendors/'.$brand->id.'/prices-checked')
            ->assertSessionHasNoErrors();

        $this->assertSame(now()->subDays(40)->format('M j, Y'), $this->props('/coupon/acme')['pricesChecked']);
    }

    public function test_a_newer_import_replaces_a_check_by_hand(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $product = $this->product($brand, 'BPC-157', 'BPC-157 10mg', 50, '10mg');
        VendorSetting::where('brand_id', $brand->id)->update(['prices_confirmed_at' => now()->subDays(5)]);
        $product->forceFill(['last_scraped_at' => now()->subDays(2)])->save();

        $props = $this->props('/coupon/acme');

        $this->assertSame(now()->subDays(2)->format('M j, Y'), $props['pricesChecked']);
        $this->assertTrue($props['pricesAuto']);
    }

    public function test_changing_a_price_by_hand_dates_a_vendor_without_imports(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $product = $this->product($brand, 'BPC-157', 'BPC-157 10mg', 50, '10mg');
        $admin = $this->admin();

        // A save that leaves the prices alone records nothing.
        $this->actingAs($admin)
            ->put('/admin/products/'.$product->id, $this->productForm($product, ['name' => 'BPC-157 10 mg']))
            ->assertSessionHasNoErrors();
        $this->assertNull($this->props('/coupon/acme')['pricesChecked']);

        $this->actingAs($admin)
            ->put('/admin/products/'.$product->id, $this->productForm($product->fresh(), ['price' => 45]))
            ->assertSessionHasNoErrors();

        $props = $this->props('/coupon/acme');
        $this->assertSame(now()->format('M j, Y'), $props['pricesChecked']);
        $this->assertFalse($props['pricesAuto']);
    }

    public function test_a_vendor_changing_its_own_price_dates_its_prices(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $owner = $this->user('vendor');
        $brand->user_id = $owner->id;
        $brand->save();
        $product = $this->product($brand, 'BPC-157', 'BPC-157 10mg', 50, '10mg');

        $this->actingAs($owner)
            ->put('/vendor/products/'.$product->id, ['name' => $product->name, 'price' => 48])
            ->assertSessionHasNoErrors();

        $this->assertSame(now()->format('M j, Y'), $this->props('/coupon/acme')['pricesChecked']);
    }

    public function test_fixing_one_price_never_dates_a_stale_import(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $this->product($brand, 'BPC-157', 'BPC-157 10mg', 50, '10mg')
            ->forceFill(['last_scraped_at' => now()->subDays(40)])->save();
        $product = $this->product($brand, 'TB-500', 'TB-500 5mg', 30, '5mg');

        $this->actingAs($this->admin())
            ->put('/admin/products/'.$product->id, $this->productForm($product, ['price' => 35]))
            ->assertSessionHasNoErrors();

        $this->assertSame(now()->subDays(40)->format('M j, Y'), $this->props('/coupon/acme')['pricesChecked']);
        $this->assertNull(VendorSetting::where('brand_id', $brand->id)->value('prices_confirmed_at'));
    }

    public function test_a_big_catalog_puts_fifty_prices_in_the_page(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        foreach (range(1, 55) as $i) {
            $this->product($brand, 'BPC-157', "BPC-157 Lot {$i}", 10 + $i, '10mg');
        }

        $props = $this->props('/coupon/acme');

        $this->assertCount(50, $props['prices']);
        $this->assertSame(55, $props['pricesTotal']);
        // The same order as the full table: the five cheapest are left out.
        $this->assertEquals(65.0, $props['prices'][0]['price']);
        $this->assertEquals(16.0, $props['prices'][49]['price']);
        // The highlights and the About facts still count every listing.
        $this->assertSame(['BPC-157 Lot 55', 'BPC-157 Lot 54', 'BPC-157 Lot 53'], array_column($props['highlights'], 'name'));
        $this->assertSame(55, $props['about']['catalog']['count']);
        $this->assertEquals(11.0, $props['about']['catalog']['min']);
    }

    public function test_a_code_without_a_percent_has_no_highlights(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', null);
        $this->product($brand, 'BPC-157', 'BPC-157 10mg', 50, '10mg');

        $props = $this->props('/coupon/acme');

        $this->assertCount(1, $props['prices']);
        $this->assertSame([], $props['highlights']);
    }

    public function test_a_live_boost_and_promotion_show_as_sales(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 15);
        // A running boost, swapped in: 15% now, the vendor's own 5% after.
        VendorSetting::where('brand_id', $brand->id)->update([
            'coupon_discount_previous_percent' => 5,
            'coupon_boost_percent' => 15,
            'coupon_boost_expires_at' => now()->addDays(2),
        ]);
        VendorPromotion::create([
            'brand_id' => $brand->id,
            'promo_type' => VendorPromotion::TYPE_NOCODE_SITEWIDE,
            'title' => 'Black Friday sale!',
            'percent' => 20,
            'stacks_with_affiliate' => true,
            'ends_at' => now()->addDay(),
            'is_active' => true,
        ]);
        VendorPromotion::create([
            'brand_id' => $brand->id,
            'promo_type' => VendorPromotion::TYPE_NOCODE_SITEWIDE,
            'title' => 'Ended sale',
            'percent' => 30,
            'ends_at' => now()->subDay(),
            'is_active' => true,
        ]);

        $sales = $this->props('/coupon/acme')['sales'];

        $this->assertCount(2, $sales);
        $this->assertSame('15% off with code PMAP', $sales[0]['title']);
        $this->assertSame('Then the standing 5% offer returns.', $sales[0]['detail']);
        $this->assertNotNull($sales[0]['ends_label']);
        $this->assertSame('Black Friday sale', $sales[1]['title']);
        $this->assertStringContainsString('Stacks with PMAP.', $sales[1]['detail']);
    }

    public function test_proof_strip_shows_only_the_spec_cards_with_their_sources(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $brand->forceFill(['rating_average' => 4.5, 'rating_count' => 3])->save();
        // Imported reviews are not Peptidemap reviews and never move the card.
        ExternalReview::create([
            'brand_id' => $brand->id,
            'source' => 'trustpilot',
            'source_review_id' => 'tp-1',
            'rating' => 1,
            'imported_at' => now(),
        ]);
        VendorSetting::where('brand_id', $brand->id)->update([
            'usps' => json_encode(['support_24_7', 'international', 'coa_per_batch', 'high_purity']),
        ]);
        // An approved 7+ compound testing claim counts as lab testing.
        VendorCertificationClaim::create([
            'brand_id' => $brand->id,
            'type' => VendorCertificationClaim::TYPE_TESTING_7X,
            'status' => 'approved',
        ]);
        $this->shipsTo($brand, ['United States']);

        $facts = $this->props('/coupon/acme')['facts'];

        $this->assertSame(
            ['Peptidemap rating', 'Third-party lab tested', 'COA with every batch', '99%+ purity', 'Ships to the United States'],
            array_column($facts, 'title')
        );
        $this->assertSame('4.5 from 3 reviews', $facts[0]['detail']);
        $this->assertSame('Stated by Acme', $facts[1]['detail']);
    }

    public function test_the_shipping_policy_decides_same_day_shipping(): void
    {
        $says = $this->vendor('says', 'Says Labs', 'PMAP', 10);
        VendorSetting::where('brand_id', $says->id)->update([
            'shipping_info' => 'Same Day Shipping. 2-Day Express Delivery.',
        ]);
        $this->shipsTo($says, ['United States']);

        // Ticked same-day, but the written policy says otherwise.
        $ticks = $this->vendor('ticks', 'Ticks Labs', 'PMAP', 10);
        VendorSetting::where('brand_id', $ticks->id)->update([
            'usps' => json_encode(['same_day_shipping']),
            'shipping_info' => 'Orders ship the next business day.',
        ]);
        $this->shipsTo($ticks, ['United States', 'Canada']);

        $this->assertContains(
            ['title' => 'Same-day shipping', 'detail' => 'Ships to the United States'],
            $this->props('/coupon/says')['facts']
        );
        $ticksFacts = $this->props('/coupon/ticks')['facts'];
        $this->assertNotContains('Same-day shipping', array_column($ticksFacts, 'title'));
        $this->assertContains('Ships to the United States and Canada', array_column($ticksFacts, 'title'));
    }

    public function test_a_code_check_shows_for_thirty_days(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'pmap', 10);
        $agency = $this->user('seo_agency');

        $props = $this->props('/coupon/acme');
        $this->assertNull($props['codeVerified']);
        $this->assertNotContains('Code last verified', array_column($props['facts'], 'title'));

        $this->actingAs($agency)
            ->put('/admin/seo/coupons/'.$brand->id.'/code-check', ['verified_on' => now()->toDateString()])
            ->assertSessionHasNoErrors();

        $setting = VendorSetting::where('brand_id', $brand->id)->firstOrFail();
        $this->assertSame('PMAP', $setting->code_verified_code);

        $props = $this->props('/coupon/acme');
        $today = now()->format('M j, Y');
        $this->assertSame($today, $props['codeVerified']);
        $this->assertSame(['title' => 'Code last verified', 'detail' => $today], $props['facts'][0]);

        $state = $this->actingAs($agency)->get('/admin/seo/coupons/'.$brand->id.'/edit')
            ->assertOk()->viewData('page')['props']['codeCheck'];
        $this->assertTrue($state['showing']);
        $this->assertSame(now()->addDays(30)->format('M j, Y'), $state['until']);

        $this->travel(30)->days();
        $this->assertSame($today, $this->props('/coupon/acme')['codeVerified']);

        $this->travel(1)->days();
        $props = $this->props('/coupon/acme');
        $this->assertNull($props['codeVerified']);
        $this->assertNotContains('Code last verified', array_column($props['facts'], 'title'));
    }

    public function test_a_new_code_never_shows_the_old_check(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/admin/seo/coupons/'.$brand->id.'/code-check', ['verified_on' => now()->subDays(2)->toDateString()])
            ->assertSessionHasNoErrors();
        VendorSetting::where('brand_id', $brand->id)->update(['coupon_code' => 'NEW20']);

        $this->assertNull($this->props('/coupon/acme')['codeVerified']);
        $state = $this->actingAs($admin)->get('/admin/seo/coupons/'.$brand->id.'/edit')
            ->viewData('page')['props']['codeCheck'];
        $this->assertFalse($state['showing']);
        $this->assertSame('code_changed', $state['hidden_because']);
        $this->assertSame('PMAP', $state['code']);
    }

    public function test_a_code_check_cannot_be_future_dated_and_can_be_cleared(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/admin/seo/coupons/'.$brand->id.'/code-check', ['verified_on' => now()->addDays(3)->toDateString()])
            ->assertSessionHasErrors('verified_on');
        $this->assertNull(VendorSetting::where('brand_id', $brand->id)->value('code_verified_at'));

        $this->actingAs($admin)
            ->put('/admin/seo/coupons/'.$brand->id.'/code-check', ['verified_on' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)
            ->put('/admin/seo/coupons/'.$brand->id.'/code-check', ['verified_on' => null])
            ->assertSessionHasNoErrors();

        $setting = VendorSetting::where('brand_id', $brand->id)->firstOrFail();
        $this->assertNull($setting->code_verified_at);
        $this->assertNull($setting->code_verified_code);
        $this->assertNull($this->props('/coupon/acme')['codeVerified']);
    }

    public function test_with_few_vendors_more_codes_list_all_the_others_biggest_discount_first(): void
    {
        $this->vendor('acme', 'Acme', 'PMAP', 10);
        $this->vendor('small', 'Small Labs', 'PMAP', 10);
        $this->vendor('big', 'Big Labs', 'BIG40', 40);
        $this->vendor('plain', 'Plain Labs', 'PLAIN', null);
        // No coupon page, so never linked.
        $this->vendor('nocode', 'No Code Labs', null, 30);
        $this->vendor('closed', 'Closed Labs', 'GONE50', 50)->update(['is_active' => false]);

        $more = $this->props('/coupon/acme')['moreCodes'];

        $this->assertSame(['big', 'small', 'plain'], array_column($more, 'slug'));
        $this->assertSame('PLAIN', $more[2]['code']);
        $this->assertNull($more[2]['percent']);
        $this->assertSame(40, $more[0]['percent']);
    }

    public function test_more_codes_pick_four_others_per_page_and_link_every_page(): void
    {
        $slugs = [];
        foreach (range(1, 13) as $i) {
            $slugs[] = $this->vendor("labs-{$i}", "Labs {$i}", "CODE{$i}", $i === 7 ? null : $i * 3)->slug;
        }
        $this->vendor('nocode', 'No Code Labs', null, 30);

        $linkedFrom = array_fill_keys($slugs, 0);
        $sets = [];
        foreach ($slugs as $slug) {
            $more = $this->props('/coupon/'.$slug)['moreCodes'];
            $picked = array_column($more, 'slug');

            $this->assertCount(4, array_unique($picked), $slug);
            $this->assertNotContains($slug, $picked);
            $this->assertSame([], array_diff($picked, $slugs));
            // Fixed per page: the same four on the next visit.
            $this->assertSame($more, $this->props('/coupon/'.$slug)['moreCodes']);
            // Biggest discount first; a code without a % last.
            $percents = array_map(fn ($m) => $m['percent'] ?? -1, $more);
            $sorted = $percents;
            rsort($sorted);
            $this->assertSame($sorted, $percents, $slug);

            foreach ($picked as $p) {
                $linkedFrom[$p]++;
            }
            $sorted = $picked;
            sort($sorted);
            $sets[] = implode(',', $sorted);
        }

        // Every coupon page is linked from four others (the spec asks for
        // three or more), and the pages do not all show the same four.
        $this->assertSame(array_fill_keys($slugs, 4), $linkedFrom);
        $this->assertCount(13, array_unique($sets));
    }

    public function test_admin_uploads_a_coa_that_the_coupon_page_shows(): void
    {
        Storage::fake('public');
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/admin/vendors/'.$brand->id.'/coas', [
                'file' => UploadedFile::fake()->image('coa.png', 600, 800),
                'compound' => 'BPC-157 10mg',
                'lab' => 'Janoshik',
                'purity' => '99.4%',
                'tested_on' => '2026-11-20',
            ])
            ->assertSessionHasNoErrors();

        $coa = VendorCoa::where('brand_id', $brand->id)->firstOrFail();
        Storage::disk('public')->assertExists($coa->image_path);

        $testing = $this->props('/coupon/acme')['testing'];
        $this->assertSame('BPC-157 10mg', $testing['coas'][0]['compound']);
        $this->assertSame('Janoshik', $testing['coas'][0]['lab']);
        $this->assertSame('Nov 20, 2026', $testing['coas'][0]['tested_on_label']);
        // An image opens itself; an admin upload is live at once.
        $this->assertSame($testing['coas'][0]['image_url'], $testing['coas'][0]['file_url']);
        $this->assertFalse($testing['coas'][0]['is_pdf']);
        $this->assertSame('approved', $coa->status);

        $this->actingAs($admin)
            ->delete('/admin/vendors/'.$brand->id.'/coas/'.$coa->id)
            ->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing($coa->image_path);
        $this->assertSame([], $this->props('/coupon/acme')['testing']['coas']);
    }

    public function test_coa_upload_needs_an_image_or_pdf_and_a_compound(): void
    {
        Storage::fake('public');
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);

        $this->actingAs($this->admin())
            ->post('/admin/vendors/'.$brand->id.'/coas', [])
            ->assertSessionHasErrors(['file', 'compound']);
        $this->actingAs($this->admin())
            ->post('/admin/vendors/'.$brand->id.'/coas', [
                'file' => UploadedFile::fake()->create('coa.txt', 10, 'text/plain'),
                'compound' => 'BPC-157 10mg',
            ])
            ->assertSessionHasErrors(['file']);

        $this->assertSame(0, VendorCoa::count());
    }

    /** @return array<string, mixed> */
    private function props(string $url): array
    {
        return $this->get($url)->assertOk()->viewData('page')['props'];
    }

    private function vendor(string $slug, string $name, ?string $code, ?int $percent): Brand
    {
        $brand = Brand::create(['name' => $name, 'slug' => $slug, 'is_active' => true]);
        VendorSetting::create([
            'brand_id' => $brand->id,
            'approval_status' => 'approved',
            'status' => 1,
            'coupon_code' => $code,
            'coupon_discount_percent' => $percent,
        ]);

        return $brand;
    }

    /** @param  list<string>  $countries */
    private function shipsTo(Brand $brand, array $countries): void
    {
        $ids = array_map(fn (string $c) => Location::firstOrCreate(['name' => $c])->id, $countries);
        VendorSetting::where('brand_id', $brand->id)->firstOrFail()->shipsToLocations()->attach($ids);
    }

    private function product(Brand $brand, string $compound, string $name, float $price, ?string $size): Product
    {
        $category = ProductCategory::firstOrCreate(
            ['slug' => strtolower($compound)],
            ['name' => $compound, 'is_active' => true]
        );

        return Product::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)).'-'.$brand->slug,
            'brand_id' => $brand->id,
            'product_category_id' => $category->id,
            'price' => $price,
            'size_mg' => $size,
            'status' => 'active',
            'hidden' => false,
        ]);
    }

    /**
     * The admin product form as it would be sent back for $product, with
     * $changes on top.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function productForm(Product $product, array $changes = []): array
    {
        return array_merge([
            'name' => $product->name,
            'brand_id' => $product->brand_id,
            'product_category_id' => $product->product_category_id,
            'price' => $product->price,
            'discount_price' => $product->discount_price,
            'size_mg' => $product->size_mg,
        ], $changes);
    }

    private function admin(): User
    {
        return $this->user('admin');
    }

    private function user(string $role): User
    {
        $user = User::create([
            'name' => 'QA '.$role,
            'email' => 'qa-coupon-'.$role.'@example.test',
            'password' => bcrypt('x'),
            'role' => $role,
        ]);
        // Admin routes need a verified email from everyone but admins.
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}
