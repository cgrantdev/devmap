<?php

namespace Tests\Feature;

use App\Mail\NewsletterConfirmMail;
use App\Models\Brand;
use App\Models\NewsletterSubscriber;
use App\Models\PriceAlert;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\VendorSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Email signups (Colin, Dec 8 2026): double opt-in, price alert boxes,
 * spam protection and unsubscribe.
 */
class NewsletterSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
    }

    public function test_a_footer_signup_is_asked_to_confirm_before_anything_else(): void
    {
        $this->postJson('/api/subscribe', ['email' => ' Reader@Example.com ', 'source' => 'footer', 'path' => '/compare/bpc-157?x=1'])
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => 'confirm']);

        $subscriber = NewsletterSubscriber::where('email', 'reader@example.com')->firstOrFail();
        $this->assertSame('footer', $subscriber->source);
        $this->assertTrue($subscriber->wants_weekly);
        $this->assertNull($subscriber->confirmed_at);
        $this->assertNotNull($subscriber->confirmation_sent_at);
        $this->assertSame('/compare/bpc-157', $subscriber->signup_path);
        $this->assertFalse($subscriber->isReachable());

        Mail::assertSent(NewsletterConfirmMail::class, function (NewsletterConfirmMail $mail) use ($subscriber) {
            return $mail->hasTo('reader@example.com')
                && str_contains($mail->render(), $subscriber->confirmUrl());
        });
    }

    public function test_the_confirmation_link_confirms_the_address(): void
    {
        $subscriber = $this->signUp('reader@example.com');

        $this->get($subscriber->confirmUrl())
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Frontend/EmailSubscription')
                ->where('state', 'confirmed')
                ->where('weekly', true)
                ->where('email', 'r•••@example.com'));

        $this->assertTrue($subscriber->fresh()->isReachable());

        // A second click is harmless.
        $this->get($subscriber->confirmUrl())->assertOk()
            ->assertInertia(fn ($page) => $page->where('state', 'confirmed'));
    }

    public function test_an_expired_or_unknown_link_confirms_nothing(): void
    {
        $subscriber = $this->signUp('reader@example.com');

        $this->travel(NewsletterSubscriber::CONFIRM_DAYS + 1)->days();
        $this->get($subscriber->confirmUrl())
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('state', 'expired'));
        $this->assertNull($subscriber->fresh()->confirmed_at);

        $this->get('/subscribe/confirm/'.str_repeat('a', 48))
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page->where('state', 'invalid'));
    }

    public function test_the_honeypot_stores_and_sends_nothing(): void
    {
        $this->postJson('/api/subscribe', ['email' => 'bot@example.com', 'source' => 'footer', 'website' => 'http://spam.example'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseCount('newsletter_subscribers', 0);
        Mail::assertNothingSent();
    }

    public function test_confirmation_emails_are_spaced_out_and_capped_per_day(): void
    {
        $this->postJson('/api/subscribe', ['email' => 'reader@example.com', 'source' => 'footer'])->assertOk();
        $this->postJson('/api/subscribe', ['email' => 'reader@example.com', 'source' => 'footer'])->assertOk();
        Mail::assertSent(NewsletterConfirmMail::class, 1);

        $this->travel(11)->minutes();
        $this->postJson('/api/subscribe', ['email' => 'reader@example.com', 'source' => 'footer'])->assertOk();
        $this->travel(11)->minutes();
        $this->postJson('/api/subscribe', ['email' => 'reader@example.com', 'source' => 'footer'])->assertOk();
        $this->travel(11)->minutes();
        $this->postJson('/api/subscribe', ['email' => 'reader@example.com', 'source' => 'footer'])
            ->assertOk()
            ->assertJson(['status' => 'confirm']);

        Mail::assertSent(NewsletterConfirmMail::class, 3);
        $this->assertDatabaseCount('newsletter_subscribers', 1);
    }

    public function test_signups_pause_at_the_site_wide_hourly_cap(): void
    {
        // As if 100 confirmation emails went out this hour from addresses
        // and IPs the other limits did not catch.
        for ($i = 0; $i < 100; $i++) {
            RateLimiter::hit('newsletter-confirm-site', 3600);
        }

        $this->postJson('/api/subscribe', ['email' => 'reader@example.com', 'source' => 'footer'])
            ->assertStatus(429)
            ->assertJson(['ok' => false]);
        Mail::assertNothingSent();
        $this->assertDatabaseCount('newsletter_subscribers', 0);

        $this->travel(61)->minutes();
        $this->postJson('/api/subscribe', ['email' => 'reader@example.com', 'source' => 'footer'])
            ->assertOk()
            ->assertJson(['status' => 'confirm']);
        Mail::assertSent(NewsletterConfirmMail::class, 1);
    }

    public function test_bad_input_is_refused(): void
    {
        $this->postJson('/api/subscribe', ['email' => 'not-an-email', 'source' => 'footer'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/subscribe', ['email' => 'reader@example.com', 'source' => 'compare', 'alert' => ['kind' => 'compound', 'slug' => 'no-such-compound']])
            ->assertStatus(422)
            ->assertJsonPath('errors.alert.0', 'Alerts are not available for this page.');

        $this->assertDatabaseCount('newsletter_subscribers', 0);
        Mail::assertNothingSent();
    }

    public function test_the_coming_soon_page_still_signs_people_up(): void
    {
        $this->postJson('/api/subscribe', ['email' => 'early@example.com'])->assertOk();

        $this->assertSame('coming_soon', NewsletterSubscriber::where('email', 'early@example.com')->value('source'));
    }

    public function test_a_compound_alert_waits_for_confirmation_then_starts_from_todays_price(): void
    {
        $category = $this->compound('BPC-157', 'bpc-157', [50.0, 60.0]); // $5.00/mg and $6.00/mg

        $this->postJson('/api/subscribe', [
            'email' => 'watcher@example.com',
            'source' => 'compare',
            'alert' => ['kind' => 'compound', 'slug' => 'bpc-157'],
        ])->assertOk()->assertJson(['status' => 'confirm']);

        $subscriber = NewsletterSubscriber::where('email', 'watcher@example.com')->firstOrFail();
        $this->assertFalse($subscriber->wants_weekly, 'an alert box signup is not a weekly signup');
        $alert = PriceAlert::where('newsletter_subscriber_id', $subscriber->id)->firstOrFail();
        $this->assertSame($category->id, $alert->product_category_id);
        $this->assertNull($alert->baseline_at);

        Mail::assertSent(NewsletterConfirmMail::class, fn (NewsletterConfirmMail $mail) => str_contains($mail->render(), 'BPC-157 prices drop'));

        $this->get($subscriber->confirmUrl())->assertOk();

        $alert->refresh();
        $this->assertNotNull($alert->baseline_at);
        $this->assertEqualsWithDelta(5.0, $alert->baseline_usd_per_mg, 0.001);
    }

    public function test_the_weekly_box_on_an_alert_is_opt_in(): void
    {
        $this->compound('BPC-157', 'bpc-157', [50.0]);

        $this->postJson('/api/subscribe', [
            'email' => 'both@example.com',
            'source' => 'compare',
            'weekly' => true,
            'alert' => ['kind' => 'compound', 'slug' => 'bpc-157'],
        ])->assertOk();

        $this->assertTrue((bool) NewsletterSubscriber::where('email', 'both@example.com')->value('wants_weekly'));
    }

    public function test_a_confirmed_address_adds_an_alert_without_another_email(): void
    {
        $brand = $this->vendor('acme', 'Acme Peptides');
        $subscriber = $this->confirmed('reader@example.com');

        $this->postJson('/api/subscribe', [
            'email' => 'reader@example.com',
            'source' => 'coupon',
            'alert' => ['kind' => 'vendor', 'slug' => 'acme'],
        ])->assertOk()->assertJson(['status' => 'subscribed']);

        Mail::assertNothingSent();
        $alert = PriceAlert::where('newsletter_subscriber_id', $subscriber->id)->firstOrFail();
        $this->assertSame($brand->id, $alert->brand_id);
        $this->assertNotNull($alert->baseline_at, 'it starts watching straight away');

        // Asking again does not duplicate it.
        $this->postJson('/api/subscribe', ['email' => 'reader@example.com', 'source' => 'coupon', 'alert' => ['kind' => 'vendor', 'slug' => 'acme']])->assertOk();
        $this->assertSame(1, PriceAlert::count());
    }

    public function test_the_unsubscribe_link_needs_a_button_press(): void
    {
        $subscriber = $this->confirmed('reader@example.com');

        $this->get($subscriber->unsubscribeUrl())
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Frontend/EmailSubscription')
                ->where('state', 'unsubscribe')
                ->where('scope', 'all'));
        $this->assertTrue($subscriber->fresh()->isReachable(), 'opening the link alone changes nothing');

        $this->post(route('newsletter.unsubscribe.post', ['token' => $subscriber->unsubscribe_token]), ['list' => 'all'])
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('state', 'unsubscribed'));

        $fresh = $subscriber->fresh();
        $this->assertNotNull($fresh->unsubscribed_at);
        $this->assertFalse($fresh->wants_weekly);
        $this->assertFalse($fresh->isReachable());
    }

    public function test_one_click_unsubscribe_stops_only_the_list_it_came_from(): void
    {
        $brand = $this->vendor('acme', 'Acme Peptides');
        $subscriber = $this->confirmed('reader@example.com');
        $this->watch($subscriber, $brand);

        $this->post($subscriber->oneClickUnsubscribeUrl('weekly'), ['List-Unsubscribe' => 'One-Click'])
            ->assertOk()
            ->assertSee('Unsubscribed.');

        $fresh = $subscriber->fresh();
        $this->assertFalse($fresh->wants_weekly);
        $this->assertNull($fresh->unsubscribed_at, 'price alerts keep going');
        $this->assertSame(1, $fresh->alerts()->count());
    }

    public function test_stopping_one_alert_leaves_the_others(): void
    {
        $subscriber = $this->confirmed('reader@example.com');
        $first = $this->watch($subscriber, $this->vendor('acme', 'Acme Peptides'));
        $second = $this->watch($subscriber, $this->vendor('zen', 'Zen Labs'));

        $url = $subscriber->oneClickUnsubscribeUrl(null, $first->id);
        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk();
        // A retry for an alert that is already gone stops nothing else.
        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk();

        $this->assertDatabaseMissing('price_alerts', ['id' => $first->id]);
        $this->assertDatabaseHas('price_alerts', ['id' => $second->id]);
        $this->assertTrue($subscriber->fresh()->isReachable());
    }

    public function test_an_old_confirmation_email_cannot_sign_someone_back_up(): void
    {
        $subscriber = $this->signUp('reader@example.com');
        $this->get($subscriber->confirmUrl())->assertOk();
        $this->post(route('newsletter.unsubscribe.post', ['token' => $subscriber->unsubscribe_token]))->assertOk();

        $this->get($subscriber->confirmUrl())
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('state', 'expired'));
        $this->assertNotNull($subscriber->fresh()->unsubscribed_at);
    }

    public function test_signing_up_again_after_unsubscribing_needs_a_new_confirmation(): void
    {
        $subscriber = $this->confirmed('reader@example.com');
        $this->post(route('newsletter.unsubscribe.post', ['token' => $subscriber->unsubscribe_token]))->assertOk();

        $this->travel(1)->hours();
        $this->postJson('/api/subscribe', ['email' => 'reader@example.com', 'source' => 'footer'])
            ->assertOk()
            ->assertJson(['status' => 'confirm']);
        Mail::assertSent(NewsletterConfirmMail::class, 1);

        $this->get($subscriber->fresh()->confirmUrl())->assertOk();
        $fresh = $subscriber->fresh();
        $this->assertTrue($fresh->isReachable());
        $this->assertTrue($fresh->wants_weekly);
    }

    private function signUp(string $email): NewsletterSubscriber
    {
        $this->postJson('/api/subscribe', ['email' => $email, 'source' => 'footer'])->assertOk();

        return NewsletterSubscriber::where('email', $email)->firstOrFail();
    }

    private function confirmed(string $email): NewsletterSubscriber
    {
        $subscriber = new NewsletterSubscriber(['email' => $email, 'source' => 'footer']);
        $subscriber->wants_weekly = true;
        $subscriber->ensureTokens();
        $subscriber->confirmation_sent_at = now()->subDay();
        $subscriber->confirmed_at = now()->subDay();
        $subscriber->save();

        return $subscriber;
    }

    private function watch(NewsletterSubscriber $subscriber, Brand $brand): PriceAlert
    {
        $alert = PriceAlert::create([
            'newsletter_subscriber_id' => $subscriber->id,
            'kind' => PriceAlert::KIND_VENDOR,
            'brand_id' => $brand->id,
        ]);
        $alert->forceFill(['baseline_at' => now()->subDay()])->save();

        return $alert;
    }

    private function vendor(string $slug, string $name): Brand
    {
        $brand = Brand::create(['name' => $name, 'slug' => $slug, 'is_active' => true]);
        VendorSetting::create([
            'brand_id' => $brand->id,
            'approval_status' => 'approved',
            'status' => 1,
            'coupon_code' => strtoupper($slug).'10',
            'coupon_discount_percent' => 10,
        ]);

        return $brand;
    }

    /** @param  list<float>  $prices  one 10 mg vial per vendor */
    private function compound(string $name, string $slug, array $prices): ProductCategory
    {
        $category = ProductCategory::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_active' => true]);
        foreach ($prices as $i => $price) {
            $brand = $this->vendor("vendor-{$slug}-{$i}", "Vendor {$i}");
            Product::create([
                'name' => "{$name} 10mg",
                'slug' => "{$slug}-10mg-{$i}",
                'brand_id' => $brand->id,
                'product_category_id' => $category->id,
                'product_type' => 'Peptide',
                'price' => $price,
                'size_mg' => '10mg',
                'status' => 'active',
                'hidden' => false,
            ]);
        }

        return $category;
    }
}
