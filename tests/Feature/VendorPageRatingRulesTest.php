<?php

namespace Tests\Feature;

use App\Models\VendorSetting;
use App\Support\VendorPage\RatingSources;
use App\Support\VendorPage\VendorPageData;
use Tests\TestCase;

/**
 * The one rating check on vendor pages (Advantage Collective spec, Dec 7
 * 2026, rule 3) and the small formatting rules of the trust line and the
 * "Ships internationally" badge. No database.
 */
class VendorPageRatingRulesTest extends TestCase
{
    public function test_a_rating_must_be_inside_the_scale(): void
    {
        $this->assertSame(4.5, RatingSources::rating(4.5));
        $this->assertSame(4.5, RatingSources::rating('4.5'));
        $this->assertSame(1.0, RatingSources::rating(1));
        $this->assertSame(5.0, RatingSources::rating('5'));
        $this->assertNull(RatingSources::rating(0));
        $this->assertNull(RatingSources::rating('0.0'));
        $this->assertNull(RatingSources::rating(0.5));
        $this->assertNull(RatingSources::rating(5.1));
        $this->assertNull(RatingSources::rating('n/a'));
        $this->assertNull(RatingSources::rating(null));
        $this->assertNull(RatingSources::rating(INF));
    }

    public function test_a_count_must_be_a_whole_number_of_at_least_one(): void
    {
        $this->assertSame(1, RatingSources::count(1));
        $this->assertSame(1250, RatingSources::count('1250'));
        $this->assertSame(12, RatingSources::count(12.0));
        $this->assertNull(RatingSources::count(0));
        $this->assertNull(RatingSources::count(-3));
        $this->assertNull(RatingSources::count(1.5));
        $this->assertNull(RatingSources::count('12.5'));
        $this->assertNull(RatingSources::count('1,250'));
        $this->assertNull(RatingSources::count(true));
        $this->assertNull(RatingSources::count(null));
    }

    public function test_a_source_link_must_be_on_the_platforms_own_site(): void
    {
        $this->assertNotNull(RatingSources::url('https://www.trustpilot.com/review/glow.example', 'trustpilot'));
        $this->assertNotNull(RatingSources::url('https://uk.trustpilot.com/review/glow.example', 'trustpilot'));
        $this->assertNotNull(RatingSources::url('https://www.google.com/maps/place/Glow', 'google'));
        $this->assertNotNull(RatingSources::url('https://g.page/r/glow', 'google'));
        $this->assertNotNull(RatingSources::url('https://www.reviews.io/company-reviews/store/glow', 'reviews_io'));

        $this->assertNull(RatingSources::url('https://www.trustpilot.com.evil.example/review/x', 'trustpilot'));
        $this->assertNull(RatingSources::url('https://evil.example/?trustpilot.com', 'trustpilot'));
        $this->assertNull(RatingSources::url('https://www.trustpilot.com/review/x', 'google'));
        $this->assertNull(RatingSources::url('javascript:alert(1)', 'trustpilot'));
        $this->assertNull(RatingSources::url('', 'trustpilot'));
        $this->assertNull(RatingSources::url('https://www.trustpilot.com/review/x', 'pepreviewpro'));
    }

    public function test_a_checked_date_must_exist_and_not_be_in_the_future(): void
    {
        $this->assertSame(now()->toDateString(), RatingSources::date(now()->toDateString())?->toDateString());
        $this->assertSame('2026-01-31', RatingSources::date('2026-01-31')?->toDateString());
        $this->assertNull(RatingSources::date('2026-02-31'));
        $this->assertNull(RatingSources::date(now()->addDays(2)->toDateString()));
        $this->assertNull(RatingSources::date('last week'));
        $this->assertNull(RatingSources::date(null));
    }

    public function test_own_reviews_count_only_with_a_valid_rating(): void
    {
        $own = RatingSources::own([['rating' => 5], ['rating' => 4], ['rating' => 0], ['rating' => null]]);
        $this->assertSame(RatingSources::OWN, $own['key']);
        $this->assertSame(4.5, $own['rating']);
        $this->assertSame(2, $own['count']);
        $this->assertSame('#reviews', $own['url']);

        $this->assertNull(RatingSources::own([]));
        $this->assertNull(RatingSources::own([['rating' => 0], ['rating' => 7]]));
    }

