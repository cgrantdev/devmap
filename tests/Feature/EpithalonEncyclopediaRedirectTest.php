<?php

namespace Tests\Feature;

use App\Models\ProductCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Epithalon is a spelling of the live epitalon encyclopedia entry.
 * The alias lives in EncyclopediaSlug::FAMILIES, the same map that
 * sends ss-31 to elamipretide. The stored slug stays epitalon.
 */
class EpithalonEncyclopediaRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        ProductCategory::create([
            'name' => 'Epitalon',
            'slug' => 'epitalon',
            'is_active' => true,
        ]);
    }

    public function test_epithalon_redirects_to_the_epitalon_encyclopedia_entry(): void
    {
        $response = $this->get('/encyclopedia/epithalon');

        $response->assertStatus(301);
        $location = (string) $response->headers->get('Location');
        $this->assertTrue(
            str_ends_with($location, '/encyclopedia/epitalon'),
            'Location was '.$location
        );

        $this->get('/encyclopedia/epithalon?utm=qa')
            ->assertStatus(301)
            ->assertRedirect('/encyclopedia/epitalon?utm=qa');

        $this->get('/encyclopedia/article/epithalon')
            ->assertStatus(301)
            ->assertHeader('Location', url('/encyclopedia/epitalon'));
    }

    public function test_epitalon_encyclopedia_entry_is_not_redirected(): void
    {
        $this->withoutVite();

        $this->get('/encyclopedia/epitalon')
            ->assertOk()
            ->assertHeaderMissing('Location');
    }
}
