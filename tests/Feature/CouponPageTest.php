<?php

namespace Tests\Feature;

use App\Models\Brand;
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
 * /coupon/{slug} blocks from the agency's Dec 2026 mockup: live sale
 * banner, sourced vendor facts, every price with the code applied,
 * vendor COAs and other vendors' codes.
 */
class CouponPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_prices_show_the_code_applied_most_expensive_first(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'pmap', 10);
        $this->product($brand, 'Tesamorelin', 'Tesamorelin 10mg', 90, '10mg');
        $this->product($brand, 'Tirzepatide', 'GLP-2 TZ 25MG', 100, '3mL');
        $this->product($brand, 'BPC-157', 'Wolverine Blend', 40, null);

        $props = $this->props('/coupon/acme');
        $rows = collect($props['prices'])->keyBy('name');

        $this->assertSame([100.0, 90.0, 40.0], array_column($props['prices'], 'price'));
        $this->assertEquals(90.0, $rows['GLP-2 TZ 25MG']['final_price']);
        $this->assertEquals(10.0, $rows['GLP-2 TZ 25MG']['saves']);
        // The vendor's own label for a GLP compound never gets the pharma
        // name next to it.
        $this->assertNull($rows['GLP-2 TZ 25MG']['compound']);
        $this->assertSame('BPC-157', $rows['Wolverine Blend']['compound']);
        $tesamorelin = collect($props['prices'])->firstWhere('price', 90.0);
        $this->assertEquals(8.1, $tesamorelin['per_mg']);
        $this->assertNotNull($props['pricesChecked']);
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

    public function test_facts_say_where_each_claim_comes_from(): void
    {
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        VendorSetting::where('brand_id', $brand->id)->update([
            'usps' => json_encode(['support_24_7', 'lab_tested', 'high_purity']),
        ]);
        VendorCertificationClaim::create([
            'brand_id' => $brand->id,
            'type' => VendorCertificationClaim::TYPE_TESTING_7X,
            'status' => 'approved',
        ]);

        $facts = $this->props('/coupon/acme')['facts'];

        $this->assertSame(
            ['Independent testing on 7+ compounds', 'Third-party lab tested', '99%+ purity', '24/7 support'],
            array_column($facts, 'title')
        );
        $this->assertSame('Stated by Acme', $facts[1]['detail']);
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
    }

    public function test_admin_uploads_a_coa_that_the_coupon_page_shows(): void
    {
        Storage::fake('public');
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/admin/vendors/'.$brand->id.'/coas', [
                'image' => UploadedFile::fake()->image('coa.png', 600, 800),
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

        $this->actingAs($admin)
            ->delete('/admin/vendors/'.$brand->id.'/coas/'.$coa->id)
            ->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing($coa->image_path);
        $this->assertSame([], $this->props('/coupon/acme')['testing']['coas']);
    }

    public function test_coa_upload_needs_an_image_and_a_compound(): void
    {
        Storage::fake('public');
        $brand = $this->vendor('acme', 'Acme', 'PMAP', 10);

        $this->actingAs($this->admin())
            ->post('/admin/vendors/'.$brand->id.'/coas', [
                'image' => UploadedFile::fake()->create('coa.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors(['image', 'compound']);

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
        return User::create([
            'name' => 'QA Admin',
            'email' => 'qa-coupon-admin@example.test',
            'password' => bcrypt('x'),
            'role' => 'admin',
        ]);
    }
}
