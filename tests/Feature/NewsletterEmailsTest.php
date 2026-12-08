<?php

namespace Tests\Feature;

use App\Mail\PriceAlertMail;
use App\Mail\SendLayerTransport;
use App\Mail\WeeklyDealsMail;
use App\Models\Brand;
use App\Models\NewsletterSubscriber;
use App\Models\PriceAlert;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPriceSnapshot;
use App\Models\Setting;
use App\Models\VendorPromotion;
use App\Models\VendorSetting;
use App\Support\Newsletter\Newsletter;
use App\Support\Newsletter\WeeklyDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * The weekly email and the daily price alerts (Dec 8 2026), and the
 * SendLayer transport they go through.
 */
class NewsletterEmailsTest extends TestCase
{
    use RefreshDatabase;

    private const ADDRESS = 'Peptidemap Test Co, 1 Example St, Toronto, ON, Canada';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
    }

    public function test_the_weekly_email_goes_to_confirmed_opted_in_addresses_only(): void
    {
        $this->setAddress();
        $product = $this->listing($this->vendor('acme', 'Acme Peptides'), 'BPC-157', 'bpc-157', 100.0);
        $this->priceChange($product, 100.0, 80.0);

        $reader = $this->subscriber('reader@example.com');
        $this->subscriber('pending@example.com', confirmed: false);
        $this->subscriber('alerts-only@example.com', weekly: false);
        $this->subscriber('gone@example.com', unsubscribed: true);

        $this->artisan('newsletter:send-weekly')->assertSuccessful();

        Mail::assertSent(WeeklyDealsMail::class, 1);
        Mail::assertSent(WeeklyDealsMail::class, function (WeeklyDealsMail $mail) {
            $drop = $mail->digest['drops'][0] ?? null;

            return $mail->hasTo('reader@example.com')
                && $drop !== null
                && $drop['old_price'] === 100.0
                && $drop['new_price'] === 80.0
                && $drop['vendor'] === 'Acme Peptides'
                && str_contains($drop['go_url'], 'src=email-weekly');
        });
        $this->assertNotNull($reader->fresh()->last_weekly_sent_at);

        // A second run the same week sends nothing more.
        $this->artisan('newsletter:send-weekly')->assertSuccessful();
        Mail::assertSent(WeeklyDealsMail::class, 1);
    }

    public function test_nothing_sends_without_a_mailing_address(): void
    {
        $product = $this->listing($this->vendor('acme', 'Acme Peptides'), 'BPC-157', 'bpc-157', 100.0);
        $this->priceChange($product, 100.0, 80.0);
        $this->subscriber('reader@example.com');

        $this->artisan('newsletter:send-weekly')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_a_week_with_nothing_in_it_sends_nothing(): void
    {
        $this->setAddress();
        $this->subscriber('reader@example.com');

        $this->assertTrue(WeeklyDigest::isEmpty(WeeklyDigest::build()));
        $this->artisan('newsletter:send-weekly')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_bad_imports_and_cheap_items_are_not_price_drops(): void
    {
        $brand = $this->vendor('acme', 'Acme Peptides');
        $this->priceChange($this->listing($brand, 'BPC-157', 'bpc-157', 100.0), 100.0, 10.0); // 90% off: an import error
        $this->priceChange($this->listing($brand, 'TB-500', 'tb-500', 15.0), 15.0, 10.0); // under $20 before
        $this->priceChange($this->listing($brand, 'Ipamorelin', 'ipamorelin', 40.0), 40.0, 39.0); // 2.5%

        $this->assertSame([], WeeklyDigest::build()['drops']);
    }

    public function test_the_weekly_email_has_unsubscribe_links_and_the_address(): void
    {
        $subscriber = $this->subscriber('reader@example.com');
        $digest = [
            'drops' => [[
                'name' => 'BPC-157 (10mg)', 'vendor' => 'Acme & Co', 'symbol' => '$',
                'old_price' => 50.0, 'new_price' => 40.0, 'drop_pct' => 20.0, 'drop_label' => '20',
                'product_url' => url('/product/acme/bpc-157/1'), 'go_url' => url('/go/1').'?src=email-weekly',
                'coupon_code' => 'ACME10', 'coupon_pct' => 10,
            ]],
            'sales' => [],
            'new_vendors' => [],
        ];

        $mail = new WeeklyDealsMail($subscriber, $digest, self::ADDRESS);

        $mail->assertHasSubject('BPC-157 (10mg) down 20% at Acme & Co');
        $mail->assertSeeInHtml($subscriber->unsubscribeUrl('weekly'));
        $mail->assertSeeInHtml(self::ADDRESS);
        $mail->assertSeeInHtml('Not for human consumption');
        $mail->assertSeeInText('Acme & Co');
        $mail->assertSeeInText($subscriber->unsubscribeUrl());
        $headers = $mail->headers()->text;
        $this->assertSame('<'.$subscriber->oneClickUnsubscribeUrl('weekly').'>', $headers['List-Unsubscribe']);
        $this->assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);
    }

    public function test_a_compound_alert_fires_once_when_the_lowest_price_per_mg_drops(): void
    {
        $this->setAddress();
        $category = ProductCategory::firstOrCreate(['slug' => 'bpc-157'], ['name' => 'BPC-157', 'is_active' => true]);
        $this->listing($this->vendor('acme', 'Acme Peptides'), 'BPC-157', 'bpc-157', 50.0); // $5.00/mg
        $this->listing($this->vendor('zen', 'Zen Labs'), 'BPC-157', 'bpc-157', 70.0);
        $subscriber = $this->subscriber('watcher@example.com', weekly: false);
        $alert = PriceAlert::create([
            'newsletter_subscriber_id' => $subscriber->id,
            'kind' => PriceAlert::KIND_COMPOUND,
            'product_category_id' => $category->id,
        ]);
        $alert->forceFill(['baseline_usd_per_mg' => 6.0, 'baseline_at' => now()->subDays(2)])->save();

        $this->artisan('alerts:send-email-alerts')->assertSuccessful();

        Mail::assertSent(PriceAlertMail::class, function (PriceAlertMail $mail) {
            $item = $mail->items[0];

            return $mail->hasTo('watcher@example.com')
                && count($mail->items) === 1
                && $item['kind'] === 'compound'
                && $item['new_per_mg'] === 5.0
                && $item['vendor'] === 'Acme Peptides'
                && $item['drop_label'] === '16.7'
                && str_contains($item['page_url'], '/compare/bpc-157');
        });
        $alert->refresh();
        $this->assertEqualsWithDelta(5.0, $alert->baseline_usd_per_mg, 0.001);
        $this->assertNotNull($alert->last_alerted_at);

        // No further drop: nothing more, even after the cooldown.
        $this->travel(4)->days();
        $this->artisan('alerts:send-email-alerts')->assertSuccessful();
        Mail::assertSent(PriceAlertMail::class, 1);
    }

    public function test_a_small_move_does_not_fire_a_compound_alert(): void
    {
        $this->setAddress();
        $category = ProductCategory::firstOrCreate(['slug' => 'bpc-157'], ['name' => 'BPC-157', 'is_active' => true]);
        $this->listing($this->vendor('acme', 'Acme Peptides'), 'BPC-157', 'bpc-157', 50.0);
        $alert = PriceAlert::create([
            'newsletter_subscriber_id' => $this->subscriber('watcher@example.com')->id,
            'kind' => PriceAlert::KIND_COMPOUND,
            'product_category_id' => $category->id,
        ]);
        $alert->forceFill(['baseline_usd_per_mg' => 5.1, 'baseline_at' => now()->subDays(2)])->save();

        $this->artisan('alerts:send-email-alerts')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_a_vendor_alert_fires_for_a_new_sale_but_not_one_already_running(): void
    {
        $this->setAddress();
        $brand = $this->vendor('acme', 'Acme Peptides');
        VendorPromotion::create([
            'brand_id' => $brand->id,
            'promo_type' => VendorPromotion::TYPE_NOCODE_SITEWIDE,
            'title' => 'Old sale',
            'percent' => 10,
            'is_active' => true,
        ]);
        $subscriber = $this->subscriber('watcher@example.com', weekly: false);
        $alert = PriceAlert::create([
            'newsletter_subscriber_id' => $subscriber->id,
            'kind' => PriceAlert::KIND_VENDOR,
            'brand_id' => $brand->id,
        ]);

        $this->travel(1)->hours();
        $alert->load('brand')->startWatching();
        $this->artisan('alerts:send-email-alerts')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travel(1)->hours();
        VendorPromotion::create([
            'brand_id' => $brand->id,
            'promo_type' => VendorPromotion::TYPE_NOCODE_SITEWIDE,
            'title' => '20% off sitewide',
            'percent' => 20,
            'is_active' => true,
            'ends_at' => now()->addDays(3),
        ]);
        $this->artisan('alerts:send-email-alerts')->assertSuccessful();

        Mail::assertSent(PriceAlertMail::class, function (PriceAlertMail $mail) {
            $item = $mail->items[0];

            return $item['kind'] === 'vendor'
                && count($item['sales']) === 1
                && $item['sales'][0]['title'] === '20% off sitewide'
                && $item['subject'] === 'Acme Peptides: 20% off sitewide'
                && str_contains($item['page_url'], '/coupon/acme');
        });
    }

    public function test_alerts_wait_for_a_mailing_address_and_skip_unconfirmed_addresses(): void
    {
        $category = ProductCategory::firstOrCreate(['slug' => 'bpc-157'], ['name' => 'BPC-157', 'is_active' => true]);
        $this->listing($this->vendor('acme', 'Acme Peptides'), 'BPC-157', 'bpc-157', 50.0);
        foreach ([$this->subscriber('watcher@example.com'), $this->subscriber('pending@example.com', confirmed: false)] as $subscriber) {
            $alert = PriceAlert::create([
                'newsletter_subscriber_id' => $subscriber->id,
                'kind' => PriceAlert::KIND_COMPOUND,
                'product_category_id' => $category->id,
            ]);
            $alert->forceFill(['baseline_usd_per_mg' => 9.0, 'baseline_at' => now()->subDays(2)])->save();
        }

        $this->artisan('alerts:send-email-alerts')->assertSuccessful();
        Mail::assertNothingSent();

        $this->setAddress();
        $this->artisan('alerts:send-email-alerts')->assertSuccessful();
        Mail::assertSent(PriceAlertMail::class, 1);
        Mail::assertSent(PriceAlertMail::class, fn (PriceAlertMail $mail) => $mail->hasTo('watcher@example.com'));
    }

    public function test_sendlayer_gets_the_unsubscribe_headers_and_falls_back_without_them(): void
    {
        Http::fake([
            'console.sendlayer.com/*' => Http::sequence()
                ->push(['Errors' => [['Code' => 400, 'Message' => 'Invalid field']]], 400)
                ->push(['MessageID' => 'abc123'], 200),
        ]);

        $email = (new Email())
            ->from(new Address('info@peptidemap.com', 'Peptidemap'))
            ->to('reader@example.com')
            ->subject('Hello')
            ->html('<p>Hi</p>')
            ->text('Hi');
        $email->getHeaders()->addTextHeader('List-Unsubscribe', '<https://peptidemap.test/u>');
        $email->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        $email->getHeaders()->addTextHeader('X-Internal', 'not passed on');

        (new SendLayerTransport('test-key'))->send($email);

        $recorded = Http::recorded();
        $this->assertCount(2, $recorded);
        $first = $recorded[0][0]->data();
        $this->assertSame([
            'List-Unsubscribe' => '<https://peptidemap.test/u>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ], $first['Headers']);
        $this->assertSame('Hi', $first['PlainContent']);
        $this->assertSame('<p>Hi</p>', $first['HTMLContent']);

        $second = $recorded[1][0]->data();
        $this->assertArrayNotHasKey('Headers', $second);
        $this->assertArrayNotHasKey('PlainContent', $second);
        $this->assertSame('<p>Hi</p>', $second['HTMLContent']);
    }

    public function test_sendlayer_payload_is_unchanged_for_plain_emails(): void
    {
        Http::fake(['console.sendlayer.com/*' => Http::response(['MessageID' => 'abc123'], 200)]);

        (new SendLayerTransport('test-key'))->send((new Email())
            ->from('info@peptidemap.com')
            ->to('vendor@example.com')
            ->subject('Welcome')
            ->html('<p>Welcome</p>'));

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => ! array_key_exists('Headers', $request->data())
            && ! array_key_exists('PlainContent', $request->data())
            && $request->data()['Subject'] === 'Welcome');
    }

    private function setAddress(): void
    {
        Setting::create(['key' => Newsletter::ADDRESS_SETTING, 'value' => self::ADDRESS]);
    }

    private function subscriber(string $email, bool $confirmed = true, bool $weekly = true, bool $unsubscribed = false): NewsletterSubscriber
    {
        $subscriber = new NewsletterSubscriber(['email' => $email, 'source' => 'footer']);
        $subscriber->wants_weekly = $weekly;
        $subscriber->ensureTokens();
        $subscriber->confirmation_sent_at = now()->subDays(3);
        $subscriber->confirmed_at = $confirmed ? now()->subDays(3) : null;
        $subscriber->unsubscribed_at = $unsubscribed ? now()->subDay() : null;
        $subscriber->save();

        return $subscriber;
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

    /** A 10 mg vial of $compound at $brand for $price. */
    private function listing(Brand $brand, string $compound, string $slug, float $price): Product
    {
        $category = ProductCategory::firstOrCreate(['slug' => $slug], ['name' => $compound, 'is_active' => true]);

        return Product::create([
            'name' => "{$compound} 10mg",
            'slug' => "{$slug}-10mg-{$brand->slug}",
            'brand_id' => $brand->id,
            'product_category_id' => $category->id,
            'product_type' => 'Peptide',
            'price' => $price,
            'size_mg' => '10mg',
            'status' => 'active',
            'hidden' => false,
        ]);
    }

    /** Priced $old ten days ago, $new since two days ago (and now). */
    private function priceChange(Product $product, float $old, float $new): void
    {
        ProductPriceSnapshot::create(['product_id' => $product->id, 'price' => $old, 'discount_price' => null, 'snapshot_at' => now()->subDays(10)]);
        ProductPriceSnapshot::create(['product_id' => $product->id, 'price' => $new, 'discount_price' => null, 'snapshot_at' => now()->subDays(2)]);
        $product->forceFill(['price' => $new])->save();
    }
}
