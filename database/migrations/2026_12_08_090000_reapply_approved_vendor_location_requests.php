<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * From Dec 4 to Dec 8, 2026, approving a vendor's city/region request in
 * /admin/vendor-submissions marked it approved but copied nothing:
 * VendorProfileChange read Eloquent's own $changes property instead of its
 * "changes" column (fixed in the model the same day). This copies the
 * newest approved value of each field onto the vendor, only where the
 * vendor's field is still empty, so a value someone set since is never
 * overwritten. Pending and rejected requests are left alone. Safe to run
 * twice.
 */
return new class extends Migration
{
    private const FIELDS = ['city', 'region'];

    public function up(): void
    {
        if (! Schema::hasTable('vendor_profile_changes')
            || ! Schema::hasColumn('vendor_settings', 'city')
            || ! Schema::hasColumn('vendor_settings', 'region')) {
            return;
        }

        // Newest decision first: each vendor's field takes its latest
        // approved value.
        $rows = DB::table('vendor_profile_changes')
            ->where('status', 'approved')
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id')
            ->get(['brand_id', 'changes']);

        $seen = [];
        foreach ($rows as $row) {
            $changes = json_decode((string) $row->changes, true);
            if (! is_array($changes)) {
                continue;
            }
            foreach (self::FIELDS as $field) {
                $key = $row->brand_id.':'.$field;
                if (isset($seen[$key]) || ! array_key_exists($field, $changes)) {
                    continue;
                }
                $seen[$key] = true;
                $value = trim((string) ($changes[$field] ?? ''));
                if ($value === '') {
                    continue;
                }
                DB::table('vendor_settings')
                    ->where('brand_id', $row->brand_id)
                    ->where(fn ($q) => $q->whereNull($field)->orWhere($field, ''))
                    ->update([$field => mb_substr($value, 0, 80)]);
            }
        }
    }

    public function down(): void
    {
        // A data repair: it only filled empty fields with approved values.
    }
};
