<?php

use Database\Seeders\EncyclopediaGlemwayApprovalDecember18Seeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Glemway (semaglutide and cagrilintide) FDA approval, 17 December 2026.
 *
 * Replaces nine body columns on the Cagrilintide category post, including
 * potential_applications_important_context. Appends one regulatory
 * subsection and the FDA and Novo Nordisk references on the semaglutide
 * category post. Existing semaglutide subsections (FDA Status, NAION,
 * compounded counts) are not edited. faqs and background (Cagrilintide)
 * and regulatory_important_note and overview (semaglutide, including
 * Colin's 20 Nov 2026 note) are sibling drift guards and are not written.
 * lastUpdated is not bumped. A second migrate writes nothing. down()
 * restores nothing.
 *
 * Payload sha256 e80f48884cd80e94d6345b307f2829a57607177cac1c013e4cb99a26b873e72e.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EncyclopediaGlemwayApprovalDecember18Seeder)->run();
    }

    public function down(): void
    {
        // Previous field values are not restored.
    }
};
