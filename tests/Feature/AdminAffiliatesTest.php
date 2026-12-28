<?php

namespace Tests\Feature;

use App\Jobs\SyncAffiliatesJob;
use App\Models\AffiliateConnection;
use App\Models\AffiliateOrder;
use App\Models\AffiliatePayout;
use App\Models\AffiliateStore;
use App\Models\AffiliateVisit;
use App\Models\Brand;
use App\Models\User;
use App\Models\VendorSetting;
use App\Services\Affiliates\GoAffProSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * /admin/affiliates (Dec 24 2026): one login only, fed by GoAffPro.
 */
class AdminAffiliatesTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER = 'owner@example.test';

    private const KEY = 'test-affiliate-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // The client waits when GoAffPro says slow down. Not in tests.
        Sleep::fake();
        config([
            'affiliates.owner_email' => self::OWNER,
            'affiliates.goaffpro.token' => self::KEY,
            'affiliates.goaffpro.base_url' => 'https://goaffpro.test/v1',
        ]);
    }

    // ── Who gets in ────────────────────────────────────────────────

    public function test_the_owner_opens_it(): void
    {
        $this->actingAs($this->owner())
            ->get('/admin/affiliates')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Affiliates/Index')
                ->where('tab', 'overview')
                ->where('configured', true)
                ->where('can_see_affiliates', true)
                ->has('overview.rows', 0));
    }

    public function test_no_other_login_opens_it_or_posts_to_it(): void
    {
        Queue::fake();
        $store = $this->store();
        $brand = $this->vendor('Alpha Peptides', 'alpha-peptides', 'https://alphapeptides.test');

        foreach (['admin', 'admin_viewer', 'seo_agency'] as $role) {
            $user = $this->user($role);

            $this->actingAs($user)->get('/admin/affiliates')->assertForbidden();

            foreach (['sync', 'key', "stores/{$store->id}/sync", "stores/{$store->id}/link"] as $path) {
                $response = $this->actingAs($user)->post("/admin/affiliates/{$path}", ['brand_id' => $brand->id, 'api_key' => 'someone-elses-key']);

                // The view-only rule turns a viewer's writes away first,
                // with a redirect and an error. Everyone else gets a 403.
                $role === 'admin_viewer'
                    ? $response->assertRedirect()->assertSessionHas('error')
                    : $response->assertForbidden();
            }
        }

        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertNull($store->fresh()->brand_id);
        $this->assertSame(0, AffiliateConnection::count());
    }

    public function test_other_admins_do_not_see_the_sidebar_link(): void
    {
        $this->actingAs($this->user('admin'))
            ->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can_see_affiliates', false));
    }

    public function test_the_built_in_login_is_the_default(): void
    {
        // Read the config as a server with nothing set in .env would.
        $name = 'AFFILIATES_OWNER_EMAIL';
        $saved = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
        unset($_ENV[$name], $_SERVER[$name]);
        putenv($name);

        try {
            $this->assertSame('info@peptidemap.com', (require config_path('affiliates.php'))['owner_email']);
        } finally {
            if ($saved[0] !== null) {
                $_ENV[$name] = $saved[0];
            }
            if ($saved[1] !== null) {
                $_SERVER[$name] = $saved[1];
            }
            if ($saved[2] !== false) {
                putenv("{$name}={$saved[2]}");
            }
        }
    }

    public function test_nobody_gets_in_when_no_owner_is_set(): void
    {
        config(['affiliates.owner_email' => null]);

        $this->actingAs($this->owner())->get('/admin/affiliates')->assertForbidden();
        $this->actingAs($this->user('admin'))->get('/admin/affiliates')->assertForbidden();
    }

    public function test_the_owner_email_matches_in_any_case(): void
    {
        config(['affiliates.owner_email' => ' Owner@Example.TEST ']);

        $this->actingAs($this->owner())->get('/admin/affiliates')->assertOk();
    }

    public function test_an_admin_signed_in_as_the_owner_is_refused(): void
    {
        $this->actingAs($this->owner())
            ->withSession(['impersonating_from' => 999])
            ->get('/admin/affiliates')
            ->assertForbidden();
    }

    public function test_an_admin_cannot_impersonate_the_owner(): void
    {
        $owner = $this->owner();

        $this->actingAs($this->user('admin'))
            ->get("/admin/impersonate/{$owner->id}")
            ->assertForbidden();
    }

    public function test_an_admin_cannot_edit_the_owner_login_or_take_its_email(): void
    {
        $owner = $this->owner();
        $admin = $this->user('admin');
        $other = $this->user('vendor');

        // Reset the owner's password.
        $this->actingAs($admin)->put("/admin/users/{$owner->id}", [
            'name' => 'Owner', 'email' => self::OWNER, 'password' => 'new-password', 'role' => 'admin',
        ])->assertForbidden();

        // Free the email, then take it.
        $this->actingAs($admin)->put("/admin/users/{$owner->id}", [
            'name' => 'Owner', 'email' => 'moved@example.test', 'role' => 'admin',
        ])->assertForbidden();
        $owner->delete();
        $this->actingAs($admin)->put("/admin/users/{$other->id}", [
            'name' => 'Other', 'email' => self::OWNER, 'role' => 'admin',
        ])->assertForbidden();

        $this->assertSame('qa-affiliates-vendor@example.test', $other->fresh()->email);
    }

    public function test_an_admin_can_still_edit_everyone_else(): void
    {
        $other = $this->user('vendor');

        $this->actingAs($this->user('admin'))->put("/admin/users/{$other->id}", [
            'name' => 'Renamed', 'email' => $other->email, 'role' => 'vendor',
        ])->assertRedirect();

        $this->assertSame('Renamed', $other->fresh()->name);
    }

    // ── The key ────────────────────────────────────────────────────

    public function test_the_owner_saves_the_key_on_the_page(): void
    {
        config(['affiliates.goaffpro.token' => null]);
        Queue::fake();
        $this->fakeGoAffPro();
        $owner = $this->owner();

        $this->actingAs($owner)->get('/admin/affiliates')
            ->assertInertia(fn ($page) => $page->where('configured', false)->where('key_source', null));

        $this->actingAs($owner)
            ->post('/admin/affiliates/key', ['api_key' => ' pasted-key-123 '])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Tried against GoAffPro, then used for the first sync.
        Http::assertSent(fn (Request $r) => $r->hasHeader('x-goaffpro-affiliate-token', 'pasted-key-123'));
        $this->assertSame(2, AffiliateStore::count());
        Queue::assertPushed(SyncAffiliatesJob::class);

        // Encrypted at rest, and read back only by the client.
        $stored = DB::table('affiliate_connections')->where('platform', 'goaffpro')->value('token');
        $this->assertStringNotContainsString('pasted-key-123', $stored);
        $this->assertSame('pasted-key-123', AffiliateConnection::tokenFor('goaffpro'));
        $this->assertSame($owner->id, AffiliateConnection::first()->saved_by);

        // The page learns that a key exists, and nothing more.
        $response = $this->actingAs($owner)->get('/admin/affiliates');
        $response->assertInertia(fn ($page) => $page->where('configured', true)->where('key_source', 'page'));
        $this->assertStringNotContainsString('pasted-key-123', $response->getContent());
    }

    public function test_a_key_goaffpro_refuses_is_not_saved(): void
    {
        config(['affiliates.goaffpro.token' => null]);
        Queue::fake();
        $this->fakeGoAffPro(['user/sites' => Http::response(['error' => 'Unauthorized'], 401)]);

        $this->actingAs($this->owner())
            ->post('/admin/affiliates/key', ['api_key' => 'wrong-key'])
            ->assertRedirect()
            ->assertSessionHas('error', 'Key not saved. GoAffPro answered 401 for user/sites.')
            ->assertSessionMissing('_old_input.api_key');

        $this->assertSame(0, AffiliateConnection::count());
        Queue::assertNothingPushed();
    }

    public function test_a_key_is_not_saved_when_goaffpro_cannot_be_reached(): void
    {
        config(['affiliates.goaffpro.token' => null]);
        Http::fake(['*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 60 for https://api.goaffpro.com/v1/user/sites?fields=id')]);

        $this->actingAs($this->owner())
            ->post('/admin/affiliates/key', ['api_key' => 'some-key'])
            ->assertRedirect()
            ->assertSessionHas('error', 'Key not saved. Could not reach GoAffPro.');

        $this->assertSame(0, AffiliateConnection::count());
    }

    public function test_the_saved_key_wins_over_the_env_fallback_and_can_be_removed(): void
    {
        AffiliateConnection::create(['platform' => 'goaffpro', 'token' => 'saved-on-the-page']);
        $this->fakeGoAffPro();

        app(GoAffProSync::class)->syncStores();
        Http::assertSent(fn (Request $r) => $r->hasHeader('x-goaffpro-affiliate-token', 'saved-on-the-page'));

        $this->actingAs($this->owner())->delete('/admin/affiliates/key')->assertRedirect();

        $this->assertSame(0, AffiliateConnection::count());
        $this->assertSame(2, AffiliateStore::count(), 'synced data is kept');
        $this->actingAs($this->owner())->get('/admin/affiliates')
            ->assertInertia(fn ($page) => $page->where('key_source', 'server'));
    }

    // ── Sync ───────────────────────────────────────────────────────

    public function test_sync_stores_what_goaffpro_reports(): void
    {
        $brand = $this->vendor('Alpha Peptides', 'alpha-peptides', 'https://www.alphapeptides.test/shop');
        $this->fakeGoAffPro();

        $totals = app(GoAffProSync::class)->syncAll();

        $this->assertSame(['stores' => 2, 'orders' => 2, 'visits' => 2, 'payouts' => 1, 'failed' => 0], $totals);

        $alpha = AffiliateStore::where('external_id', '101')->firstOrFail();
        $this->assertSame($brand->id, $alpha->brand_id, 'matched to the vendor on the same domain');
        $this->assertSame('PMAP', $alpha->ref_code);
        $this->assertSame('PMAP10', $alpha->coupon_code);
        $this->assertNotNull($alpha->synced_at);
        $this->assertEquals(150.5, $alpha->stats['sale_commission_earned']);

        $this->assertNull(AffiliateStore::where('external_id', '102')->firstOrFail()->brand_id);

        $order = AffiliateOrder::where('external_id', '9001')->firstOrFail();
        $this->assertSame('#1001', $order->number);
        $this->assertEquals(200.00, $order->total);
        $this->assertEquals(30.00, $order->commission);
        $this->assertSame('homepage', $order->sub_id);
        $this->assertSame('2026-12-20 10:00:00', $order->ordered_at->format('Y-m-d H:i:s'));

        $visit = AffiliateVisit::where('external_id', '501')->firstOrFail();
        $this->assertSame('https://alphapeptides.test/bpc-157', $visit->landing_url);
        $this->assertSame('9001', $visit->order_external_id);
        $this->assertNull(AffiliateVisit::where('external_id', '601')->firstOrFail()->order_external_id);

        $payout = AffiliatePayout::firstOrFail();
        $this->assertEquals(75.25, $payout->amount);
        $this->assertSame($alpha->id, $payout->affiliate_store_id);
        $this->assertSame('2026-12-15', $payout->paid_at->toDateString());

        // Orders, payouts and totals: one call each for every store.
        // Traffic: one call per store.
        Http::assertSentCount(6);

        // The key rides in the header GoAffPro asks for, on every call.
        Http::assertSent(fn (Request $r) => $r->hasHeader('x-goaffpro-affiliate-token', self::KEY));
        Http::assertNotSent(fn (Request $r) => !$r->hasHeader('x-goaffpro-affiliate-token', self::KEY));
    }

    public function test_running_the_sync_twice_does_not_double_anything(): void
    {
        $this->fakeGoAffPro();

        app(GoAffProSync::class)->syncAll();
        app(GoAffProSync::class)->syncAll();

        $this->assertSame(2, AffiliateStore::count());
        $this->assertSame(2, AffiliateOrder::count());
        $this->assertSame(2, AffiliateVisit::count());
        $this->assertSame(1, AffiliatePayout::count());
    }

    public function test_a_link_made_by_hand_survives_the_next_sync(): void
    {
        $this->vendor('Alpha Peptides', 'alpha-peptides', 'https://alphapeptides.test');
        $mine = $this->vendor('Beta Labs', 'beta-labs', 'https://betalabs.test');
        $this->fakeGoAffPro();
        app(GoAffProSync::class)->syncStores();
        $store = AffiliateStore::where('external_id', '101')->firstOrFail();

        $this->actingAs($this->owner())
            ->post("/admin/affiliates/stores/{$store->id}/link", ['brand_id' => $mine->id])
            ->assertRedirect();
        app(GoAffProSync::class)->syncStores();

        $this->assertSame($mine->id, $store->fresh()->brand_id);
    }

    public function test_one_feed_failing_keeps_the_others_and_is_reported(): void
    {
        $this->fakeGoAffPro(['user/feed/traffic' => Http::response('nope', 500)]);

        $totals = app(GoAffProSync::class)->syncAll();

        $this->assertSame(2, $totals['orders']);
        $this->assertSame(2, $totals['failed']);
        $store = AffiliateStore::where('external_id', '101')->firstOrFail();
        $this->assertStringContainsString('traffic', $store->sync_error);
        $this->assertStringNotContainsString(self::KEY, $store->sync_error);
        $this->assertNull($store->synced_at);
    }

    public function test_one_store_can_be_synced_on_its_own(): void
    {
        $this->fakeGoAffPro();
        app(GoAffProSync::class)->syncStores();
        $store = AffiliateStore::where('external_id', '101')->firstOrFail();
        Http::fake();

        $this->fakeGoAffPro();
        $result = app(GoAffProSync::class)->syncStore($store);

        $this->assertSame(['orders' => 2, 'visits' => 1, 'payouts' => 1, 'errors' => []], $result);
        $this->assertNotNull($store->fresh()->synced_at);
        $this->assertNull(AffiliateStore::where('external_id', '102')->firstOrFail()->synced_at);
    }

    public function test_the_sync_waits_when_goaffpro_says_slow_down(): void
    {
        $calls = 0;
        $this->fakeGoAffPro(['user/sites' => function () use (&$calls) {
            return ++$calls === 1
                ? Http::response('slow down', 429)
                : Http::response(['sites' => [['id' => 101, 'name' => 'Alpha Peptides']]]);
        }]);

        $this->assertSame(1, app(GoAffProSync::class)->syncStores());
        Sleep::assertSleptTimes(1);
    }

    public function test_a_page_request_fails_at_once_on_the_limit(): void
    {
        $store = $this->store();
        $this->fakeGoAffPro([
            'user/stats/aggregate' => Http::response('slow down', 429),
            'user/feed/orders' => Http::response('slow down', 429),
            'user/feed/payouts' => Http::response('slow down', 429),
            'user/feed/traffic' => Http::response('slow down', 429),
        ]);

        $this->actingAs($this->owner())
            ->post("/admin/affiliates/stores/{$store->id}/sync")
            ->assertRedirect()
            ->assertSessionHas('error');

        Sleep::assertNeverSlept();
        Http::assertSentCount(4);
    }

    public function test_the_command_does_nothing_without_a_key(): void
    {
        config(['affiliates.goaffpro.token' => null]);

        $this->artisan('affiliates:sync')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_sync_all_refreshes_stores_and_queues_the_rest(): void
    {
        Queue::fake();
        $this->fakeGoAffPro();

        $this->actingAs($this->owner())
            ->post('/admin/affiliates/sync')
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, AffiliateStore::count());
        Queue::assertPushed(SyncAffiliatesJob::class);
    }

    // ── The page ───────────────────────────────────────────────────

    public function test_the_page_shows_synced_numbers(): void
    {
        $this->vendor('Alpha Peptides', 'alpha-peptides', 'https://alphapeptides.test');
        $this->vendor('Gamma Research', 'gamma-research', 'https://gamma.test');
        $this->travelTo('2026-12-24 12:00:00');
        $this->fakeGoAffPro();
        app(GoAffProSync::class)->syncAll();
        $owner = $this->owner();

        $this->actingAs($owner)->get('/admin/affiliates?days=30')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('overview.totals.orders', 2)
                ->where('overview.totals.visits', 2)
                ->where('overview.totals.stores', 2)
                ->where('overview.totals.stores_unlinked', 1)
                ->where('overview.money.0.currency', 'USD')
                ->where('overview.money.0.commission', 45)
                ->where('overview.money.0.sales', 300)
                ->where('overview.money.0.owed', 75.25)
                // Two stores, plus the vendor that has no store.
                ->has('overview.rows', 3)
                ->where('overview.rows.0.name', 'Alpha Peptides')
                ->where('overview.rows.0.commission', 45)
                // Their totals count the same two orders we hold.
                ->where('overview.rows.0.orders_ever', 2)
                ->where('overview.rows.0.orders_in_totals', 2)
                ->missing('overview.rows.0.raw')
                ->where('orders', null));

        $this->actingAs($owner)->get('/admin/affiliates?tab=orders&days=30')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('orders.data', 2)
                ->where('orders.data.0.number', '#1002')
                ->where('orders.data.0.vendor', 'Alpha Peptides')
                ->where('overview', null));

        $this->actingAs($owner)->get('/admin/affiliates?tab=traffic')
            ->assertInertia(fn ($page) => $page->has('traffic.data', 2)
                ->where('traffic.data.0.order', null)
                ->where('traffic.data.1.order', '#1001'));
        $this->actingAs($owner)->get('/admin/affiliates?tab=payouts')
            ->assertInertia(fn ($page) => $page->has('payouts.data', 1)->where('payouts.data.0.amount', 75.25));
    }

    public function test_the_rows_can_be_sorted_by_a_column(): void
    {
        $this->travelTo('2026-12-24 12:00:00');
        $this->vendor('Mid Vendor', 'mid-vendor', 'https://mid.test');
        // Few orders, big ones.
        $few = AffiliateStore::create(['platform' => 'goaffpro', 'external_id' => '1', 'name' => 'Few Big Orders']);
        // Many orders, small ones.
        $many = AffiliateStore::create(['platform' => 'goaffpro', 'external_id' => '2', 'name' => 'Many Small Orders']);
        $this->order($few, 'a', 500, 50, '2026-12-20 10:00:00');
        $this->order($many, 'b', 100, 20, '2026-12-21 10:00:00');
        $this->order($many, 'c', 80, 5, '2026-12-22 10:00:00');
        $owner = $this->owner();
        $names = fn (string $query) => collect(
            $this->actingAs($owner)->get("/admin/affiliates?{$query}")->assertOk()->viewData('page')['props']['overview']['rows']
        )->pluck('name')->all();

        // Commission, biggest first, unless a column is picked.
        $this->assertSame(['Few Big Orders', 'Many Small Orders', 'Mid Vendor'], $names('days=30'));
        $this->assertSame(['Many Small Orders', 'Few Big Orders', 'Mid Vendor'], $names('days=30&sort=orders'));
        $this->assertSame(['Few Big Orders', 'Many Small Orders', 'Mid Vendor'], $names('days=30&sort=sales&dir=desc'));
        $this->assertSame(['Many Small Orders', 'Few Big Orders'], array_slice($names('days=30&sort=sales&dir=asc'), 1));
        $this->assertSame(['Few Big Orders', 'Many Small Orders', 'Mid Vendor'], $names('days=30&sort=name'));
        $this->assertSame(['Mid Vendor', 'Many Small Orders', 'Few Big Orders'], $names('days=30&sort=name&dir=desc'));
        // Anything not on the list falls back to the default.
        $this->assertSame(['Few Big Orders', 'Many Small Orders', 'Mid Vendor'], $names('days=30&sort=raw&dir=sideways'));

        $numbers = fn (string $query) => collect(
            $this->actingAs($owner)->get("/admin/affiliates?tab=orders&days=30&{$query}")->assertOk()->viewData('page')['props']['orders']['data']
        )->pluck('number')->all();

        $this->assertSame(['c', 'b', 'a'], $numbers(''));
        $this->assertSame(['a', 'b', 'c'], $numbers('sort=total'));
        $this->assertSame(['c', 'b', 'a'], $numbers('sort=commission&dir=asc'));
        $this->assertSame(['a', 'b', 'c'], $numbers('sort=date&dir=asc'));

        $this->actingAs($owner)->get('/admin/affiliates?tab=orders&sort=total&dir=asc')
            ->assertInertia(fn ($page) => $page->where('sort', 'total')->where('dir', 'asc'));
    }

    public function test_saving_a_vendor_program_and_rate_works(): void
    {
        $brand = $this->vendor('Gamma Research', 'gamma-research', 'https://gamma.test');

        $this->actingAs($this->owner())
            ->post("/admin/affiliates/vendors/{$brand->id}/config", [
                'affiliate_platform' => 'manual',
                'commission_rate_pct' => 12.5,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $vs = $brand->vendorSetting()->first();
        $this->assertSame('manual', $vs->affiliate_platform);
        $this->assertSame(12.5, $vs->commission_rate_pct);
    }

    // ── Helpers ────────────────────────────────────────────────────

    /**
     * A GoAffPro with two stores. Store 101 has two orders, one visit
     * and one payout. Store 102 has nothing.
     */
    private function fakeGoAffPro(array $override = []): void
    {
        $answers = $override + [
            'user/sites' => fn () => Http::response(['sites' => [
                ['id' => 101, 'name' => 'Alpha Peptides', 'website' => 'alphapeptides.test', 'status' => 'approved',
                    'currency' => 'USD', 'ref_code' => 'PMAP', 'referral_link' => 'https://alphapeptides.test/?ref=PMAP',
                    'coupon' => ['code' => 'PMAP10']],
                ['id' => 102, 'name' => 'Unknown Store', 'website' => 'https://nobody.test', 'status' => 'approved', 'currency' => 'USD'],
            ]]),
            // Totals: one row per store, only for stores with sales.
            'user/stats/aggregate' => fn (Request $r) => Http::response(['data' => in_array('101', explode(',', $r['site_ids']), true) ? [
                ['site_id' => 101, 'store_name' => 'Alpha Peptides', 'currency' => 'USD', 'total_sales' => 2,
                    'revenue_generated' => 300, 'sale_commission_earned' => 150.5, 'commission_paid' => 75.25],
            ] : []]),
            // Order and payout rows say which store they belong to.
            'user/feed/orders' => fn (Request $r) => Http::response(['orders' => in_array('101', explode(',', $r['site_ids']), true) ? [
                ['id' => 9001, 'number' => '#1001', 'total' => '200.00', 'subtotal' => '180.00', 'commission' => '30.00',
                    'currency' => 'USD', 'site_id' => 101, 'sub_id' => 'homepage', 'created_at' => '2026-12-20T10:00:00.000Z'],
                ['id' => 9002, 'number' => '#1002', 'total' => '100.00', 'subtotal' => '100.00', 'commission' => '15.00',
                    'currency' => 'USD', 'site_id' => 101, 'sub_id' => null, 'created_at' => '2026-12-22T08:30:00.000Z'],
            ] : [], 'count' => 2]),
            'user/feed/payouts' => fn (Request $r) => Http::response(['payouts' => in_array('101', explode(',', $r['site_ids']), true) ? [
                ['id' => 77, 'site_id' => 101, 'store_name' => 'Alpha Peptides', 'amount' => 75.25, 'currency' => 'USD',
                    'payment_method' => 'paypal', 'payout_date' => '2026-12-15T00:00:00.000Z'],
            ] : []]),
            // Traffic rows don't, so traffic is asked for store by store.
            // order_id is 0 for a visit that did not end in an order.
            'user/feed/traffic' => fn (Request $r) => Http::response(['traffic' => $r['site_ids'] === '101' ? [
                ['id' => 501, 'landing_page' => 'https://alphapeptides.test/bpc-157', 'order_id' => 9001,
                    'created_at' => '2026-12-21T09:00:00.000Z'],
            ] : [
                ['id' => 601, 'landing_page' => 'https://nobody.test/', 'order_id' => 0,
                    'created_at' => '2026-12-21T11:00:00.000Z'],
            ]]),
        ];

        Http::fake(function (Request $request) use ($answers) {
            $path = ltrim(str_replace('https://goaffpro.test/v1', '', strtok($request->url(), '?')), '/');
            $answer = $answers[$path] ?? Http::response('not faked', 404);

            return is_callable($answer) ? $answer($request) : $answer;
        });
    }

    private function order(AffiliateStore $store, string $number, float $total, float $commission, string $at): AffiliateOrder
    {
        return AffiliateOrder::create([
            'affiliate_store_id' => $store->id,
            'external_id' => $number,
            'number' => $number,
            'total' => $total,
            'commission' => $commission,
            'currency' => 'USD',
            'ordered_at' => $at,
        ]);
    }

    private function store(): AffiliateStore
    {
        return AffiliateStore::create(['platform' => 'goaffpro', 'external_id' => '1', 'name' => 'A store']);
    }

    private function vendor(string $name, string $slug, string $website): Brand
    {
        $brand = Brand::create(['name' => $name, 'slug' => $slug, 'is_active' => true]);
        VendorSetting::create([
            'brand_id' => $brand->id,
            'approval_status' => 'approved',
            'status' => 1,
            'website' => $website,
        ]);

        return $brand;
    }

    private function owner(): User
    {
        return User::where('email', self::OWNER)->first() ?? $this->user('admin', self::OWNER);
    }

    private function user(string $role, ?string $email = null): User
    {
        $user = User::create([
            'name' => 'QA '.$role,
            'email' => $email ?? 'qa-affiliates-'.$role.'@example.test',
            'password' => bcrypt('x'),
            'role' => $role,
        ]);
        // Admin routes need a verified email from everyone but admins.
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}
