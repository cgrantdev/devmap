<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ScrapingConfig;
use App\Models\User;
use App\Models\VendorSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The admin vendor form had a box for a WooCommerce key but none for its
 * secret, so a key a vendor reissued (Southern Aminos, Dec 2026) could
 * only run with the old, revoked secret. Saving a new key or secret runs
 * the import within a minute; neither is ever sent back to the page.
 */
class VendorWooSecretTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        Http::fake();
    }

    public function test_a_key_and_secret_saved_together_replace_the_pair_and_run_within_a_minute(): void
    {
        [$brand, $config] = $this->wooVendor();

        $this->actingAs($this->admin())
            ->post('/admin/vendors/'.$brand->id, ['name' => 'Acme Peptides', 'api_key' => 'ck_new_key', 'api_secret' => 'cs_new_secret'])
            ->assertSessionHasNoErrors();

        $config->refresh();
        $this->assertSame(['consumer_key' => 'ck_new_key', 'consumer_secret' => 'cs_new_secret'], $config->auth_credentials);
        $this->assertSame(ScrapingConfig::TYPE_WOO_API, $config->type);
        $this->assertFalse($config->next_run_at->isFuture());
        $this->assertSame('ck_new_key', VendorSetting::where('brand_id', $brand->id)->first()->api_key);
        // Saving only schedules the run; it never calls the store itself.
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'acme.example.com'));
    }

    public function test_a_secret_alone_keeps_the_saved_key(): void
    {
        [$brand, $config] = $this->wooVendor();

        $this->actingAs($this->admin())
            ->post('/admin/vendors/'.$brand->id, ['name' => 'Acme Peptides', 'api_secret' => 'cs_new_secret'])
            ->assertSessionHasNoErrors();

        $config->refresh();
        $this->assertSame(['consumer_key' => 'ck_old_key', 'consumer_secret' => 'cs_new_secret'], $config->auth_credentials);
        $this->assertFalse($config->next_run_at->isFuture());
    }

    public function test_a_save_with_blank_boxes_leaves_the_pair_and_the_schedule_alone(): void
    {
        [$brand, $config] = $this->wooVendor();

        $this->actingAs($this->admin())
            ->post('/admin/vendors/'.$brand->id, ['name' => 'Acme Peptides', 'api_key' => '', 'api_secret' => ''])
            ->assertSessionHasNoErrors();

        $config->refresh();
        $this->assertSame(['consumer_key' => 'ck_old_key', 'consumer_secret' => 'cs_old_secret'], $config->auth_credentials);
        $this->assertTrue($config->next_run_at->isFuture());
        $this->assertSame('ck_old_key', VendorSetting::where('brand_id', $brand->id)->first()->api_key);
    }

    public function test_a_secret_is_ignored_for_other_platforms(): void
    {
        $brand = Brand::create(['name' => 'Feed Vendor', 'slug' => 'feed-vendor', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $brand->id, 'api_platform' => 'custom', 'shop_url' => 'https://feed.example.com']);
        $config = ScrapingConfig::create([
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'type' => ScrapingConfig::TYPE_JSON_FEED,
            'products_url' => 'https://feed.example.com/catalog',
            'store_url' => 'https://feed.example.com',
            'selectors' => ['key_param' => 'key'],
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => false,
            'next_run_at' => now()->addDay(),
        ]);

        $this->actingAs($this->admin())
            ->post('/admin/vendors/'.$brand->id, ['name' => 'Feed Vendor', 'api_secret' => 'cs_stray'])
            ->assertSessionHasNoErrors();

        $config->refresh();
        $this->assertSame(ScrapingConfig::TYPE_JSON_FEED, $config->type);
        $this->assertEmpty($config->auth_credentials);
        $this->assertTrue($config->next_run_at->isFuture());
    }

    public function test_the_edit_page_never_shows_the_key_or_secret(): void
    {
        [$brand] = $this->wooVendor();

        $response = $this->actingAs($this->admin())->get('/admin/vendors/'.$brand->id.'/edit');

        $response->assertOk();
        $body = (string) $response->getContent();
        $this->assertFalse(str_contains($body, 'cs_old_secret'), 'edit page echoes the secret');
        $this->assertFalse(str_contains($body, 'ck_old_key'), 'edit page echoes the key');
    }

    /** @return array{0: Brand, 1: ScrapingConfig} */
    private function wooVendor(): array
    {
        $brand = Brand::create(['name' => 'Acme Peptides', 'slug' => 'acme-peptides', 'is_active' => true]);
        VendorSetting::create([
            'brand_id' => $brand->id,
            'api_platform' => 'woocommerce',
            'api_key' => 'ck_old_key',
            'shop_url' => 'https://acme.example.com',
        ]);
        // A refused key waits a day before the next try.
        $config = ScrapingConfig::create([
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'type' => ScrapingConfig::TYPE_WOO_API,
            'products_url' => 'https://acme.example.com',
            'store_url' => 'https://acme.example.com',
            'auth_credentials' => ['consumer_key' => 'ck_old_key', 'consumer_secret' => 'cs_old_secret'],
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => false,
            'next_run_at' => now()->addDay(),
        ]);

        return [$brand, $config];
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'QA Admin',
            'email' => 'qa-woo-secret-admin@example.test',
            'password' => bcrypt('x'),
            'role' => 'admin',
        ]);
    }
}
