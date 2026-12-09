<?php

namespace App\Support\VendorPage;

use App\Models\Brand;
use App\Models\VendorSetting;
use App\Support\VendorSubmissions;
use Illuminate\Support\Carbon;

/**
 * The smaller vendor page sections (Advantage Collective spec, Dec 7 2026):
 * the trust line under the H1 (section 2), Reputation (section 5), the
 * "Is this your company?" box (section 6) and the "Ships internationally"
 * badge (section 10.1). Each returns null, or leaves a part out, when the
 * data is missing: no placeholders.
 */
final class VendorPageData
{
    /** "4 Dec 2026", as in the agency mockups. */
    public const DATE_FORMAT = 'j M Y';

    public const USP_INTERNATIONAL = 'international';

    /**
     * "{Legal name} · {City or state}, {Country} · selling since {year}",
     * each review source that counts, and "Prices checked {date}".
     *
     * @param  list<array<string, mixed>>  $sources  RatingSources::counting()
     * @return array{facts: list<string>, sources: list<array{key: string, label: string, url: ?string}>, checked: ?string}
     */
    public static function trustLine(Brand $brand, ?VendorSetting $vs, ?string $country, array $sources, ?\DateTimeInterface $pricesChecked): array
    {
        $facts = [];
        $name = self::settingText($vs, 'legal_name') ?? trim((string) $brand->name);
        if ($name !== '') {
            $facts[] = $name;
        }
        $place = self::place($vs, $country);
        if ($place !== null) {
            $facts[] = $place;
        }
        $year = self::year($vs?->founded_year);
        if ($year !== null) {
            $facts[] = "selling since {$year}";
        }

        $links = [];
        foreach ($sources as $source) {
            $links[] = [
                'key' => (string) $source['key'],
                'label' => $source['name'].' '.self::rating((float) $source['rating']).' · '.self::reviews((int) $source['count']),
                'url' => $source['url'] ?? null,
            ];
        }

        return [
            'facts' => $facts,
            'sources' => $links,
            'checked' => $pricesChecked ? 'Prices checked '.self::date($pricesChecked) : null,
        ];
    }

    /**
     * One card per review source that counts, the agency's summary of what
     * reviewers mention, and the day the outside figures were checked. Null
     * when no source counts.
     *
     * @param  list<array<string, mixed>>  $sources  RatingSources::counting()
     * @return array<string, mixed>|null
     */
    public static function reputation(?VendorSetting $vs, array $sources): ?array
    {
        if ($sources === []) {
            return null;
        }

        $cards = [];
        $outside = [];
        foreach ($sources as $source) {
            $cards[] = [
                'key' => (string) $source['key'],
                'name' => (string) $source['name'],
                'rating' => self::rating((float) $source['rating']),
                'reviews' => self::reviews((int) $source['count']),
                'url' => $source['url'] ?? null,
            ];
            if (! empty($source['external'])) {
                $outside[] = $source['checked_on'] ?? null;
            }
        }

        // The outside figures were checked on the oldest of their dates,
        // and only a date every one of them has can be stated.
        $checked = null;
        if ($outside !== [] && ! in_array(null, $outside, true)) {
            sort($outside);
            $checked = 'Checked '.self::date(Carbon::parse($outside[0])).'.';
        }

        $summary = self::settingText($vs, 'reviews_summary');

        return [
            'cards' => $cards,
            'summary' => $summary !== null ? VendorPageHtml::text($summary) : null,
            'checked' => $checked,
        ];
    }

    /**
     * The box at the end of every vendor page. The same for every vendor,
     * so it says nothing about whether this one has an account.
     *
     * @return array{heading: string, text: string, button: string, url: string}
     */
    public static function company(): array
    {
        return [
            'heading' => 'Is this your company?',
            'text' => 'Add your lab reports and keep your details current from the vendor dashboard.',
            'button' => 'Update this listing',
            'url' => route('become-a-vendor', [], false),
        ];
    }

    /**
     * Whether the vendor ships outside its home country: a country in its
     * ships-to list that is not the one it is based in. With no home
     * country only two or more ship-to countries prove it.
     *
     * @param  list<string>  $shipsTo
     */
    public static function shipsAbroad(array $shipsTo, ?string $home): bool
    {
        $countries = [];
        foreach ($shipsTo as $country) {
            $key = mb_strtolower(trim((string) $country));
            if ($key !== '') {
                $countries[$key] = true;
            }
        }
        $home = mb_strtolower(trim((string) $home));
        if ($home === '') {
            return count($countries) >= 2;
        }
        unset($countries[$home]);

        return $countries !== [];
    }

    /**
     * The vendor's selling points with "Ships internationally" decided by
     * its ships-to list rather than by the stored pick.
     *
     * @param  mixed  $usps  vendor_settings.usps
     * @return list<string>
     */
    public static function usps(mixed $usps, bool $shipsAbroad): array
    {
        $keys = [];
        foreach (is_array($usps) ? $usps : [] as $key) {
            if (is_string($key) && $key !== self::USP_INTERNATIONAL && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }
        if ($shipsAbroad) {
            $keys[] = self::USP_INTERNATIONAL;
        }

        return $keys;
    }

    /** "New York, United States"; the country alone without a city or state. */
    public static function place(?VendorSetting $vs, ?string $country): ?string
    {
        $local = null;
        if ($vs && VendorSubmissions::ready()) {
            $local = self::clean($vs->city) ?? self::clean($vs->region);
        }
        $country = self::clean($country);
        $parts = array_values(array_filter([$local, $country]));

        return $parts === [] ? null : implode(', ', $parts);
    }

    /** A founding year that can be true: 1900 to this year. */
    public static function year(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }
        $year = (int) $value;

        return ($year >= 1900 && $year <= (int) date('Y')) ? $year : null;
    }

    public static function date(\DateTimeInterface $date): string
    {
        return Carbon::instance($date)->format(self::DATE_FORMAT);
    }

    /** "4.5". */
    public static function rating(float $rating): string
    {
        return number_format($rating, 1);
    }

    /** "14 reviews", "1 review", "1,250 reviews". */
    public static function reviews(int $count): string
    {
        return number_format($count).($count === 1 ? ' review' : ' reviews');
    }

    /** A new vendor-page text field, once its column exists and is set. */
    private static function settingText(?VendorSetting $vs, string $column): ?string
    {
        if (! $vs || ! VendorPageFields::ready()) {
            return null;
        }

        return self::clean($vs->getAttribute($column));
    }

    private static function clean(mixed $value): ?string
    {
        $text = trim(strip_tags((string) ($value ?? '')));

        return $text === '' ? null : $text;
    }
}
