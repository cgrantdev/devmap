<?php

namespace App\Support\VendorPage;

use App\Models\VendorSetting;
use Illuminate\Support\Carbon;

/**
 * The one check every rating on a vendor page goes through (Advantage
 * Collective spec, Dec 7 2026, rule 3). A source counts only with:
 *
 * - a rating above 0 and inside the source's scale (1 to 5 for all of
 *   them),
 * - a whole-number review count of at least 1,
 * - for an outside source, a stored URL on that platform's own site; for
 *   Peptidemap's own reviews, at least 1 approved review.
 *
 * A source that does not count shows nowhere on the page: not in the trust
 * line, the Reputation cards, the sidebar, the default FAQ or the
 * imported review list. PepReviewPro is not a source here: Colin took it
 * off the storefront on Sep 30.
 *
 * Outside sources are shown without a link unless
 * peptidemap.vendor_page.link_rating_sources is on. Colin's rule since
 * Aug 27 / Sep 1 2026 is no links out to review platforms; the agency spec
 * asks for them, so the switch is his call.
 */
final class RatingSources
{
    public const OWN = 'peptidemap';

    /** Rating scale every supported source uses. */
    public const SCALE_MIN = 1.0;

    public const SCALE_MAX = 5.0;

    /**
     * Outside sources the storefront supports, in display order, with the
     * hosts their URL must be on.
     */
    public const PLATFORMS = [
        'trustpilot' => ['name' => 'Trustpilot', 'url_field' => 'trustpilot_url'],
        'google' => ['name' => 'Google', 'url_field' => 'google_reviews_url'],
        'reviews_io' => ['name' => 'Reviews.io', 'url_field' => 'reviews_io_url'],
    ];

    /**
     * Every source that counts: Peptidemap's own reviews first, then the
     * outside sources.
     *
     * @param  iterable<int, mixed>  $approvedReviews  the vendor's approved reviews (rating 1-5)
     * @return list<array<string, mixed>>
     */
    public static function counting(?VendorSetting $vs, iterable $approvedReviews): array
    {
        $own = self::own($approvedReviews);

        return array_values(array_filter([$own, ...self::external($vs)]));
    }

    /**
     * Peptidemap's own approved reviews, or null with none.
     *
     * @param  iterable<int, mixed>  $approvedReviews
     * @return array<string, mixed>|null
     */
    public static function own(iterable $approvedReviews): ?array
    {
        $sum = 0.0;
        $count = 0;
        foreach ($approvedReviews as $review) {
            $rating = self::rating(is_array($review) ? ($review['rating'] ?? null) : ($review->rating ?? null));
            if ($rating === null) {
                continue;
            }
            $sum += $rating;
            $count++;
        }
        if ($count < 1) {
            return null;
        }
        $avg = self::rating($sum / $count);
        if ($avg === null) {
            return null;
        }

        return [
            'key' => self::OWN,
            'name' => 'Peptidemap',
            'rating' => round($avg, 1),
            'count' => $count,
            // The review list further down this page.
            'url' => '#reviews',
            'external' => false,
            'checked_on' => null,
        ];
    }

    /**
     * Outside sources that count, from vendor_settings.external_ratings_json
     * and the platform URL fields.
     *
     * @return list<array<string, mixed>>
     */
    public static function external(?VendorSetting $vs): array
    {
        if (! $vs) {
            return [];
        }
        $stored = is_array($vs->external_ratings_json) ? $vs->external_ratings_json : [];
        $linked = (bool) config('peptidemap.vendor_page.link_rating_sources', false);

        $out = [];
        foreach (self::PLATFORMS as $key => $platform) {
            $entry = is_array($stored[$key] ?? null) ? $stored[$key] : [];
            $rating = self::rating($entry['rating'] ?? null);
            $count = self::count($entry['count'] ?? null);
            $url = self::url($vs->{$platform['url_field']} ?? null, $key)
                ?? self::url($entry['url'] ?? null, $key);
            if ($rating === null || $count === null || $url === null) {
                continue;
            }
            $checked = self::date($entry['last_checked'] ?? null);
            $out[] = [
                'key' => $key,
                'name' => $platform['name'],
                'rating' => round($rating, 1),
                'count' => $count,
                'url' => $linked ? $url : null,
                'external' => true,
                'checked_on' => $checked?->toDateString(),
            ];
        }

        return $out;
    }

    /**
     * Weighted average and total of the outside sources that count, for the
     * default "Is {vendor} reputable?" FAQ. Null without any.
     *
     * @return array{rating: float, count: int}|null
     */
    public static function externalAggregate(?VendorSetting $vs): ?array
    {
        $sum = 0.0;
        $total = 0;
        $stored = is_array($vs?->external_ratings_json) ? $vs->external_ratings_json : [];
        foreach (self::external($vs) as $source) {
            // The unrounded rating, so the figure matches the stored data.
            $rating = self::rating($stored[$source['key']]['rating'] ?? null) ?? (float) $source['rating'];
            $sum += $rating * $source['count'];
            $total += $source['count'];
        }

        return $total > 0 ? ['rating' => $sum / $total, 'count' => $total] : null;
    }

    /** A rating inside the 1 to 5 scale, or null. */
    public static function rating(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }
        $rating = (float) $value;
        if (! is_finite($rating) || $rating <= 0 || $rating < self::SCALE_MIN || $rating > self::SCALE_MAX) {
            return null;
        }

        return $rating;
    }

    /** A whole-number count of at least 1, or null. */
    public static function count(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 1 ? $value : null;
        }
        if (is_float($value)) {
            return (is_finite($value) && floor($value) === $value && $value >= 1 && $value <= PHP_INT_MAX) ? (int) $value : null;
        }
        if (is_string($value) && preg_match('/^\s*\d{1,9}\s*$/', $value)) {
            $count = (int) trim($value);

            return $count >= 1 ? $count : null;
        }

        return null;
    }

    /** The URL when it is an http(s) page on the platform's own site. */
    public static function url(mixed $value, string $platform): ?string
    {
        $url = trim((string) ($value ?? ''));
        if ($url === '' || ! preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return null;
        }

        $ok = match ($platform) {
            'trustpilot' => (bool) preg_match('/(^|\.)trustpilot\.com$/', $host),
            'google' => (bool) preg_match('/(^|\.)google\.[a-z]{2,3}(\.[a-z]{2})?$/', $host)
                || in_array($host, ['g.page', 'goo.gl', 'maps.app.goo.gl', 'g.co'], true),
            'reviews_io' => (bool) preg_match('/(^|\.)reviews\.(io|co\.uk)$/', $host),
            default => false,
        };

        return $ok ? $url : null;
    }

    /** A Y-m-d (or full date-time) that is not in the future, or null. */
    public static function date(mixed $value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            $day = Carbon::instance($value);
        } elseif (is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim($value), $m)) {
            // A day that exists: "2026-02-31" is refused, not rolled over.
            if (! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return null;
            }
            try {
                $day = Carbon::parse(trim($value));
            } catch (\Throwable) {
                return null;
            }
        } else {
            return null;
        }

        return $day->startOfDay()->lte(Carbon::today()) ? $day->startOfDay() : null;
    }
}
