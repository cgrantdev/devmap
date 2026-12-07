<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\VendorSetting;
use App\Support\VendorPage\VendorPageFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Vendor page rebuild spec: database changes are additive (nullable) and
 * roll back cleanly. Runs the Dec 8 2026 migration down and up again.
 * CI uses SQLite; production is MySQL.
 */
class VendorPageMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_08_100000_add_vendor_page_fields.php';

    private const COLUMNS = [
        'vendor_settings' => ['legal_name', 'returns_summary', 'reviews_summary'],
        'vendor_coas' => ['product_id', 'batch'],
    ];

    protected function tearDown(): void
    {
        // ready() keeps "yes" in a static and the cache; recheck next test.
        VendorPageFields::reset();
        parent::tearDown();
    }

    public function test_the_migration_rolls_back_cleanly_and_runs_again(): void
    {
        $brand = Brand::create(['name' => 'Acme', 'slug' => 'acme', 'is_active' => true]);
        VendorSetting::create(['brand_id' => $brand->id])
            ->forceFill(['legal_name' => 'Acme Research LLC', 'coupon_code' => 'ACME10'])
            ->save();
        $migration = require database_path(self::MIGRATION);

        $migration->down();

        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column} is still there after down()");
            }
        }
        $this->assertFalse(Schema::hasIndex('vendor_coas', ['product_id']));
        // The rest of the row survives the rollback.
        $this->assertSame('ACME10', DB::table('vendor_settings')->where('brand_id', $brand->id)->value('coupon_code'));
        $migration->down(); // a second rollback is harmless

        $migration->up();
        $migration->up(); // and so is a second run

        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), "{$table}.{$column} is missing after up()");
            }
        }
        $this->assertTrue(Schema::hasIndex('vendor_coas', ['product_id']));
        // New columns start empty: nothing is filled in for anyone.
        $this->assertNull(DB::table('vendor_settings')->where('brand_id', $brand->id)->value('legal_name'));
        $this->assertSame('ACME10', DB::table('vendor_settings')->where('brand_id', $brand->id)->value('coupon_code'));
    }
}
