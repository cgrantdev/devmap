<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ExternalReview;
use App\Models\PageContent;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\VendorCoa;
use App\Models\VendorProfileChange;
use App\Models\VendorSetting;
use App\Services\ExternalReviewFetcher;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Who can change what the vendor page shows (Advantage Collective spec,
 * Dec 7 2026). The agency and admins set the intro, page copy, facts and
 * review scores in Brand SEO. A vendor asks for a new legal name and
 * returns line and waits for approval; it never sets review scores, the
 * reviewers summary or review links, and never touches another vendor,
 * not even by a direct request. A view-only admin cannot save. Also the
 * "Checked {date}" each review source keeps through the weekly refresh.
 */
class VendorPageEditingTest extends TestCase
{
    use RefreshDatabase;

    private const TRUSTPILOT = 'https://www.trustpilot.com/review/acme.example';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_the_agency_saves_cleaned_copy_and_keeps_the_chips(): void
    {
        [$brand] = $this->vendor();

        $this->actingAs($this->agency())
            ->put('/admin/seo/brands/'.$brand->id, [
                'copy_sent' => 1,
                'intro_html' => '<ul class="chips"><li>Ships from the US</li><li class="chip-warn" onclick="steal()">No lab report yet</li></ul><script>alert(1)</script>',
                'body_html' => '<h2>About Acme</h2><p style="color:red">Body copy.</p><iframe src="https://evil.example/frame"></iframe>',
                'faqs' => [['question' => '<b>Where is Acme based?</b>', 'answer' => '<p>In <em>Austin</em>.</p>']],
            ])
            ->assertSessionHasNoErrors();

        $copy = PageContent::forPage(PageContent::BRAND, $brand->id);
        $this->assertNotNull($copy);
        $this->assertStringContainsString('<ul class="chips">', $copy->intro_html);
        $this->assertStringContainsString('<li class="chip-warn">No lab report yet</li>', $copy->intro_html);
        foreach (['<script', 'alert(', 'onclick'] as $gone) {
            $this->assertStringNotContainsString($gone, $copy->intro_html);
        }
        $this->assertStringContainsString('<h2>About Acme</h2>', $copy->body_html);
        $this->assertStringContainsString('<p>Body copy.</p>', $copy->body_html);
        $this->assertStringNotContainsString('<iframe', $copy->body_html);
        $this->assertStringNotContainsString('style=', $copy->body_html);
        // FAQ questions and answers are plain text.
        $this->assertSame([['question' => 'Where is Acme based?', 'answer' => 'In Austin.']], $copy->faqPairs());
    }

    public function test_the_agency_sets_the_facts_as_plain_text(): void
    {
        [$brand] = $this->vendor();
        $agency = $this->agency();

        $this->actingAs($agency)
            ->put('/admin/seo/brands/'.$brand->id, [
                'facts_sent' => 1,
                'legal_name' => '<b>Acme Research LLC</b>',
                'city' => 'Austin',
                'region' => 'Texas',
                'returns_summary' => 'Unopened vials within 30 days',
                'reviews_summary' => 'Reviewers mention <em>fast</em> shipping.',
            ])
            ->assertSessionHasNoErrors();

        $vs = $this->settings($brand);
        $this->assertSame('Acme Research LLC', $vs->legal_name);
        $this->assertSame('Austin', $vs->city);
        $this->assertSame('Texas', $vs->region);
        $this->assertSame('Unopened vials within 30 days', $vs->returns_summary);
        $this->assertSame('Reviewers mention fast shipping.', $vs->reviews_summary);

        // The returns line is one line of 120 characters at most.
        $this->actingAs($agency)
            ->put('/admin/seo/brands/'.$brand->id, [
                'facts_sent' => 1,
                'legal_name' => 'Acme Research LLC',
                'returns_summary' => str_repeat('a', 121),
            ])
            ->assertSessionHasErrors('returns_summary');
        $this->assertSame('Unopened vials within 30 days', $this->settings($brand)->returns_summary);
    }

