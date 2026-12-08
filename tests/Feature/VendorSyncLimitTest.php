<?php

namespace Tests\Feature;

use App\Jobs\RunWooCommerceIngestJob;
use App\Jobs\RunWooStoreIngestJob;
use App\Models\Brand;
use App\Models\ScrapingConfig;
use App\Models\User;
use App\Models\VendorSetting;
use App\Services\IngestionService;
use App\Support\VendorSyncLimit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Each vendor is synced at most once in 24 hours, whatever starts the
 * sync (Colin, Dec 9 2026: "make sure 100% that the API call is once a
 * day, for everyone").
 */
class VendorSyncLimitTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_09_100000_vendor_sync_once_a_day.php';

    protected function tearDown(): void
    {
        VendorSyncLimit::resetReady();
        parent::tearDown();
    }

    public function test_a_vendor_gets_one_fetch_in_24_hours(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 05:00:30'));
        $key = VendorSyncLimit::keyForBrand(7);

        $this->assertTrue(VendorSyncLimit::claim($key, 'purgo:sync'));
        $this->assertFalse(VendorSyncLimit::claim($key, 'woo_api import, config #1'));
        $this->assertEquals(Carbon::parse('2026-12-10 05:00:00'), VendorSyncLimit::nextAllowedAt($key));

        $this->travelTo(Carbon::parse('2026-12-10 04:59:59'));
        $this->assertFalse(VendorSyncLimit::claim($key, 'purgo:sync'));

        // Yesterday's run started at 05:00:30; a few seconds earlier today
        // is still the next day's run.
        $this->travelTo(Carbon::parse('2026-12-10 05:00:02'));
        $this->assertTrue(VendorSyncLimit::claim($key, 'purgo:sync'));
        $this->assertFalse(VendorSyncLimit::claim($key, 'purgo:sync'));

        $this->assertTrue(VendorSyncLimit::claim(VendorSyncLimit::keyForBrand(8), 'purgo:sync'), 'each vendor has its own day');
    }

    public function test_a_second_run_the_same_day_sends_nothing_and_waits_for_its_slot(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 05:00:10'));
        $brand = Brand::create(['name' => 'Acme Peptides', 'slug' => 'acme-peptides', 'is_active' => true]);
        $woo = $this->config($brand, ScrapingConfig::TYPE_WOO_API);
        $store = $this->config($brand, ScrapingConfig::TYPE_WOO_STORE);
        $this->fakeWooApi();

        (new RunWooCommerceIngestJob($woo))->handle(app(IngestionService::class));
        $sent = count(Http::recorded());
        $this->assertGreaterThan(0, $sent);
        $this->assertNull($woo->fresh()->last_error);

        // "Run now" an hour later, and a second importer for the same vendor.
        $this->travelTo(Carbon::parse('2026-12-09 06:00:00'));
        $woo->refresh();
        (new RunWooCommerceIngestJob($woo))->handle(app(IngestionService::class));
        $store->forceFill(['next_run_at' => now()->addDay()])->save();
        (new RunWooStoreIngestJob($store->fresh()))->handle(app(IngestionService::class));

        $this->assertCount($sent, Http::recorded(), 'nothing more was sent to the vendor');
        $skipped = $store->fresh();
        $this->assertStringStartsWith('Not run: Acme Peptides was already synced', $skipped->last_error);
        $this->assertEquals(Carbon::parse('2026-12-10 05:00:00'), $skipped->next_run_at, 'moved to the first minute it may run');
        $this->assertSame(0, (int) $skipped->error_count);

        $this->travelTo(Carbon::parse('2026-12-10 05:00:00'));
        (new RunWooCommerceIngestJob($woo->fresh()))->handle(app(IngestionService::class));
        $this->assertGreaterThan($sent, count(Http::recorded()), 'the next day runs');
    }

    public function test_the_run_now_button_says_when_the_next_sync_can_run(): void
    {
        Queue::fake();
        $brand = Brand::create(['name' => 'Acme Peptides', 'slug' => 'acme-peptides', 'is_active' => true]);
        $config = $this->config($brand, ScrapingConfig::TYPE_WOO_API);
        $admin = User::create(['name' => 'QA Admin', 'email' => 'qa-sync-admin@example.test', 'password' => bcrypt('x'), 'role' => 'admin']);

        $this->actingAs($admin)->post('/admin/vendors/'.$brand->id.'/scrape')->assertRedirect();
        Queue::assertPushed(RunWooCommerceIngestJob::class, 1);

        VendorSyncLimit::claim(VendorSyncLimit::keyForConfig($config), 'woo_api import, config #'.$config->id);
        $this->actingAs($admin)->post('/admin/vendors/'.$brand->id.'/scrape')
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'already synced in the last 24 hours'));
        $this->actingAs($admin)->post('/admin/product-scraping/'.$config->id.'/scrape')
            ->assertRedirect()
            ->assertSessionHas('error');

        Queue::assertPushed(RunWooCommerceIngestJob::class, 1);
    }

    public function test_a_daily_sync_command_fetches_nothing_the_second_time(): void
    {
        $brand = Brand::create(['name' => 'Vistara Labs', 'slug' => 'vistara-labs', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $brand->id, 'approval_status' => 'approved', 'status' => 1]);
        Http::fake(['*' => Http::response('<html><body></body></html>', 200)]);

        $this->artisan('vistara:sync', ['--dry-run' => true])->run();
        $sent = count(Http::recorded());
        $this->assertGreaterThan(0, $sent);

        $this->artisan('vistara:sync', ['--dry-run' => true])
            ->expectsOutputToContain('already synced')
            ->assertSuccessful();
        $this->assertCount($sent, Http::recorded());
    }

    public function test_hourly_means_daily(): void
    {
        // Whole seconds: the datetime cast drops microseconds.
        $this->travelTo(Carbon::parse('2026-12-09 05:00:00'));
        foreach (['hourly', null, 'every-minute', 'daily'] as $frequency) {
            $config = new ScrapingConfig(['frequency' => $frequency]);
            $config->calculateNextRunAt();
            $this->assertEquals(now()->addDay(), $config->next_run_at, (string) $frequency);
        }

        $weekly = new ScrapingConfig(['frequency' => 'weekly']);
        $weekly->calculateNextRunAt();
        $this->assertEquals(now()->addWeek(), $weekly->next_run_at);
    }

    public function test_the_migration_rolls_back_and_the_limit_still_holds(): void
    {
        $brand = Brand::create(['name' => 'Acme Peptides', 'slug' => 'acme-peptides', 'is_active' => true]);
        $hourly = $this->config($brand, ScrapingConfig::TYPE_WOO_API, ['frequency' => 'hourly']);
        $migration = require database_path(self::MIGRATION);

        $migration->down();
        $migration->down();
        VendorSyncLimit::resetReady();
        $this->assertFalse(Schema::hasTable('vendor_sync_slots'));

        // Without the table, the cache keeps the same rule.
        $key = VendorSyncLimit::keyForBrand($brand->id);
        $this->assertTrue(VendorSyncLimit::claim($key, 'test'));
        $this->assertFalse(VendorSyncLimit::claim($key, 'test'));
        $this->assertNotNull(VendorSyncLimit::nextAllowedAt($key));

        $migration->up();
        $migration->up();
        $this->assertTrue(Schema::hasTable('vendor_sync_slots'));
        $this->assertSame('daily', $hourly->fresh()->frequency);
        $this->assertSame(0, DB::table('vendor_sync_slots')->count());
    }

    /** @param  array<string, mixed>  $overrides */
    private function config(Brand $brand, string $type, array $overrides = []): ScrapingConfig
    {
        return ScrapingConfig::create(array_merge([
            'vendor_id' => $brand->id,
            'vendor_name' => $brand->name,
            'type' => $type,
            'products_url' => 'https://acme.example.com',
            'store_url' => 'https://acme.example.com',
            'auth_credentials' => ['consumer_key' => 'ck_test', 'consumer_secret' => 'cs_test'],
            'frequency' => 'daily',
            'enabled' => true,
            'auto_promote' => false,
        ], $overrides));
    }

    private function fakeWooApi(): void
    {
        Http::fake([
            'acme.example.com/wp-json/wc/v3/products*' => Http::response([[
                'id' => 101,
                'name' => 'BPC-157 5mg',
                'permalink' => 'https://acme.example.com/product/bpc-157-5mg',
                'regular_price' => '49.99',
                'sale_price' => '',
                'stock_status' => 'instock',
                'short_description' => '',
                'images' => [],
            ]], 200, ['X-WP-TotalPages' => '1']),
            '*' => Http::response([], 200),
        ]);
    }
}
