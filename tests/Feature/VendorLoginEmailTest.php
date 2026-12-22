<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\User;
use App\Models\VendorSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * A vendor who signs up with the wrong email can't change it, and our
 * emails to them go there, so staff change it from the applicant card or
 * the vendor's Contact tab (OxygenLab, Dec 2026). It only ever changes a
 * vendor's own account, never a staff one.
 */
class VendorLoginEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_staff_change_a_pending_vendors_login_email(): void
    {
        [$brand, $vendor] = $this->pendingVendor();

        $this->actingAs($this->admin())
            ->postJson('/admin/vendors/'.$brand->id.'/login-email', ['login_email' => 'info@acme-labs.example'])
            ->assertOk()
            ->assertJson(['email' => 'info@acme-labs.example']);

        $vendor->refresh();
        $this->assertSame('info@acme-labs.example', $vendor->email);
        // Still unverified: approving the vendor verifies it, as before.
        $this->assertNull($vendor->email_verified_at);
    }

    public function test_a_plain_form_post_goes_back_with_a_message(): void
    {
        [$brand, $vendor] = $this->pendingVendor();

        $this->actingAs($this->admin())
            ->from('/admin/applicants')
            ->post('/admin/vendors/'.$brand->id.'/login-email', ['login_email' => 'info@acme-labs.example'])
            ->assertRedirect('/admin/applicants')
            ->assertSessionHas('success');

        $this->assertSame('info@acme-labs.example', $vendor->fresh()->email);
    }

    public function test_an_approved_vendor_stays_verified_and_signs_in_with_the_new_address(): void
    {
        [$brand, $vendor] = $this->pendingVendor();
        $vendor->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($this->admin())
            ->postJson('/admin/vendors/'.$brand->id.'/login-email', ['login_email' => 'info@acme-labs.example'])
            ->assertOk();

        $vendor->refresh();
        $this->assertNotNull($vendor->email_verified_at);
        $this->assertTrue(auth()->guard('web')->validate(['email' => 'info@acme-labs.example', 'password' => 'secret-pass']));
        $this->assertFalse(auth()->guard('web')->validate(['email' => 'wrong@yahoo.example', 'password' => 'secret-pass']));
    }

    public function test_the_same_address_changes_nothing(): void
    {
        [$brand, $vendor] = $this->pendingVendor();

        $this->actingAs($this->admin())
            ->postJson('/admin/vendors/'.$brand->id.'/login-email', ['login_email' => 'wrong@yahoo.example'])
            ->assertOk()
            ->assertJson(['email' => 'wrong@yahoo.example']);

        $this->assertSame('wrong@yahoo.example', $vendor->fresh()->email);
    }

    public function test_an_email_another_account_uses_is_refused(): void
    {
        [$brand, $vendor] = $this->pendingVendor();
        User::create(['name' => 'Someone Else', 'email' => 'taken@example.test', 'password' => bcrypt('x'), 'role' => 'user']);

        $this->actingAs($this->admin())
            ->postJson('/admin/vendors/'.$brand->id.'/login-email', ['login_email' => 'taken@example.test'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['login_email' => 'Another account already uses this email.']);

        $this->assertSame('wrong@yahoo.example', $vendor->fresh()->email);
    }

    public function test_a_bad_or_empty_address_is_refused(): void
    {
        [$brand, $vendor] = $this->pendingVendor();
        $admin = $this->admin();

        foreach (['not an email', ''] as $address) {
            $this->actingAs($admin)
                ->postJson('/admin/vendors/'.$brand->id.'/login-email', ['login_email' => $address])
                ->assertStatus(422)
                ->assertJsonValidationErrors('login_email');
        }

        $this->assertSame('wrong@yahoo.example', $vendor->fresh()->email);
    }

    public function test_it_never_changes_a_staff_account(): void
    {
        $staff = User::create(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => bcrypt('x'), 'role' => 'admin']);
        $brand = Brand::create(['name' => 'Staff Brand', 'slug' => 'staff-brand', 'is_active' => true, 'user_id' => $staff->id]);

        $this->actingAs($this->admin())
            ->postJson('/admin/vendors/'.$brand->id.'/login-email', ['login_email' => 'new@example.test'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['login_email' => 'This vendor has no sign-in account of its own.']);

        $this->assertSame('staff@example.test', $staff->fresh()->email);
    }

    public function test_a_vendor_without_an_account_gets_a_clear_error(): void
    {
        $brand = Brand::create(['name' => 'No Login Labs', 'slug' => 'no-login-labs', 'is_active' => true]);

        $this->actingAs($this->admin())
            ->postJson('/admin/vendors/'.$brand->id.'/login-email', ['login_email' => 'new@example.test'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('login_email');
    }

    public function test_view_only_staff_and_vendors_cannot_change_it(): void
    {
        [$brand, $vendor] = $this->pendingVendor();
        $viewer = User::create(['name' => 'Viewer', 'email' => 'viewer@example.test', 'password' => bcrypt('x'), 'role' => 'admin_viewer']);

        $this->actingAs($viewer)
            ->postJson('/admin/vendors/'.$brand->id.'/login-email', ['login_email' => 'info@acme-labs.example'])
            ->assertForbidden();

        $this->actingAs($vendor)
            ->post('/admin/vendors/'.$brand->id.'/login-email', ['login_email' => 'info@acme-labs.example'])
            ->assertRedirect();

        $this->assertSame('wrong@yahoo.example', $vendor->fresh()->email);
    }

    public function test_the_applicant_card_and_the_edit_page_show_the_login_email(): void
    {
        [$brand] = $this->pendingVendor();
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/applicants')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Applicants')
                ->where('applicants.0.login_email', 'wrong@yahoo.example'));

        $this->actingAs($admin)->get('/admin/vendors/'.$brand->id.'/edit')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/VendorEdit')
                ->where('vendor.login_email', 'wrong@yahoo.example'));
    }

    private function pendingVendor(): array
    {
        $vendor = User::create([
            'name' => 'Nora Vendor',
            'email' => 'wrong@yahoo.example',
            'password' => bcrypt('secret-pass'),
            'role' => 'vendor',
        ]);
        $brand = Brand::create(['name' => 'Acme Labs', 'slug' => 'acme-labs', 'is_active' => false, 'user_id' => $vendor->id]);
        VendorSetting::create(['brand_id' => $brand->id, 'approval_status' => 'pending', 'shop_url' => 'https://acme-labs.example']);

        return [$brand, $vendor];
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'QA Admin',
            'email' => 'qa-login-email-admin@example.test',
            'password' => bcrypt('x'),
            'role' => 'admin',
        ]);
    }
}
