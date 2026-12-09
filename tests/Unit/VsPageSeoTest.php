<?php

namespace Tests\Unit;

use App\Http\Controllers\Frontend\CompareController;
use App\Support\CompoundDisplay;
use App\Support\VsPageSeo;
use PHPUnit\Framework\TestCase;

class VsPageSeoTest extends TestCase
{
    /**
     * Category names behind FEATURED_VS_PAIRS slugs. SEO uses these raw
     * names (d18fdafa / CompareController::showVs), not CompoundDisplay
     * code names.
     */
    private const RAW_NAMES = [
        'semaglutide' => 'Semaglutide',
        'tirzepatide' => 'Tirzepatide',
        'bpc-157' => 'BPC-157',
        'tb-500' => 'TB-500',
        'cjc-1295' => 'CJC-1295',
        'ipamorelin' => 'Ipamorelin',
        'ghk-cu' => 'GHK-Cu',
        'retatrutide' => 'Retatrutide',
        'mots-c' => 'MOTS-c',
        'nad' => 'NAD+',
        'tesamorelin' => 'Tesamorelin',
        'sermorelin' => 'Sermorelin',
        'aod-9604' => 'AOD-9604',
        '5-amino-1mq' => '5-AMINO-1MQ',
        'kisspeptin' => 'Kisspeptin',
        // PR #37 moved this featured slug off pt-141 onto the live category.
        'bremelanotide' => 'Bremelanotide',
        'cagrilintide' => 'Cagrilintide',
    ];

    public function test_featured_vs_titles_with_raw_names_stay_within_60(): void
    {
        $this->assertCount(15, CompareController::FEATURED_VS_PAIRS);

        foreach (CompareController::FEATURED_VS_PAIRS as $pair) {
            $a = self::RAW_NAMES[$pair['a']];
            $b = self::RAW_NAMES[$pair['b']];
            $seo = VsPageSeo::forPair($a, $b);
            $title = $seo['title'];
            $description = $seo['description'];
            $label = "{$a} vs {$b}";

            $this->assertSame($title, $seo['og_title'], $label);
            $this->assertLessThanOrEqual(VsPageSeo::TITLE_LIMIT, mb_strlen($title), $title);
            $this->assertGreaterThanOrEqual(140, mb_strlen($description), $description);
            $this->assertLessThanOrEqual(155, mb_strlen($description), $description);
            $this->assertStringNotContainsString('$', $title, $label);
            $this->assertStringNotContainsString('$', $description, $label);
            $this->assertStringNotContainsString('best', strtolower($title), $label);
            $this->assertStringNotContainsString('best', strtolower($description), $label);
            $this->assertStringNotContainsString('Cheapest', $title, $label);
            $this->assertStringNotContainsString(' — Price Comparison', $title, $label);
            $this->assertStringNotContainsString(' — Peptidemap', $title, $label);
        }
    }

    public function test_colins_vendor_and_price_candidate_is_kept_byte_for_byte(): void
    {
        $this->assertSame(
            'BPC-157 vs TB-500 — Vendor & Price Comparison',
            VsPageSeo::title('BPC-157', 'TB-500')
        );
        $this->assertSame(17, mb_strlen('BPC-157 vs TB-500'));
    }

    public function test_real_names_use_vendor_and_price_when_they_fit_without_the_suffix(): void
    {
        // d18fdafa switched SEO to raw names. With the unused 13-character
        // suffix no longer reserved, these 26–27 character pairs fit Colin's
        // original 28-character candidate inside 60.
        $this->assertSame(
            'Retatrutide vs Semaglutide — Vendor & Price Comparison',
            VsPageSeo::title('Retatrutide', 'Semaglutide')
        );
        $this->assertSame(54, mb_strlen(VsPageSeo::title('Retatrutide', 'Semaglutide')));
        $this->assertSame(
            'Retatrutide vs Tirzepatide — Vendor & Price Comparison',
            VsPageSeo::forPair('Retatrutide', 'Tirzepatide')['og_title']
        );
        $this->assertSame(
            'Bremelanotide vs Kisspeptin — Vendor & Price Comparison',
            VsPageSeo::title('Bremelanotide', 'Kisspeptin')
        );
        $this->assertSame(
            'Ipamorelin vs Tesamorelin — Vendor & Price Comparison',
            VsPageSeo::title('Ipamorelin', 'Tesamorelin')
        );
        $this->assertSame(
            'Cagrilintide vs Retatrutide — Vendor & Price Comparison',
            VsPageSeo::title('Cagrilintide', 'Retatrutide')
        );
    }

