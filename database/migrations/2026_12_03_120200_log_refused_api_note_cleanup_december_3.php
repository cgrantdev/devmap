<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEO changelog row for 25a1843 (the "[Refused API access]" signup note
 * removed from public vendor descriptions). Visible at
 * /admin/seo/changelog.
 */
return new class extends Migration
{
    private const SHA = '25a1843';

    private const DAY = '2026-12-03';

    private const ROWS = [
        [
            'title' => 'Vendor pages: internal "[Refused API access]" note removed from public descriptions',
            'summary' => 'The become-a-vendor form appended "[Refused API access — manual updates only]" to the description of every applicant who declined API access, and that description shows on the vendor\'s /brand/ and /coupon/ pages (one of the internal-note leaks in the Oct 2026 audit). The note is now a private flag that only staff see, in /admin/applicants and on the admin vendor page. A migration removed it from every existing description, and new signups no longer add it. Titles, metas, H1s, intros, FAQs and schema are unchanged.',
            'category' => 'content',
        ],
    ];

    public function up(): void
    {
        foreach (self::ROWS as $row) {
            $exists = DB::table('seo_changes')
                ->where('title', $row['title'])
                ->where('happened_at', self::DAY)
                ->exists();
            if ($exists) {
                continue;
            }
            DB::table('seo_changes')->insert($row + [
                'happened_at' => self::DAY,
                'actor' => 'colin',
                'commit_sha' => self::SHA,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('seo_changes')
            ->where('happened_at', self::DAY)
            ->where('commit_sha', self::SHA)
            ->delete();
    }
};