    public function test_an_outside_source_needs_rating_count_and_link_together(): void
    {
        $vs = $this->setting([
            'trustpilot_url' => 'https://www.trustpilot.com/review/glow.example',
            'external_ratings_json' => [
                'trustpilot' => ['rating' => 4.6, 'count' => 1250, 'last_checked' => '2026-01-05'],
                // No count.
                'google' => ['rating' => 4.9, 'count' => 0, 'url' => 'https://www.google.com/maps/place/Glow'],
                // Link on the wrong site.
                'reviews_io' => ['rating' => 4.5, 'count' => 20, 'url' => 'https://evil.example/reviews'],
                // Not a source on this page.
                'pepreviewpro' => ['rating' => 5, 'count' => 99, 'url' => 'https://pepreviewpro.com/x'],
            ],
        ]);

        $external = RatingSources::external($vs);
        $this->assertCount(1, $external);
        $this->assertSame('trustpilot', $external[0]['key']);
        $this->assertSame(4.6, $external[0]['rating']);
        $this->assertSame(1250, $external[0]['count']);
        $this->assertSame('2026-01-05', $external[0]['checked_on']);
        // No links out to review sites unless the switch is on.
        $this->assertNull($external[0]['url']);

        config(['peptidemap.vendor_page.link_rating_sources' => true]);
        $this->assertSame('https://www.trustpilot.com/review/glow.example', RatingSources::external($vs)[0]['url']);

        $aggregate = RatingSources::externalAggregate($vs);
        $this->assertSame(1250, $aggregate['count']);
        $this->assertEqualsWithDelta(4.6, $aggregate['rating'], 0.0001);
        $this->assertNull(RatingSources::externalAggregate($this->setting(['external_ratings_json' => []])));
    }

    public function test_peptidemap_reviews_come_first_and_nothing_counts_without_data(): void
    {
        $vs = $this->setting([
            'trustpilot_url' => 'https://www.trustpilot.com/review/glow.example',
            'external_ratings_json' => ['trustpilot' => ['rating' => 4.6, 'count' => 1250]],
        ]);

        $keys = array_column(RatingSources::counting($vs, [['rating' => 5]]), 'key');
        $this->assertSame([RatingSources::OWN, 'trustpilot'], $keys);

        $this->assertSame([], RatingSources::counting(null, []));
        $this->assertSame([], RatingSources::counting($this->setting([
            'external_rating_avg' => 4.8,
            'external_rating_count' => 300,
            'external_ratings_json' => ['trustpilot' => ['rating' => 0, 'count' => 0]],
        ]), []));
    }

    public function test_ships_internationally_comes_from_the_ships_to_list(): void
    {
        $this->assertTrue(VendorPageData::shipsAbroad(['United States', 'Canada'], 'United States'));
        $this->assertFalse(VendorPageData::shipsAbroad(['United States'], 'United States'));
        $this->assertFalse(VendorPageData::shipsAbroad([], 'United States'));
        $this->assertFalse(VendorPageData::shipsAbroad(['Canada'], null));
        $this->assertTrue(VendorPageData::shipsAbroad(['Canada', 'Mexico'], null));

        $this->assertSame(['fast_shipping'], VendorPageData::usps(['international', 'fast_shipping'], false));
        $this->assertSame(['fast_shipping', 'international'], VendorPageData::usps(['international', 'fast_shipping'], true));
        $this->assertSame(['international'], VendorPageData::usps(null, true));
        $this->assertSame([], VendorPageData::usps('international', false));
    }

    public function test_trust_line_numbers_are_formatted_like_the_mockups(): void
    {
        $this->assertSame('4.5', VendorPageData::rating(4.5));
        $this->assertSame('4.0', VendorPageData::rating(4));
        $this->assertSame('1 review', VendorPageData::reviews(1));
        $this->assertSame('1,250 reviews', VendorPageData::reviews(1250));
        $this->assertSame('4 Dec 2026', VendorPageData::date(new \DateTimeImmutable('2026-12-04 15:00:00')));
        $this->assertSame(2021, VendorPageData::year('2021'));
        $this->assertNull(VendorPageData::year(1800));
        $this->assertNull(VendorPageData::year((int) date('Y') + 1));
        $this->assertNull(VendorPageData::year('soon'));
    }

    /** @param  array<string, mixed>  $attributes */
    private function setting(array $attributes): VendorSetting
    {
        return (new VendorSetting())->forceFill($attributes);
    }
}
