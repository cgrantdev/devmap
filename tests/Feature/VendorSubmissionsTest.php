<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Location;
use App\Models\User;
use App\Models\VendorCoa;
use App\Models\VendorProfileChange;
use App\Models\VendorPromotion;
use App\Models\VendorSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Sales, COAs and city/region a vendor sends from its dashboard (the
 * Coupon page, COAs and Location pages; the forms post to
 * /vendor/coupon-page/*), and
 * Julia's /admin/vendor-submissions queue (Colin, Dec 4 2026: "Vendors
 * submit, Julia approves"). Nothing reaches the coupon page unapproved.
 */
class VendorSubmissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_vendor_sale_shows_only_after_approval(): void
    {
        [$brand, $vendor] = $this->vendor();

        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/sales', [
                'title' => '25% off sitewide',
                'percent' => 25,
                'ends_at' => now('America/New_York')->addDays(5)->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasNoErrors();

        $promo = VendorPromotion::where('brand_id', $brand->id)->firstOrFail();
        $this->assertSame('pending', $promo->status);
        $this->assertFalse($promo->is_active);
        $this->assertSame([], $this->couponProps()['sales']);

        $this->actingAs($this->admin())
            ->post('/admin/vendor-submissions/sale/'.$promo->id.'/approve')
            ->assertSessionHasNoErrors();

        $this->assertSame('approved', $promo->fresh()->status);
        $sales = $this->couponProps()['sales'];
        $this->assertCount(1, $sales);
        $this->assertSame('25% off sitewide', $sales[0]['title']);

        // The vendor can end it early without review.
        $this->actingAs($vendor)
            ->delete('/vendor/coupon-page/sales/'.$promo->id)
            ->assertSessionHasNoErrors();
        $this->assertSame([], $this->couponProps()['sales']);
    }

    public function test_a_sale_must_end_in_the_future(): void
    {
        [, $vendor] = $this->vendor();

        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/sales', [
                'title' => 'Old sale',
                'ends_at' => now('America/New_York')->subDay()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('ends_at');

        $this->assertSame(0, VendorPromotion::count());
    }

    public function test_a_rejection_needs_a_note_that_the_vendor_sees(): void
    {
        [$brand, $vendor] = $this->vendor();
        $this->actingAs($vendor)->post('/vendor/coupon-page/sales', [
            'title' => 'Half off everything',
            'ends_at' => now('America/New_York')->addDays(2)->format('Y-m-d\TH:i'),
        ]);
        $promo = VendorPromotion::where('brand_id', $brand->id)->firstOrFail();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/admin/vendor-submissions/sale/'.$promo->id.'/reject')
            ->assertSessionHasErrors('note');
        $this->actingAs($admin)
            ->post('/admin/vendor-submissions/sale/'.$promo->id.'/reject', ['note' => 'Your store does not show this sale.'])
            ->assertSessionHasNoErrors();

        $this->assertSame('rejected', $promo->fresh()->status);
        $sale = $this->actingAs($vendor)->get('/vendor/coupon-page')
            ->assertOk()->viewData('page')['props']['sales'][0];
        $this->assertSame('rejected', $sale['state']);
        $this->assertSame('Your store does not show this sale.', $sale['review_note']);
        $this->assertSame([], $this->couponProps()['sales']);
    }

    public function test_a_vendor_coa_shows_only_after_approval_and_can_be_a_pdf(): void
    {
        Storage::fake('public');
        [$brand, $vendor] = $this->vendor();

        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/coas', [
                'file' => UploadedFile::fake()->create('coa.pdf', 200, 'application/pdf'),
                'compound' => 'BPC-157 10mg',
                'lab' => 'Janoshik',
            ])
            ->assertSessionHasNoErrors();

        $coa = VendorCoa::where('brand_id', $brand->id)->firstOrFail();
        $this->assertSame('pending', $coa->status);
        $this->assertNull($coa->image_path);
        Storage::disk('public')->assertExists($coa->file_path);
        $this->assertSame([], $this->couponProps()['testing']['coas']);

        $this->actingAs($this->admin())
            ->post('/admin/vendor-submissions/coa/'.$coa->id.'/approve')
            ->assertSessionHasNoErrors();

        $card = $this->couponProps()['testing']['coas'][0];
        $this->assertTrue($card['is_pdf']);
        $this->assertNull($card['image_url']);
        $this->assertStringEndsWith($coa->file_path, $card['file_url']);
    }

    public function test_a_coa_must_be_an_image_or_a_pdf(): void
    {
        Storage::fake('public');
        [, $vendor] = $this->vendor();

        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/coas', [
                'file' => UploadedFile::fake()->create('coa.txt', 10, 'text/plain'),
                'compound' => 'BPC-157 10mg',
            ])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, VendorCoa::count());
    }

    public function test_a_coa_and_its_picture_fit_under_the_upload_cap(): void
    {
        Storage::fake('public');
        [, $vendor] = $this->vendor();

        // 4.5 MB (4608 KB), under nginx's 5 MB request limit.
        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/coas', [
                'file' => UploadedFile::fake()->create('coa.pdf', 4700, 'application/pdf'),
                'compound' => 'BPC-157 10mg',
            ])
            ->assertSessionHasErrors('file');

        // Each fits alone; together they do not.
        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/coas', [
                'file' => UploadedFile::fake()->create('coa.pdf', 4000, 'application/pdf'),
                'thumbnail' => UploadedFile::fake()->image('first-page.png', 600, 800)->size(700),
                'compound' => 'BPC-157 10mg',
            ])
            ->assertSessionHasErrors('thumbnail');

        $this->assertSame(0, VendorCoa::count());
    }

    public function test_an_approved_city_shows_on_the_coupon_page(): void
    {
        [$brand, $vendor] = $this->vendor();
        $us = Location::firstOrCreate(['name' => 'United States']);
        $settings = VendorSetting::where('brand_id', $brand->id)->firstOrFail();
        $settings->forceFill(['location_id' => $us->id])->save();
        $settings->shipsToLocations()->attach([$us->id]);

        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/location', ['city' => 'Austin', 'region' => 'Texas'])
            ->assertSessionHasNoErrors();

        $this->assertContains(
            ['title' => 'Ships to the United States', 'detail' => 'Based in the United States'],
            $this->couponProps()['facts']
        );

        $change = VendorProfileChange::where('brand_id', $brand->id)->firstOrFail();
        $this->actingAs($this->admin())
            ->post('/admin/vendor-submissions/location/'.$change->id.'/approve')
            ->assertSessionHasNoErrors();

        $props = $this->couponProps();
        $this->assertContains(['title' => 'Ships to the United States', 'detail' => 'Based in Austin, Texas'], $props['facts']);
        $this->assertSame('Austin, Texas, United States', $props['about']['based_in']);
    }

    public function test_a_vendor_cannot_remove_another_vendors_coa(): void
    {
        Storage::fake('public');
        [$brand] = $this->vendor();
        [, $other] = $this->vendor('other', 'Other Labs');
        $coa = VendorCoa::create([
            'brand_id' => $brand->id,
            'compound' => 'BPC-157 10mg',
            'image_path' => 'vendor-coas/'.$brand->id.'/coa.png',
        ]);

        $this->actingAs($other)
            ->delete('/vendor/coupon-page/coas/'.$coa->id)
            ->assertNotFound();

        $this->assertNotNull($coa->fresh());
    }

    public function test_the_agency_cannot_open_the_queue(): void
    {
        $agency = User::create([
            'name' => 'Agency',
            'email' => 'agency@example.test',
            'password' => bcrypt('x'),
            'role' => 'seo_agency',
        ]);
        // Admin routes need a verified email from everyone but admins.
        $agency->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($agency)->get('/admin/vendor-submissions')->assertForbidden();
    }

    /** Colin, Dec 9 2026: they used to share the coupon page. */
    public function test_coas_location_and_business_details_each_have_their_own_page(): void
    {
        [$brand, $vendor] = $this->vendor();
        VendorSetting::where('brand_id', $brand->id)->update(['city' => 'Austin', 'region' => 'Texas', 'legal_name' => 'Acme Labs LLC']);
        $this->actingAs($vendor);

        $this->get('/vendor/coupon-page')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Vendor/CouponPage')
            ->has('sales', 0)
            ->missing('coas')
            ->missing('location')
            ->missing('details'));
        $this->get('/vendor/coas')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Vendor/Coas')
            ->where('ready', true)
            ->where('brand.page_url', '/coupon/acme')
            ->has('coas', 0)
            ->has('coaProducts'));
        $this->get('/vendor/location')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Vendor/Location')
            ->where('location.city', 'Austin')
            ->where('location.region', 'Texas'));
        $this->get('/vendor/business-details')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Vendor/BusinessDetails')
            ->where('ready', true)
            ->where('details.legal_name', 'Acme Labs LLC'));

        // The forms on those pages post to the same routes as before.
        $this->from('/vendor/location')
            ->post('/vendor/coupon-page/location', ['city' => 'Dallas', 'region' => 'Texas'])
            ->assertRedirect('/vendor/location');
        $this->assertSame(['city' => 'Dallas', 'region' => 'Texas'], VendorProfileChange::where('brand_id', $brand->id)->sole()->changes);
    }

    /** @return array<string, mixed> */
    private function couponProps(string $slug = 'acme'): array
    {
        return $this->get('/coupon/'.$slug)->assertOk()->viewData('page')['props'];
    }

    /** @return array{0: Brand, 1: User} */
    private function vendor(string $slug = 'acme', string $name = 'Acme'): array
    {
        $user = User::create([
            'name' => $name,
            'email' => $slug.'@example.test',
            'password' => bcrypt('x'),
            'role' => 'vendor',
        ]);
        // email_verified_at is not fillable; vendor routes need a verified email.
        $user->forceFill(['email_verified_at' => now()])->save();

        $brand = Brand::create(['name' => $name, 'slug' => $slug, 'is_active' => true]);
        $brand->user_id = $user->id;
        $brand->save();
        VendorSetting::create([
            'brand_id' => $brand->id,
            'approval_status' => 'approved',
            'status' => 1,
            'coupon_code' => 'PMAP',
            'coupon_discount_percent' => 10,
        ]);

        return [$brand, $user];
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Julia',
            'email' => 'julia@example.test',
            'password' => bcrypt('x'),
            'role' => 'admin',
        ]);
    }
}
