<?php

namespace Tests\Feature;

use App\Models\NewsletterSubscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The Dec 8 2026 email list migrations roll back cleanly and run again,
 * existing signups survive, and signups still work the old way while the
 * migrations have not run. CI uses SQLite; production is MySQL.
 */
class NewsletterMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const SUBSCRIBERS = 'migrations/2026_12_08_130000_add_confirmation_to_newsletter_subscribers.php';

    private const ALERTS = 'migrations/2026_12_08_130100_create_price_alerts_table.php';

    private const COLUMNS = [
        'wants_weekly', 'confirm_token', 'confirmation_sent_at', 'confirmed_at', 'unsubscribe_token',
        'unsubscribed_at', 'last_weekly_sent_at', 'signup_ip', 'signup_path',
    ];

    protected function tearDown(): void
    {
        // ready() keeps "yes" in a static and the cache; recheck next test.
        NewsletterSubscriber::resetReady();
        parent::tearDown();
    }

    public function test_the_migrations_roll_back_cleanly_and_run_again(): void
    {
        DB::table('newsletter_subscribers')->insert([
            'email' => 'early@example.com',
            'source' => 'coming_soon',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $subscribers = require database_path(self::SUBSCRIBERS);
        $alerts = require database_path(self::ALERTS);

        $alerts->down();
        $subscribers->down();

        $this->assertFalse(Schema::hasTable('price_alerts'));
        foreach (self::COLUMNS as $column) {
            $this->assertFalse(Schema::hasColumn('newsletter_subscribers', $column), "{$column} is still there after down()");
        }
        $this->assertSame('coming_soon', DB::table('newsletter_subscribers')->where('email', 'early@example.com')->value('source'));
        $alerts->down(); // a second rollback is harmless
        $subscribers->down();

        $subscribers->up();
        $subscribers->up(); // and so is a second run
        $alerts->up();
        $alerts->up();

        foreach (self::COLUMNS as $column) {
            $this->assertTrue(Schema::hasColumn('newsletter_subscribers', $column), "{$column} is missing after up()");
        }
        $this->assertTrue(Schema::hasIndex('newsletter_subscribers', ['unsubscribe_token'], 'unique'));
        $this->assertTrue(Schema::hasTable('price_alerts'));

        // Existing signups are not confirmed by the migration, and keep
        // the weekly email switched on for when they confirm.
        $row = DB::table('newsletter_subscribers')->where('email', 'early@example.com')->first();
        $this->assertNull($row->confirmed_at);
        $this->assertNull($row->confirm_token);
        $this->assertEquals(1, $row->wants_weekly);
    }

    public function test_signups_still_work_the_old_way_before_the_migrations_run(): void
    {
        Mail::fake();
        $this->withoutVite();
        (require database_path(self::ALERTS))->down();
        (require database_path(self::SUBSCRIBERS))->down();
        NewsletterSubscriber::resetReady();

        $this->postJson('/api/subscribe', ['email' => 'reader@example.com', 'source' => 'footer'])
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => 'subscribed']);

        $this->assertSame('footer', DB::table('newsletter_subscribers')->where('email', 'reader@example.com')->value('source'));
        Mail::assertNothingSent();
        $this->get('/subscribe/confirm/'.str_repeat('a', 48))->assertNotFound();
    }
}
