<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\VendorSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Listed on Peptidemap" badges (Dec 2026, asked for by Vistara Labs):
 * logo, "LISTED ON" and www.peptidemap.com, for every vendor; rating
 * badges stay for vendors with reviews.
 */
class VendorBadgeTest extends TestCase
{
    use RefreshDatabase;

    private function vendor(): Brand
    {
        $brand = Brand::create(['name' => 'Acme & Sons', 'slug' => 'acme-sons', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $brand->id, 'approval_status' => 'approved', 'status' => 1, 'coupon_code' => 'PMAP']);

        return $brand;
    }

    public function test_the_default_badge_is_the_listed_card(): void
    {
        $this->vendor();

        $response = $this->get('/badge/acme-sons.svg')->assertOk();
        $svg = $response->getContent();

        $this->assertStringStartsWith('image/svg+xml', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('LISTED ON', $svg);
        $this->assertStringContainsString('www.peptidemap.com', $svg);
        $this->assertStringContainsString('data:image/png;base64,', $svg);
        $this->assertStringContainsString('Acme &amp; Sons: Listed on Peptidemap', $svg);
    }

    public function test_the_pill_comes_in_dark(): void
    {
        $this->vendor();

        $svg = $this->get('/badge/acme-sons.svg?variant=pill&theme=dark')->assertOk()->getContent();

        $this->assertStringContainsString('Listed on </tspan>', $svg);
        $this->assertStringContainsString('www.peptidemap.com', $svg);
        $this->assertStringContainsString('#0B1020', $svg);
    }

    public function test_an_unknown_vendor_gets_the_logo_without_listed_on(): void
    {
        $svg = $this->get('/badge/nobody.svg')->assertOk()->getContent();

        $this->assertStringContainsString('www.peptidemap.com', $svg);
        $this->assertStringNotContainsString('LISTED ON', $svg);
    }

    public function test_rating_badges_still_render_for_existing_embeds(): void
    {
        $this->vendor();

        $svg = $this->get('/badge/acme-sons.svg?variant=horizontal')->assertOk()->getContent();

        $this->assertStringContainsString('No reviews yet', $svg);
    }

    public function test_the_vendor_page_offers_listed_badges_and_the_partner_note(): void
    {
        $this->vendor();

        $props = $this->get('/for-vendors/badge/acme-sons')->assertOk()->viewData('page')['props'];
        $ids = array_column($props['variants'], 'id');

        $this->assertSame(['listed-light', 'listed-dark', 'pill-light', 'pill-dark'], $ids);
        $this->assertStringContainsString('/brand/acme-sons?utm_source=vendor_badge', $props['snippets']['listed-light']);
        $this->assertStringContainsString('Acme &amp; Sons is listed on Peptidemap (www.peptidemap.com)', $props['snippets']['listed-light']);
        $this->assertStringContainsString('.svg?variant=pill&amp;theme=dark', $props['snippets']['pill-dark']);
        $this->assertStringContainsString('orders that use code PMAP', $props['partnerNote']);
    }
}
