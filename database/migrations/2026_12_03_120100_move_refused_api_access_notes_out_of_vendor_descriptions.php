<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Takes the "[Refused API access — manual updates only]" signup note out
 * of vendor_settings.description, which is public on /brand/{slug} and
 * /coupon/{slug}, and records it in api_access_refused_at
 * (2026_12_03_120000) instead.
 *
 * For each description holding the exact marker: the marker and the
 * whitespace before it (the blank lines the signup put there, LF or CRLF)
 * are removed, and a description left empty becomes null. The flag is set
 * to the row's created_at, since the signup wrote the note, unless it is
 * already set.
 *
 * Safe to run twice: a second run finds no marker. Does nothing if the
 * column is missing, so the note is never dropped without the flag.
 * down() leaves the data alone: putting the note back would publish it
 * again.
 */
return new class extends Migration
{
    private const MARKER = '[Refused API access — manual updates only]';

    public function up(): void
    {
        if (! Schema::hasTable('vendor_settings') || ! Schema::hasColumn('vendor_settings', 'api_access_refused_at')) {
            return;
        }

        $pattern = '/\s*'.preg_quote(self::MARKER, '/').'/u';

        $rows = DB::table('vendor_settings')
            ->where('description', 'like', '%[Refused API access%')
            ->orderBy('id')
            ->get(['id', 'description', 'api_access_refused_at', 'created_at']);

        foreach ($rows as $row) {
            $description = preg_replace($pattern, '', (string) $row->description);
            if ($description === null || $description === $row->description) {
                continue;
            }
            $description = trim($description);

            DB::table('vendor_settings')->where('id', $row->id)->update([
                'description' => $description === '' ? null : $description,
                'api_access_refused_at' => $row->api_access_refused_at ?? $row->created_at ?? now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Intentionally empty; see the class comment.
    }
};
