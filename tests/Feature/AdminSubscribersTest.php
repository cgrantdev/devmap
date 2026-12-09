<?php

namespace Tests\Feature;

use App\Mail\NewsletterConfirmMail;
use App\Mail\WeeklyDealsMail;
use App\Models\NewsletterSubscriber;
use App\Models\Setting;
use App\Models\User;
use App\Support\Newsletter\Newsletter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * /admin/subscribers (Dec 8 2026).
 */
class AdminSubscribersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
    }

    public function test_admin_sees_the_list_with_counts(): void
    {
        $this->subscriber('confirmed@example.com', confirmed: true);
        $this->subscriber('pending@example.com', asked: true);
        $this->subscriber('old@example.com');

        $this->actingAs($this->user('admin'))
            ->get('/admin/subscribers')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Subscribers/Index')
                ->where('ready', true)
                ->where('counts.total', 3)
                ->where('counts.confirmed', 1)
                ->where('counts.pending', 1)
                ->where('counts.legacy', 1)
                ->where('addressInUse', null)
                ->where('canWrite', true)
                ->has('recent', 3));
    }

    public function test_the_seo_agency_cannot_open_it(): void
    {
        $agency = $this->user('seo_agency');

        $this->actingAs($agency)->get('/admin/subscribers')->assertForbidden();
        $this->actingAs($agency)->get('/admin/subscribers/export')->assertForbidden();
    }

    public function test_a_view_only_admin_can_look_but_not_change_anything(): void
    {
        $viewer = $this->user('admin_viewer');

        $this->actingAs($viewer)->get('/admin/subscribers')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('canWrite', false));
        $this->actingAs($viewer)
            ->post('/admin/subscribers/address', ['address' => '1 Main St'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNull(Newsletter::postalAddress());
    }

    public function test_export_is_a_csv_of_every_address(): void
    {
        $this->subscriber('confirmed@example.com', confirmed: true);
        $this->subscriber('=cmd@example.com');

        $response = $this->actingAs($this->user('admin'))->get('/admin/subscribers/export');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('email,status,weekly_email,price_alerts', $csv);
        $this->assertStringContainsString('confirmed@example.com,confirmed,yes,0,footer', $csv);
        $this->assertStringContainsString("'=cmd@example.com", $csv, 'a cell a spreadsheet would run is defused');
    }

    public function test_admin_saves_the_mailing_address(): void
    {
        $this->actingAs($this->user('admin'))
            ->post('/admin/subscribers/address', ['address' => "Peptidemap Test Co\n1 Example St\nToronto ON"])
            ->assertRedirect();

        $this->assertSame('Peptidemap Test Co, 1 Example St, Toronto ON', Newsletter::postalAddress());
        $this->assertSame(1, Setting::where('key', Newsletter::ADDRESS_SETTING)->count());
    }

    public function test_confirmation_emails_for_old_signups_go_out_only_when_clicked(): void
    {
        $old = $this->subscriber('old@example.com');
        $this->subscriber('confirmed@example.com', confirmed: true);
        Mail::assertNothingSent();

        $this->actingAs($this->user('admin'))
            ->post('/admin/subscribers/confirm-legacy')
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertSent(NewsletterConfirmMail::class, 1);
        Mail::assertSent(NewsletterConfirmMail::class, fn (NewsletterConfirmMail $mail) => $mail->hasTo('old@example.com'));
        $this->assertNotNull($old->fresh()->confirmation_sent_at);
        $this->assertNull($old->fresh()->confirmed_at);
    }

    public function test_test_send_goes_to_the_admin_only(): void
    {
        $this->subscriber('confirmed@example.com', confirmed: true);
        $admin = $this->user('admin');

        $this->actingAs($admin)->post('/admin/subscribers/test')->assertRedirect();

        Mail::assertSent(WeeklyDealsMail::class, 1);
        Mail::assertSent(WeeklyDealsMail::class, fn (WeeklyDealsMail $mail) => $mail->hasTo($admin->email));
    }

    public function test_preview_and_delete(): void
    {
        $subscriber = $this->subscriber('remove-me@example.com', confirmed: true);
        $admin = $this->user('admin');

        $this->actingAs($admin)->get('/admin/subscribers/preview')->assertOk();

        $this->actingAs($admin)->delete('/admin/subscribers/'.$subscriber->id)->assertRedirect();
        $this->assertDatabaseMissing('newsletter_subscribers', ['id' => $subscriber->id]);
    }

    private function subscriber(string $email, bool $confirmed = false, bool $asked = false): NewsletterSubscriber
    {
        $subscriber = new NewsletterSubscriber(['email' => $email, 'source' => 'footer']);
        $subscriber->wants_weekly = true;
        if ($confirmed || $asked) {
            $subscriber->ensureTokens();
            $subscriber->confirmation_sent_at = now()->subDay();
        }
        if ($confirmed) {
            $subscriber->confirmed_at = now()->subDay();
        }
        $subscriber->save();

        return $subscriber;
    }

    private function user(string $role): User
    {
        $user = User::create([
            'name' => 'QA '.$role,
            'email' => 'qa-subscribers-'.$role.'@example.test',
            'password' => bcrypt('x'),
            'role' => $role,
        ]);
        // Admin routes need a verified email from everyone but admins.
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}
