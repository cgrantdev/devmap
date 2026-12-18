<?php

namespace App\Support;

/**
 * Dated FDA approval note for /compare/cagrilintide-vs-semaglutide.
 *
 * Primary source is the FDA news release "FDA Approves New Fixed-Dose
 * Combination Therapy for Weight Reduction and Long-Term Maintenance",
 * content current as of 17 December 2026. The note names the approved
 * fixed-dose combination (Glemway) and states that the release does not
 * announce an approval of cagrilintide on its own.
 *
 * Compare page. No trial figures, no per-arm percentages, and no
 * milligram dose strings. Title, meta, H1, and FAQs are unchanged.
 * Peptidemap is a research-use-only comparison publisher, not a clinic.
 */
class CagrilintideSemaglutideCompareCopy
{
    public const SLUG = 'cagrilintide-vs-semaglutide';

    public const HEADING = 'FDA approval: Glemway (17 December 2026)';

    public const FDA_URL = 'https://www.fda.gov/drugs/news-events-human-drugs/fda-approves-new-fixed-dose-combination-therapy-weight-reduction-and-long-term-maintenance';

    /**
     * @return array{evidence: array<string, mixed>, link: null, faqs: list<array{q: string, a: string}>, references: list<array{title: string, url: string}>}|null
     */
    public static function forSlug(?string $slug): ?array
    {
        if (strtolower(trim((string) $slug)) !== self::SLUG) {
            return null;
        }

        return [
            'evidence' => self::evidence(),
            'link' => null,
            'faqs' => [],
            'references' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function evidence(): array
    {
        return [
            'title' => self::HEADING,
            'paragraphs' => self::paragraphs(),
            'sources' => [
                [
                    'title' => 'U.S. Food and Drug Administration. “FDA Approves New Fixed-Dose Combination Therapy for Weight Reduction and Long-Term Maintenance.” Content current as of 17 December 2026.',
                    'url' => self::FDA_URL,
                ],
            ],
        ];
    }

    /**
     * Visible status-note body. The heading is evidence.title.
     *
     * @return list<string>
     */
    public static function paragraphs(): array
    {
        return [
            'On 17 December 2026, the U.S. Food and Drug Administration (FDA) approved Glemway (semaglutide and cagrilintide) subcutaneous injection for weight reduction and long-term maintenance in adults with obesity, or adults with overweight and at least one weight-related comorbid condition, used with a reduced-calorie diet and increased physical activity. FDA describes Glemway as a fixed-dose combination of semaglutide, a GLP-1 receptor agonist, and cagrilintide, a long-acting amylin analog.',
            'The approval covers the fixed-dose combination sold as Glemway. FDA describes cagrilintide as a long-acting amylin analog that has not been previously FDA-approved, and the 17 December 2026 release does not announce an approval of cagrilintide on its own. Standalone cagrilintide remains unapproved by the FDA.',
            'Listings compared on this page are research-use-only (RUO) catalog entries, not Glemway or any other approved medicine. Peptidemap is a research-use-only peptide comparison publisher, not a clinic, pharmacy, or supplier.',
        ];
    }
}