    public function test_the_agency_sets_a_review_score_with_its_link_and_date(): void
    {
        [$brand] = $this->vendor();
        // A site the vendor page does not show; Brand SEO leaves it alone.
        $this->settings($brand)->forceFill(['external_ratings_json' => [
            'pepreviewpro' => ['url' => 'https://pepreviewpro.com/acme', 'platform' => 'PepReviewPro', 'rating' => 5, 'count' => 10],
        ]])->save();
        $checked = now()->subDays(2)->toDateString();

        $this->actingAs($this->agency())
            ->put('/admin/seo/brands/'.$brand->id, [
                'ratings_sent' => 1,
                'ratings' => [
                    'trustpilot' => ['rating' => '4.6', 'count' => '1250', 'url' => self::TRUSTPILOT, 'last_checked' => $checked],
                ],
            ])
            ->assertSessionHasNoErrors();

        $vs = $this->settings($brand);
        $this->assertSame(self::TRUSTPILOT, $vs->trustpilot_url);
        $entry = $vs->external_ratings_json['trustpilot'];
        $this->assertEqualsWithDelta(4.6, $entry['rating'], 0.0001);
        $this->assertSame(1250, $entry['count']);
        $this->assertTrue($entry['manual']);
        $this->assertSame($checked, $entry['last_checked']);
        $this->assertSame(10, $vs->external_ratings_json['pepreviewpro']['count']);
        // The overall score other pages use is recomputed from both.
        $this->assertSame(1260, (int) $vs->external_rating_count);
        $this->assertEqualsWithDelta(4.6, (float) $vs->external_rating_avg, 0.01);
    }

    public function test_a_review_score_that_breaks_the_rating_rule_is_refused(): void
    {
        [$brand] = $this->vendor();
        $agency = $this->agency();
        $good = ['rating' => '4.6', 'count' => '1250', 'url' => self::TRUSTPILOT, 'last_checked' => now()->toDateString()];
        $bad = [
            'rating' => ['rating' => '5.5'],
            'count' => ['count' => '1.5'],
            'url' => ['url' => 'https://evil.example/review/acme'],
            'last_checked' => ['last_checked' => now()->addDays(3)->toDateString()],
        ];

        foreach ($bad as $field => $change) {
            $this->actingAs($agency)
                ->put('/admin/seo/brands/'.$brand->id, ['ratings_sent' => 1, 'ratings' => ['trustpilot' => $change + $good]])
                ->assertSessionHasErrors('ratings.trustpilot.'.$field);
        }

        // A score needs its number of reviews and its link.
        $this->actingAs($agency)
            ->put('/admin/seo/brands/'.$brand->id, ['ratings_sent' => 1, 'ratings' => ['trustpilot' => ['rating' => '4.6']]])
            ->assertSessionHasErrors('ratings.trustpilot.rating');

        // Only the sites the vendor page supports.
        $this->actingAs($agency)
            ->put('/admin/seo/brands/'.$brand->id, ['ratings_sent' => 1, 'ratings' => ['yelp' => $good]])
            ->assertSessionHasErrors('ratings');

        $vs = $this->settings($brand);
        $this->assertNull($vs->trustpilot_url);
        $this->assertEmpty($vs->external_ratings_json);
    }

    public function test_a_vendor_cannot_use_brand_seo_even_by_a_direct_request(): void
    {
        [$brand, $vendor] = $this->vendor();

        $this->actingAs($vendor)
            ->put('/admin/seo/brands/'.$brand->id, $this->everything())
            ->assertRedirect('/admin/login');

        $this->assertNothingSaved($brand);
    }

    public function test_a_view_only_admin_cannot_save_brand_seo(): void
    {
        [$brand] = $this->vendor();
        $viewer = User::create([
            'name' => 'Viewer',
            'email' => 'viewer@example.test',
            'password' => bcrypt('x'),
            'role' => 'admin_viewer',
        ]);

        $this->actingAs($viewer)
            ->put('/admin/seo/brands/'.$brand->id, $this->everything())
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNothingSaved($brand);
    }

