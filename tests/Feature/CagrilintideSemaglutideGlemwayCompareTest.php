<?php

namespace Tests\Feature;

use App\Models\ProductCategory;
use App\Support\CagrilintideSemaglutideCompareCopy;
use App\Support\VsPageSeo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /compare/cagrilintide-vs-semaglutide: dated note on the 17 December 2026
 * FDA approval of Glemway (fixed-dose semaglutide and cagrilintide), with
 * standalone cagrilintide noted as still unapproved.
 */
class CagrilintideSemaglutideGlemwayCompareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function seedPair(): void
    {
        ProductCategory::create(['name' => 'Cagrilintide', 'slug' => 'cagrilintide', 'is_active' => true]);
        ProductCategory::create(['name' => 'Semaglutide', 'slug' => 'semaglutide', 'is_active' => true]);
    }

    private function noteText(): string
    {
        $copy = CagrilintideSemaglutideCompareCopy::forSlug('cagrilintide-vs-semaglutide');

        return $copy['evidence']['title']."\n".implode("\n", $copy['evidence']['paragraphs']);
    }

    public function test_copy_class_only_matches_its_own_slug(): void
    {
        $this->assertNotNull(CagrilintideSemaglutideCompareCopy::forSlug('cagrilintide-vs-semaglutide'));
        $this->assertNotNull(CagrilintideSemaglutideCompareCopy::forSlug(' Cagrilintide-vs-Semaglutide '));
        $this->assertNull(CagrilintideSemaglutideCompareCopy::forSlug('cagrilintide-vs-eloralintide'));
        $this->assertNull(CagrilintideSemaglutideCompareCopy::forSlug('cagrilintide-vs-retatrutide'));
        $this->assertNull(CagrilintideSemaglutideCompareCopy::forSlug('semaglutide-vs-tirzepatide'));
        $this->assertNull(CagrilintideSemaglutideCompareCopy::forSlug(null));
    }

    public function test_note_states_the_glemway_approval_and_standalone_cagrilintide_status(): void
    {
        $copy = CagrilintideSemaglutideCompareCopy::forSlug('cagrilintide-vs-semaglutide');
        $note = $this->noteText();

        $this->assertSame('FDA approval: Glemway (17 December 2026)', $copy['evidence']['title']);
        $this->assertStringContainsString('On 17 December 2026, the U.S. Food and Drug Administration (FDA) approved Glemway (semaglutide and cagrilintide)', $note);
        $this->assertStringContainsString('fixed-dose combination', $note);
        $this->assertStringContainsString('has not been previously FDA-approved', $note);
        $this->assertStringContainsString('does not announce an approval of cagrilintide on its own', $note);
        $this->assertStringContainsString('Standalone cagrilintide remains unapproved by the FDA.', $note);
        $this->assertStringContainsString('research-use-only (RUO)', $note);
        $this->assertStringContainsString('research-use-only peptide comparison publisher, not a clinic', $note);
        $this->assertSame([], $copy['faqs']);
        $this->assertSame([], $copy['references']);
        $this->assertNull($copy['link']);
        $this->assertSame(CagrilintideSemaglutideCompareCopy::FDA_URL, $copy['evidence']['sources'][0]['url']);
    }

    public function test_note_has_no_mg_no_percent_and_no_winner_language(): void
    {
        $copy = CagrilintideSemaglutideCompareCopy::forSlug('cagrilintide-vs-semaglutide');
        $all = $this->noteText()."\n".$copy['evidence']['sources'][0]['title'];

        $this->assertDoesNotMatchRegularExpression('/\bmg\b|milligram/i', $all);
        $this->assertDoesNotMatchRegularExpression('/%|\bpercent/i', $all);
        $this->assertDoesNotMatchRegularExpression('/\b(better|superior|best|beat|winner|more effective)\b/i', $all);
        $this->assertDoesNotMatchRegularExpression('/\b(price|coupon|buy|cheapest)\b/i', $all);
        $this->assertDoesNotMatchRegularExpression('/\bverified\b/i', $all);
        $this->assertStringNotContainsStringIgnoringCase('cagrisema', $all);
    }

    public function test_page_renders_the_note_and_keeps_title_meta_and_faqs_unchanged(): void
    {
        $this->seedPair();
        $copy = CagrilintideSemaglutideCompareCopy::forSlug('cagrilintide-vs-semaglutide');

        $response = $this->get('/compare/cagrilintide-vs-semaglutide');
        $response->assertOk()
            ->assertSee('FDA approval: Glemway (17 December 2026)', false)
            ->assertSee('Standalone cagrilintide remains unapproved by the FDA.', false)
            ->assertSee('fda-approves-new-fixed-dose-combination-therapy-weight-reduction-and-long-term-maintenance', false)
            ->assertInertia(fn ($page) => $page
                ->component('Frontend/CompareCompoundVs')
                ->where('evidence.title', $copy['evidence']['title'])
                ->where('evidence.paragraphs', $copy['evidence']['paragraphs'])
                ->where('evidence.sources', $copy['evidence']['sources'])
                ->has('faqs', 0)
                ->where('seo.title', VsPageSeo::title('Cagrilintide', 'Semaglutide'))
                ->where('seo.description', VsPageSeo::description('Cagrilintide', 'Semaglutide')));

        $props = [];
        $response->assertInertia(function ($page) use (&$props) {
            $props = $page->toArray()['props'];

            return $page;
        });
        $schemaTypes = array_column($props['seo']['schema'], '@type');
        $this->assertNotContains('FAQPage', $schemaTypes);
        foreach ([$props['seo']['title'], $props['seo']['description']] as $meta) {
            $this->assertDoesNotMatchRegularExpression('/\b(coupon|buy|cheapest)\b/i', $meta);
            $this->assertStringNotContainsString('Glemway', $meta);
        }
        $this->assertDoesNotMatchRegularExpression('/\d+(?:\.\d+)?\s*mg\b/i', json_encode($props['evidence']));
        $this->assertDoesNotMatchRegularExpression('/\d+(?:\.\d+)?\s*%/', json_encode($props['evidence']));
    }

    public function test_reverse_order_redirects_once_to_the_canonical_pair(): void
    {
        $this->seedPair();

        $this->get('/compare/semaglutide-vs-cagrilintide')
            ->assertStatus(301)
            ->assertRedirect('/compare/cagrilintide-vs-semaglutide');
    }

    public function test_other_cagrilintide_pairs_do_not_get_the_note(): void
    {
        $this->seedPair();
        ProductCategory::create(['name' => 'Retatrutide', 'slug' => 'retatrutide', 'is_active' => true]);

        $this->get('/compare/cagrilintide-vs-retatrutide')
            ->assertOk()
            ->assertDontSee('Glemway', false)
            ->assertInertia(fn ($page) => $page->where('evidence', null));
    }

    public function test_no_cagrisema_or_glemway_compare_route_is_created(): void
    {
        $this->seedPair();

        $this->get('/compare/cagrisema-vs-tirzepatide')->assertNotFound();
        $this->get('/compare/glemway-vs-tirzepatide')->assertNotFound();
        $this->get('/compare/cagrisema')->assertNotFound();
    }
}
