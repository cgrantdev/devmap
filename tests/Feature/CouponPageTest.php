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

    public function test_more_codes_list_other_approved_vendors_biggest_discount_first(): void
    {
        $this->vendor('acme', 'Acme', 'PMAP', 10);
        $this->vendor('small', 'Small Labs', 'PMAP', 10);
        $this->vendor('big', 'Big Labs', 'BIG40', 40);
        $this->vendor('plain', 'Plain Labs', 'PLAIN', null);
        $pending = $this->vendor('pending', 'Pending Labs', 'P50', 50);
        VendorSetting::where('brand_id', $pending->id)->update(['approval_status' => 'pending']);

        $more = $this->props('/coupon/acme')['moreCodes'];

        $this->assertSame(['big', 'small', 'plain'], array_column($more, 'slug'));
        $this->assertSame('PLAIN', $more[2]['code']);
        $this->assertNull($more[2]['percent']);

        // Four at most.
        $this->vendor('mid', 'Mid Labs', 'MID20', 20);
        $this->vendor('low', 'Low Labs', 'LOW5', 5);

        $more = $this->props('/coupon/acme')['moreCodes'];

        $this->assertSame(['big', 'mid', 'small', 'low'], array_column($more, 'slug'));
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