    public function test_a_vendor_cannot_change_review_links_on_its_own_page(): void
    {
        [$brand, $vendor] = $this->vendor();

        foreach (['trustpilot_url', 'google_reviews_url', 'reviews_io_url', 'pepreviewpro_url'] as $field) {
            $this->actingAs($vendor)
                ->postJson('/brand/acme/edit-field', ['field' => $field, 'value' => self::TRUSTPILOT])
                ->assertForbidden();
        }

        $vs = $this->settings($brand);
        $this->assertNull($vs->trustpilot_url);
        $this->assertNull($vs->google_reviews_url);
        $this->assertNull($vs->reviews_io_url);
        $this->assertNull($vs->pepreviewpro_url);

        // The other storefront fields still save.
        $this->actingAs($vendor)
            ->postJson('/brand/acme/edit-field', ['field' => 'tagline', 'value' => 'Fresh research peptides'])
            ->assertOk();
        $this->assertSame('Fresh research peptides', $this->settings($brand)->tagline);
    }

    public function test_a_vendor_asks_for_new_details_and_they_apply_once_approved(): void
    {
        [$brand, $vendor] = $this->vendor();

        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/details', [
                'legal_name' => '<b>Acme Research LLC</b>',
                'returns_summary' => 'Unopened vials within 30 days',
                // Not the vendor's to set: ignored.
                'reviews_summary' => 'Everyone loves us.',
                'trustpilot_url' => self::TRUSTPILOT,
                'ratings' => ['trustpilot' => ['rating' => '5', 'count' => '999', 'url' => self::TRUSTPILOT]],
            ])
            ->assertSessionHasNoErrors();

        $change = VendorProfileChange::where('brand_id', $brand->id)->sole();
        $this->assertSame('pending', $change->status);
        $this->assertSame(['legal_name' => 'Acme Research LLC', 'returns_summary' => 'Unopened vials within 30 days'], $change->changes);
        // Nothing changes before approval; the vendor sees the request.
        $this->assertNull($this->settings($brand)->legal_name);
        $details = $this->actingAs($vendor)->get('/vendor/coupon-page')->assertOk()->viewData('page')['props']['details'];
        $this->assertNull($details['legal_name']);
        $this->assertSame('Acme Research LLC', $details['pending']['changes']['legal_name']);

        $this->actingAs($this->admin())
            ->post('/admin/vendor-submissions/location/'.$change->id.'/approve')
            ->assertSessionHasNoErrors();

        $vs = $this->settings($brand);
        $this->assertSame('approved', $change->fresh()->status);
        $this->assertSame('Acme Research LLC', $vs->legal_name);
        $this->assertSame('Unopened vials within 30 days', $vs->returns_summary);
        $this->assertNull($vs->reviews_summary);
        $this->assertNull($vs->trustpilot_url);
        $this->assertEmpty($vs->external_ratings_json);
    }

    public function test_a_details_request_holds_only_what_changes(): void
    {
        [$brand, $vendor] = $this->vendor();
        $this->settings($brand)->forceFill(['legal_name' => 'Acme Research LLC'])->save();

        // Nothing new: refused, nothing stored.
        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/details', ['legal_name' => 'Acme Research LLC', 'returns_summary' => ''])
            ->assertSessionHasErrors('legal_name');
        // One line of 120 characters at most.
        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/details', ['legal_name' => 'Acme Research LLC', 'returns_summary' => str_repeat('a', 121)])
            ->assertSessionHasErrors('returns_summary');
        $this->assertSame(0, VendorProfileChange::count());

        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/details', ['legal_name' => 'Acme Research LLC', 'returns_summary' => 'Unopened vials within 30 days'])
            ->assertSessionHasNoErrors();
        $change = VendorProfileChange::sole();
        $this->assertSame(['returns_summary' => 'Unopened vials within 30 days'], $change->changes);

        // Approving it later keeps a name the team set in the meantime.
        $this->settings($brand)->forceFill(['legal_name' => 'Acme Research Inc'])->save();
        $this->actingAs($this->admin())
            ->post('/admin/vendor-submissions/location/'.$change->id.'/approve')
            ->assertSessionHasNoErrors();

        $vs = $this->settings($brand);
        $this->assertSame('Acme Research Inc', $vs->legal_name);
        $this->assertSame('Unopened vials within 30 days', $vs->returns_summary);
    }

    public function test_location_and_details_requests_share_one_review(): void
    {
        [$brand, $vendor] = $this->vendor();

        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/location', ['city' => 'Austin', 'region' => 'Texas'])
            ->assertSessionHasNoErrors();
        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/details', ['legal_name' => 'Acme Research LLC', 'returns_summary' => 'Unopened vials within 30 days'])
            ->assertSessionHasNoErrors();
        // A second details request replaces the first and keeps the city.
        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/details', ['legal_name' => 'Acme Labs LLC', 'returns_summary' => 'Unopened vials within 30 days'])
            ->assertSessionHasNoErrors();

        $change = VendorProfileChange::where('brand_id', $brand->id)->sole();
        $this->assertSame(
            ['city' => 'Austin', 'region' => 'Texas', 'legal_name' => 'Acme Labs LLC', 'returns_summary' => 'Unopened vials within 30 days'],
            $change->changes
        );

        $this->actingAs($this->admin())
            ->post('/admin/vendor-submissions/location/'.$change->id.'/approve')
            ->assertSessionHasNoErrors();

        $vs = $this->settings($brand);
        $this->assertSame('Austin', $vs->city);
        $this->assertSame('Texas', $vs->region);
        $this->assertSame('Acme Labs LLC', $vs->legal_name);
        $this->assertSame('Unopened vials within 30 days', $vs->returns_summary);
    }

    public function test_a_vendor_cannot_touch_another_vendor(): void
    {
        [$acme] = $this->vendor();
        [$other, $otherUser] = $this->vendor('other', 'Other Labs');

        // A request is always for the vendor's own record.
        $this->actingAs($otherUser)
            ->post('/vendor/coupon-page/details', ['brand_id' => $acme->id, 'legal_name' => 'Taken Over LLC'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, VendorProfileChange::where('brand_id', $acme->id)->count());
        $change = VendorProfileChange::where('brand_id', $other->id)->sole();

        // No inline edits on another storefront.
        $this->actingAs($otherUser)
            ->postJson('/brand/acme/edit-field', ['field' => 'tagline', 'value' => 'Taken over'])
            ->assertForbidden();

        // No approving its own request.
        $this->actingAs($otherUser)
            ->post('/admin/vendor-submissions/location/'.$change->id.'/approve')
            ->assertRedirect('/admin/login');

        $this->assertSame('pending', $change->fresh()->status);
        $this->assertNull($this->settings($other)->legal_name);
        $this->assertNull($this->settings($acme)->legal_name);
        $this->assertNull($this->settings($acme)->tagline);
    }

    public function test_a_coa_can_name_only_one_of_the_vendors_own_listings(): void
    {
        Storage::fake('public');
        [$acme, $vendor] = $this->vendor();
        [$other] = $this->vendor('other', 'Other Labs');
        $category = ProductCategory::create(['name' => 'BPC-157', 'slug' => 'bpc-157', 'is_active' => true]);
        $mine = $this->listing($acme, $category);
        $theirs = $this->listing($other, $category);

        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/coas', $this->coa(['product_id' => $theirs->id]))
            ->assertSessionHasErrors('product_id');
        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/coas', $this->coa(['product_id' => 999999]))
            ->assertSessionHasErrors('product_id');
        $this->assertSame(0, VendorCoa::count());

        $this->actingAs($vendor)
            ->post('/vendor/coupon-page/coas', $this->coa(['product_id' => $mine->id, 'batch' => 'B-77']))
            ->assertSessionHasNoErrors();

        $coa = VendorCoa::sole();
        $this->assertSame($acme->id, (int) $coa->brand_id);
        $this->assertSame($mine->id, (int) $coa->product_id);
        $this->assertSame('B-77', $coa->batch);
        $this->assertSame('pending', $coa->status);

        // The form lists only the vendor's own listings.
        $choices = $this->actingAs($vendor)->get('/vendor/coupon-page')->assertOk()->viewData('page')['props']['coaProducts'];
        $this->assertSame([['id' => $mine->id, 'label' => 'BPC-157 10mg']], $choices);
    }

    public function test_imported_reviews_carry_the_date_of_the_newest_import(): void
    {
        Http::fake();
        [$brand] = $this->vendor();
        $vs = $this->settings($brand);
        $vs->forceFill([
            'trustpilot_url' => self::TRUSTPILOT,
            // Looked up by hand before the newest import, so the import wins.
            'external_ratings_json' => ['trustpilot' => [
                'rating' => 4.0, 'count' => 10, 'manual' => true, 'last_checked' => now()->subDays(10)->toDateString(),
            ]],
        ])->save();
        $this->imported($brand, 'trustpilot', [5, 4], now()->subDays(2));

        $entry = (new ExternalReviewFetcher())->refresh($vs->fresh())['trustpilot'];

        $this->assertEqualsWithDelta(4.5, $entry['rating'], 0.0001);
        $this->assertSame(2, $entry['count']);
        $this->assertFalse($entry['manual']);
        $this->assertSame(now()->subDays(2)->toDateString(), $entry['last_checked']);
        Http::assertNothingSent();
    }

    public function test_a_dated_hand_entry_stays_over_older_imports(): void
    {
        Http::fake();
        [$brand] = $this->vendor();
        $checked = now()->subDays(2)->toDateString();
        $vs = $this->settings($brand);
        $vs->forceFill([
            'trustpilot_url' => self::TRUSTPILOT,
            'external_ratings_json' => ['trustpilot' => ['rating' => 4.6, 'count' => 1250, 'manual' => true, 'last_checked' => $checked]],
        ])->save();
        $this->imported($brand, 'trustpilot', [1], now()->subDays(10));

        $entry = (new ExternalReviewFetcher())->refresh($vs->fresh())['trustpilot'];

        $this->assertEqualsWithDelta(4.6, $entry['rating'], 0.0001);
        $this->assertSame(1250, $entry['count']);
        $this->assertTrue($entry['manual']);
        $this->assertSame($checked, $entry['last_checked']);
        Http::assertNothingSent();
    }

    public function test_an_undated_hand_entry_gives_way_to_imports_as_before(): void
    {
        Http::fake();
        [$brand] = $this->vendor();
        $vs = $this->settings($brand);
        $vs->forceFill([
            'trustpilot_url' => self::TRUSTPILOT,
            'external_ratings_json' => ['trustpilot' => ['rating' => 4.6, 'count' => 1250, 'manual' => true]],
        ])->save();
        $this->imported($brand, 'trustpilot', [3], now()->subDays(30));

        $entry = (new ExternalReviewFetcher())->refresh($vs->fresh())['trustpilot'];

        $this->assertSame(1, $entry['count']);
        $this->assertFalse($entry['manual']);
        $this->assertSame(now()->subDays(30)->toDateString(), $entry['last_checked']);
        Http::assertNothingSent();
    }

    public function test_numbers_kept_from_before_keep_their_date(): void
    {
        Http::fake();
        [$brand] = $this->vendor();
        $checked = now()->subDays(5)->toDateString();
        $vs = $this->settings($brand);
        // Google is never read from its own page, so the stored numbers stay.
        $vs->forceFill([
            'google_reviews_url' => 'https://www.google.com/maps/place/Acme',
            'external_ratings_json' => ['google' => ['rating' => 4.9, 'count' => 384, 'manual' => true, 'last_checked' => $checked]],
        ])->save();

        $sources = (new ExternalReviewFetcher())->refresh($vs->fresh());

        $this->assertSame(['google'], array_keys($sources));
        $this->assertSame(384, $sources['google']['count']);
        $this->assertSame($checked, $sources['google']['last_checked']);
        Http::assertNothingSent();
    }

    public function test_reviews_set_manual_dates_the_numbers(): void
    {
        [$brand] = $this->vendor();
        $this->settings($brand)->forceFill(['trustpilot_url' => self::TRUSTPILOT])->save();

        $this->artisan('reviews:set-manual', ['brand' => 'acme', 'platform' => 'trustpilot', 'rating' => '4.7', 'count' => '240'])
            ->assertSuccessful()
            ->run();

        $entry = $this->settings($brand)->external_ratings_json['trustpilot'];
        $this->assertSame(240, $entry['count']);
        $this->assertTrue($entry['manual']);
        $this->assertSame(now()->toDateString(), $entry['last_checked']);
    }

    /** Every Brand SEO change at once, for the requests that must fail. */
    private function everything(): array
    {
        return [
            'copy_sent' => 1,
            'intro_html' => '<p>The best vendor anywhere.</p>',
            'facts_sent' => 1,
            'legal_name' => 'Acme Research LLC',
            'reviews_summary' => 'Everyone loves us.',
            'ratings_sent' => 1,
            'ratings' => ['trustpilot' => ['rating' => '5', 'count' => '999', 'url' => self::TRUSTPILOT]],
        ];
    }

    private function assertNothingSaved(Brand $brand): void
    {
        $vs = $this->settings($brand);
        $this->assertNull($vs->legal_name);
        $this->assertNull($vs->reviews_summary);
        $this->assertNull($vs->trustpilot_url);
        $this->assertEmpty($vs->external_ratings_json);
        $this->assertNull(PageContent::forPage(PageContent::BRAND, $brand->id));
    }

    /** @param  array<string, mixed>  $extra */
    private function coa(array $extra): array
    {
        return [
            'file' => UploadedFile::fake()->create('coa.pdf', 200, 'application/pdf'),
            'compound' => 'BPC-157 10mg',
            'lab' => 'Janoshik',
        ] + $extra;
    }

    private function listing(Brand $brand, ProductCategory $category): Product
    {
        // Slugs are unique across the site.
        return Product::create([
            'name' => 'BPC-157 10mg',
            'slug' => 'bpc-157-10mg-'.$brand->id,
            'brand_id' => $brand->id,
            'product_category_id' => $category->id,
            'product_type' => 'Peptide',
            'size_mg' => '10mg',
            'price' => 50,
            'status' => 'active',
            'hidden' => false,
            'product_url' => "https://{$brand->slug}.example/bpc-157",
        ]);
    }

    /** @param  list<int>  $ratings */
    private function imported(Brand $brand, string $source, array $ratings, CarbonInterface $on): void
    {
        foreach ($ratings as $i => $rating) {
            ExternalReview::create([
                'brand_id' => $brand->id,
                'source' => $source,
                'source_review_id' => "{$source}-{$brand->id}-{$i}",
                'rating' => $rating,
                'body' => 'Review '.($i + 1).'.',
                'published_at' => $on->copy()->subDay(),
                'imported_at' => $on,
            ]);
        }
    }

    private function settings(Brand $brand): VendorSetting
    {
        return VendorSetting::where('brand_id', $brand->id)->firstOrFail();
    }

    /** @return array{0: Brand, 1: User} */
    private function vendor(string $slug = 'acme', string $name = 'Acme'): array
    {
        $user = User::create([
            'name' => $name,
            'email' => $slug.'@example.test',
            'password' => bcrypt('x'),
            'role' => 'vendor',
        ]);
        // email_verified_at is not fillable; vendor routes need a verified email.
        $user->forceFill(['email_verified_at' => now()])->save();

        $brand = Brand::create(['name' => $name, 'slug' => $slug, 'is_active' => true]);
        $brand->user_id = $user->id;
        $brand->save();
        VendorSetting::create([
            'brand_id' => $brand->id,
            'approval_status' => 'approved',
            'status' => 1,
            'coupon_code' => 'PMAP',
            'coupon_discount_percent' => 10,
        ]);

        return [$brand, $user];
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Julia',
            'email' => 'julia@example.test',
            'password' => bcrypt('x'),
            'role' => 'admin',
        ]);
    }

    private function agency(): User
    {
        $agency = User::create([
            'name' => 'Agency',
            'email' => 'agency@example.test',
            'password' => bcrypt('x'),
            'role' => 'seo_agency',
        ]);
        // Admin routes need a verified email from everyone but admins.
        $agency->forceFill(['email_verified_at' => now()])->save();

        return $agency;
    }
}
