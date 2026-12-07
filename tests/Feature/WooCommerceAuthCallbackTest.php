<?php

namespace Tests\Feature;

use App\Jobs\RunWooCommerceIngestJob;
use App\Models\Brand;
use App\Models\ScrapingConfig;
use App\Models\User;
use App\Models\VendorSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The WooCommerce auth callback is public. Until Dec 2026 it trusted the
 * user_id in the body (the raw vendor id), so anyone could set any
 * vendor's keys, swap its importer to woo_api and start a sync of the
 * vendor's store on every post. It now takes only a one-time token minted
 * by the admin Connect button, and never logs the keys.
 */
class WooCommerceAuthCallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
    }

    public function test_a_forged_callback_is_refused_and_changes_nothing(): void
    {
        $brand = $this->vendor();
        $forgedIds = [(string) $brand->id, $brand->id, Str::random(40), 'not-a-token', ['x']];

        foreach ($forgedIds as $userId) {
            $this->postJson('/api/woo-auth-callback', $this->payload($userId, 'ck_test_forged', 'cs_test_forged'))
                ->assertForbidden();
        }

        $setting = VendorSetting::where('brand_id', $brand->id)->first();
        $this->assertNull($setting->api_key);
        $this->assertNotSame('woocommerce', $setting->api_platform);
        $config = ScrapingConfig::where('vendor_id', $brand->id)->sole();
        $this->assertSame(ScrapingConfig::TYPE_JSON_LD, $config->type);
        $this->assertEmpty($config->auth_credentials);
        Queue::assertNothingPushed();
    }

    public function test_a_valid_token_saves_both_keys_encrypted_and_queues_one_sync(): void
    {
        $brand = $this->vendor(withImporter: false);
        $token = $this->connect($brand);

        $this->postJson('/api/woo-auth-callback', $this->payload($token, 'ck_test', 'cs_test'))
            ->assertOk();

        $setting = VendorSetting::where('brand_id', $brand->id)->first();
        $this->assertSame('woocommerce', $setting->api_platform);
        $this->assertSame('ck_test', $setting->api_key);
        $config = ScrapingConfig::where('vendor_id', $brand->id)->sole();
        $this->assertSame(ScrapingConfig::TYPE_WOO_API, $config->type);
        $this->assertSame(['consumer_key' => 'ck_test', 'consumer_secret' => 'cs_test'], $config->auth_credentials);

        // Encrypted at rest: the raw columns never hold either key.
        $rawKey = (string) DB::table('vendor_settings')->where('brand_id', $brand->id)->value('api_key');
        $this->assertStringNotContainsString('ck_test', $rawKey);
        $this->assertSame('ck_test', Crypt::decryptString($rawKey));
        $rawCreds = (string) DB::table('scraping_configs')->where('vendor_id', $brand->id)->value('auth_credentials');
        $this->assertStringNotContainsString('ck_test', $rawCreds);
        $this->assertStringNotContainsString('cs_test', $rawCreds);

        Queue::assertPushed(RunWooCommerceIngestJob::class, 1);
        // A new importer starts with no next run. The callback claims the
        // first one, so the scheduler does not start a second run behind it.
        $this->assertNotNull($config->next_run_at);
        $this->assertTrue($config->next_run_at->isFuture());
    }

    public function test_a_token_works_once_and_the_secret_never_reaches_the_log(): void
    {
        $brand = $this->vendor();
        $token = $this->connect($brand);
        Log::spy();

        $this->postJson('/api/woo-auth-callback', $this->payload($token, 'ck_test', 'cs_test'))
            ->assertOk();
        $this->postJson('/api/woo-auth-callback', $this->payload($token, 'ck_test_replay', 'cs_test_replay'))
            ->assertForbidden();

        $config = ScrapingConfig::where('vendor_id', $brand->id)->sole();
        $this->assertSame(ScrapingConfig::TYPE_WOO_API, $config->type);
        $this->assertSame(['consumer_key' => 'ck_test', 'consumer_secret' => 'cs_test'], $config->auth_credentials);
        $this->assertSame('ck_test', VendorSetting::where('brand_id', $brand->id)->first()->api_key);
        Queue::assertPushed(RunWooCommerceIngestJob::class, 1);

        Log::shouldHaveReceived('info', fn ($message, $context = []) => (int) ($context['vendor_id'] ?? 0) === (int) $brand->id);
        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $level) {
            Log::shouldNotHaveReceived($level, fn (...$args) => $this->mentionsKeys($args));
        }
    }

    /** The admin Connect button; returns the token sent as user_id. */
    private function connect(Brand $brand): string
    {
        $response = $this->actingAs($this->admin())->get('/admin/vendors/'.$brand->id.'/woo-connect');

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://acme.example.com/wc-auth/v1/authorize?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}$/', $query['user_id']);
        $this->assertNotSame((string) $brand->id, $query['user_id']);

        // WooCommerce's server posts the callback with no session.
        $this->app['auth']->forgetGuards();

        return $query['user_id'];
    }

    private function payload(mixed $userId, string $key, string $secret): array
    {
        return [
            'key_id' => 7,
            'user_id' => $userId,
            'consumer_key' => $key,
            'consumer_secret' => $secret,
            'key_permissions' => 'read',
        ];
    }

    private function mentionsKeys(array $args): bool
    {
        $text = (string) json_encode($args, JSON_PARTIAL_OUTPUT_ON_ERROR);

        return str_contains($text, 'ck_test') || str_contains($text, 'cs_test');
    }

    /** A vendor with no WooCommerce keys, on the JSON-LD importer unless told otherwise. */
    private function vendor(bool $withImporter = true): Brand
    {
        $brand = Brand::create(['name' => 'Acme Peptides', 'slug' => 'acme-peptides', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $brand->id, 'shop_url' => 'https://acme.example.com']);

        if ($withImporter) {
            ScrapingConfig::create([
                'vendor_id' => $brand->id,
                'vendor_name' => $brand->name,
                'type' => ScrapingConfig::TYPE_JSON_LD,
                'products_url' => 'https://acme.example.com/shop',
                'store_url' => 'https://acme.example.com',
                'frequency' => 'daily',
                'enabled' => true,
                'auto_promote' => false,
                'next_run_at' => now()->addHour(),
            ]);
        }

        return $brand;
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'QA Admin',
            'email' => 'qa-woo-callback-admin@example.test',
            'password' => bcrypt('x'),
            'role' => 'admin',
        ]);
    }
}
