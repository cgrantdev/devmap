<?php

use Database\Seeders\EncyclopediaFda503aProposedRuleDecember16Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * FDA proposed rule on the 503A Bulks List, 15 December 2026 (91 FR 82916).
 *
 * Appends one regulatory subsection and one reference on the CJC-1295,
 * Ipamorelin, AOD-9604, thymosin-alpha-1, and Kisspeptin category posts.
 * Existing entries are not edited. faqs, key_points, and
 * regulatory_important_note are sibling drift guards and are not written.
 * lastUpdated is not bumped. A second migrate writes nothing. down()
 * restores nothing.
 *
 * Payload sha256 8f0caa079ad8493daca6e0a56e8dcc63a80b9f4290fb884a92780690a3ecaff3.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaFda503aProposedRuleDecember16Seeder)->run();
    }

    public function down(): void
    {
        // Previous field values are not restored.
    }
};
