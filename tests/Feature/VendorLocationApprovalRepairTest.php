<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\VendorProfileChange;
use App\Models\VendorSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Inside VendorProfileChange, $this->changes is Eloquent's own "what the
 * last save changed" property, not the column, so from Dec 4 to Dec 8,
 * 2026 approving a request copied nothing. The model now reads the column,
 * and a one-time migration fills in what those approvals should have set.
 */
class VendorLocationApprovalRepairTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_08_090000_reapply_approved_vendor_location_requests.php';

    public function test_a_request_loaded_from_the_database_applies_its_values(): void
    {
        $settings = $this->settings('acme');
        $id = $this->change($settings, ['city' => 'Austin', 'region' => 'Texas'], 'pending')->id;

        VendorProfileChange::findOrFail($id)->applyTo($settings);

        $settings->refresh();
        $this->assertSame('Austin', $settings->city);
        $this->assertSame('Texas', $settings->region);
        $this->assertSame(['city' => 'Austin', 'region' => 'Texas'], VendorProfileChange::findOrFail($id)->requestedValues());
    }

    public function test_the_repair_fills_empty_fields_from_the_newest_approved_request(): void
    {
        $empty = $this->settings('empty');
        $this->change($empty, ['city' => 'Austin', 'region' => 'Texas'], 'approved', 1);

        // A value set since the approval stays; the empty field is filled.
        $set = $this->settings('set', ['city' => 'Dallas']);
        $this->change($set, ['city' => 'Austin', 'region' => 'Texas'], 'approved', 1);

        // Two approvals: the newer one wins.
        $twice = $this->settings('twice');
        $this->change($twice, ['city' => 'Boise'], 'approved', 3);
        $this->change($twice, ['city' => 'Reno'], 'approved', 1);

        // Pending and rejected requests are not applied.
        $waiting = $this->settings('waiting');
        $this->change($waiting, ['city' => 'Tulsa'], 'pending');
        $this->change($waiting, ['city' => 'Omaha'], 'rejected', 1);

        $migration = require database_path(self::MIGRATION);
        $migration->up();
        $migration->up();

        $this->assertSame(['Austin', 'Texas'], $this->place($empty));
        $this->assertSame(['Dallas', 'Texas'], $this->place($set));
        $this->assertSame(['Reno', null], $this->place($twice));
        $this->assertSame([null, null], $this->place($waiting));
    }

    private function settings(string $slug, array $attributes = []): VendorSetting
    {
        $brand = Brand::create(['name' => ucfirst($slug).' Labs', 'slug' => $slug, 'is_active' => true]);
        $settings = VendorSetting::create(['brand_id' => $brand->id]);
        // city and region are not mass assignable.
        $settings->forceFill($attributes)->save();

        return $settings;
    }

    private function change(VendorSetting $settings, array $changes, string $status, ?int $daysAgo = null): VendorProfileChange
    {
        return VendorProfileChange::create([
            'brand_id' => $settings->brand_id,
            'changes' => $changes,
            'status' => $status,
            'reviewed_at' => $daysAgo !== null ? now()->subDays($daysAgo) : null,
        ]);
    }

    /** @return array{0: ?string, 1: ?string} */
    private function place(VendorSetting $settings): array
    {
        $fresh = $settings->fresh();

        return [$fresh->city, $fresh->region];
    }
}
