<?php

use Database\Seeders\EncyclopediaDecember23UpdatesSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Dec 23 encyclopedia updates.
 *
 * Replaces faqs on the BPC-157 category post. Replaces
 * regulatory_subsections and references on the orforglipron category
 * post. key_points, regulatory_subsections, regulatory_important_note
 * and references (BPC-157) and overview, key_points and
 * regulatory_important_note (orforglipron) are sibling drift guards and
 * are not written. tb-500, kpv, mots-c, epitalon, semax, slu-pp-332,
 * Glemway and CagriSema are not touched. lastUpdated is not bumped. A
 * second migrate writes nothing. down() restores nothing.
 *
 * Payload sha256 4183be315b176116feb5d8685f9c8acf7e17fee80c50f9259f20206492ce2fa6.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaDecember23UpdatesSeeder)->run();
    }

    public function down(): void
    {
        // Previous field values are not restored.
    }
};
