<?php

namespace Tests\Feature;

use App\Models\ProductCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kisspeptin-10 has no encyclopedia page of its own; the live entry is
 * /encyclopedia/Kisspeptin (stored slug mixed case). The alias lives in
 * EncyclopediaSlug::FAMILIES, the same map that sends epithalon to
 * epitalon. The stored slug stays Kisspeptin.
 */
class KisspeptinTenEncyclopediaRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function seedKisspeptin(string $slug = 'Kisspeptin', bool $active = true): ProductCategory
    {
        return ProductCategory::create([
            'name' => 'Kisspeptin',
            'slug' => $slug,
            'is_active' => $active,
        ]);
    }

    private function assertOneHopTo(string $from, string $to): void
    {
        $response = $this->get($from);

        $response->assertStatus(301);
        $location = (string) $response->headers->get('Location');
        $this->assertTrue(
            str_ends_with($location, $to),
            $from.' Location was '.$location
        );
    }

    public function test_kisspeptin_10_redirects_once_to_the_kisspeptin_encyclopedia_entry(): void
    {
        $this->seedKisspeptin();

        $this->assertOneHopTo('/encyclopedia/kisspeptin-10', '/encyclopedia/Kisspeptin');

        $this->get('/encyclopedia/kisspeptin-10?utm=qa')
            ->assertStatus(301)
            ->assertRedirect('/encyclopedia/Kisspeptin?utm=qa');

        // Letter-case alias and trailing slash also land in one hop.
        $this->assertOneHopTo('/encyclopedia/Kisspeptin-10', '/encyclopedia/Kisspeptin');
        $this->assertOneHopTo('/encyclopedia/kisspeptin-10/', '/encyclopedia/Kisspeptin');

        $this->get('/encyclopedia/article/kisspeptin-10')
            ->assertStatus(301)
            ->assertHeader('Location', url('/encyclopedia/Kisspeptin'));
    }

    public function test_lowercase_kisspeptin_still_redirects_once_to_the_stored_slug(): void
    {
        $this->seedKisspeptin();

        $this->assertOneHopTo('/encyclopedia/kisspeptin', '/encyclopedia/Kisspeptin');
    }

    public function test_kisspeptin_encyclopedia_entry_is_not_redirected(): void
    {
        $this->withoutVite();
        $this->seedKisspeptin();

        $this->get('/encyclopedia/Kisspeptin')
            ->assertOk()
            ->assertHeaderMissing('Location');
    }

    public function test_kisspeptin_10_still_404s_when_no_active_kisspeptin_entry_exists(): void
    {
        $this->get('/encyclopedia/kisspeptin-10')->assertNotFound();

        $this->seedKisspeptin('Kisspeptin', false);
        $this->get('/encyclopedia/kisspeptin-10')->assertNotFound();
    }

    public function test_sitemap_lists_the_kisspeptin_entry_and_not_the_alias(): void
    {
        $this->seedKisspeptin();

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<loc>https://peptidemap.com/encyclopedia/Kisspeptin</loc>', $xml);
        $this->assertStringNotContainsString('/encyclopedia/kisspeptin-10', $xml);
        $this->assertStringNotContainsString('<loc>https://peptidemap.com/encyclopedia/kisspeptin</loc>', $xml);
    }
}