    public function test_research_comparison_is_chosen_at_the_32_to_33_boundary(): void
    {
        // Candidate 1 is pair + 28 (" — Vendor & Price Comparison").
        // It fits when the pair is at most 32 characters.
        $fits = $this->pairOfLength(32);
        $this->assertSame(32, mb_strlen($this->join($fits)));
        $this->assertSame(
            $this->join($fits).' — Vendor & Price Comparison',
            VsPageSeo::title(...$fits)
        );
        $this->assertSame(60, mb_strlen(VsPageSeo::title(...$fits)));

        $overflow = $this->pairOfLength(33);
        $this->assertSame(
            $this->join($overflow).': Research Comparison',
            VsPageSeo::title(...$overflow)
        );
        $this->assertSame(54, mb_strlen(VsPageSeo::title(...$overflow)));
        $this->assertSame(
            VsPageSeo::title(...$overflow),
            VsPageSeo::forPair($overflow[0], $overflow[1])['og_title']
        );
    }

    public function test_comparison_fallback_is_chosen_at_the_39_to_40_boundary(): void
    {
        // Candidate 2 is pair + 21 (": Research Comparison").
        // It fits when the pair is at most 39 characters.
        $fits = $this->pairOfLength(39);
        $this->assertSame(
            $this->join($fits).': Research Comparison',
            VsPageSeo::title(...$fits)
        );
        $this->assertSame(60, mb_strlen(VsPageSeo::title(...$fits)));

        $overflow = $this->pairOfLength(40);
        $this->assertSame(
            $this->join($overflow).' Comparison',
            VsPageSeo::title(...$overflow)
        );
        $this->assertSame(51, mb_strlen(VsPageSeo::title(...$overflow)));
    }

    public function test_code_name_inputs_still_keep_glp_labels_when_passed_in(): void
    {
        $glp = VsPageSeo::title(
            CompoundDisplay::label('Retatrutide'),
            CompoundDisplay::label('Tirzepatide')
        );
        $this->assertSame('GLP3-R vs GLP2-T — Vendor & Price Comparison', $glp);
        $this->assertStringNotContainsString('Retatrutide', $glp);
        $this->assertStringNotContainsString('Tirzepatide', $glp);

        $sema = VsPageSeo::title(
            CompoundDisplay::label('Cagrilintide'),
            CompoundDisplay::label('Semaglutide')
        );
        $this->assertStringContainsString('GLP1-S', $sema);
        $this->assertStringNotContainsString('Semaglutide', $sema);
        $this->assertStringNotContainsString(' — Peptidemap', $sema);
    }

    public function test_a_long_pair_ellipsis_keeps_the_shorter_name_within_60(): void
    {
        $title = VsPageSeo::title(
            'A very long investigational compound name that will not fit',
            'NAD+'
        );

        $this->assertLessThanOrEqual(VsPageSeo::TITLE_LIMIT, mb_strlen($title), $title);
        $this->assertStringContainsString('NAD+', $title);
        $this->assertStringContainsString('…', $title);
        $this->assertStringNotContainsString(' — Peptidemap', $title);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function pairOfLength(int $length): array
    {
        $this->assertGreaterThanOrEqual(6, $length);
        $budget = $length - 4; // " vs "
        $left = (int) ceil($budget / 2);
        $right = $budget - $left;

        return [str_repeat('A', $left), str_repeat('B', $right)];
    }

    /**
     * @param  array{0: string, 1: string}  $pair
     */
    private function join(array $pair): string
    {
        return $pair[0].' vs '.$pair[1];
    }
}
