<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\ImageHelper;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\PageContent;
use App\Models\VendorSetting;
use App\Support\AgencyFields;
use App\Support\VendorPage\RatingSources;
use App\Support\VendorPage\VendorPageFields;
use App\Support\VendorPage\VendorPageHtml;
use App\Support\VendorSubmissions;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Narrow slice of /admin/vendors that only exposes brand-page SEO
 * fields + the handful of on-page content fields the SEO agency needs
 * to set a brand up right (logo, body description, Why Choose bullets,
 * title/meta/OG).
 *
 * Everything else on the vendor record — approval status, ships-to,
 * affiliate URL, coupon code, pricing, feed/scraper config, API keys,
 * contact details, promo state, admin notes — is NOT reachable from
 * here. Field-level lock on save: we only touch the whitelisted
 * columns, nothing else on the row changes.
 *
 * Vendor page rebuild (Advantage Collective spec, Dec 7 2026): the intro
 * under the H1, the vendor facts the page shows (legal name, city or
 * state, a one-line returns summary, what reviewers mention) and the
 * review scores per site (score, number of reviews, link, date checked).
 * Scores and the reviewers summary are set here and in the admin only;
 * vendors never edit them.
 */
class SeoBrandsController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $brands = Brand::query()
            ->where('is_active', true) // agency only sees live vendors
            ->with('vendorSetting:brand_id,seo_page_title,seo_description,seo_og_title,seo_og_description,logo,description')
            ->when($q, fn ($b) => $b
                ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
                    ->orWhere('slug', 'like', "%{$q}%")))
            ->orderBy('name')
            ->paginate(50)->withQueryString();

        return Inertia::render('Admin/SeoBrands', [
            'brands' => $brands,
            'q' => $q,
        ]);
    }

    public function edit(Brand $brand)
    {
        $brand->loadMissing('vendorSetting');
        $vs = $brand->vendorSetting;
        $copy = PageContent::forPage(PageContent::BRAND, $brand->id);
        return Inertia::render('Admin/SeoBrandEdit', [
            // H1, main copy and FAQs (Jake, Nov 17 2026). False until the
            // database update that adds page_contents has run.
            'copyReady' => PageContent::ready(),
            'brand' => [
                'id' => $brand->id,
                'name' => $brand->name,
                'slug' => $brand->slug,
                'logo' => $vs?->logo ? '/storage/' . ltrim($vs->logo, '/') : null,
                'description' => $vs?->description ?? '',
                'why_choose_bullets' => $vs?->why_choose_bullets ?? [],
                'seo_page_title' => $vs?->seo_page_title ?? '',
                'seo_description' => $vs?->seo_description ?? '',
                'seo_og_title' => $vs?->seo_og_title ?? '',
                'seo_og_description' => $vs?->seo_og_description ?? '',
                'storefront_url' => "/brand/{$brand->slug}",
                'h1' => $copy?->h1 ?? '',
                'intro_html' => $copy?->intro_html ?? '',
                'body_html' => $copy?->body_html ?? '',
                'faqs' => $copy ? $copy->faqPairs() : [],
                'legal_name' => VendorPageFields::ready() ? ($vs?->legal_name ?? '') : '',
                'returns_summary' => VendorPageFields::ready() ? ($vs?->returns_summary ?? '') : '',
                'reviews_summary' => VendorPageFields::ready() ? ($vs?->reviews_summary ?? '') : '',
                'city' => VendorSubmissions::ready() ? ($vs?->city ?? '') : '',
                'region' => VendorSubmissions::ready() ? ($vs?->region ?? '') : '',
                'ratings' => self::ratingRows($vs),
            ],
            // False until the 2026_12_08 database update has run.
            'factsReady' => VendorPageFields::ready(),
            'locationReady' => VendorSubmissions::ready(),
        ]);
    }

    public function update(Request $request, Brand $brand)
    {
        $data = $request->validate([
            'description' => 'nullable|string|max:5000',
            'why_choose_bullets' => 'nullable|array|max:8',
            'why_choose_bullets.*' => 'nullable|string|max:200',
            'seo_page_title' => 'nullable|string|max:70',
            'seo_description' => 'nullable|string|max:300',
            'seo_og_title' => 'nullable|string|max:120',
            'seo_og_description' => 'nullable|string|max:300',
            'logo' => 'nullable|image|mimes:jpeg,png,webp,svg|max:2048',
            // Set by the editor that carries the H1 / copy / FAQ fields, so
            // an older form without them never clears saved copy.
            'copy_sent' => 'nullable|boolean',
            // The same for the vendor facts and the review scores.
            'facts_sent' => 'nullable|boolean',
            'legal_name' => 'nullable|string|max:160',
            'city' => 'nullable|string|max:80',
            'region' => 'nullable|string|max:80',
            'returns_summary' => 'nullable|string|max:120',
            'reviews_summary' => 'nullable|string|max:200',
            'ratings_sent' => 'nullable|boolean',
            'ratings' => 'nullable|array',
        ] + AgencyFields::rules(), AgencyFields::messages());
        $ratings = $request->boolean('ratings_sent') ? self::ratingsFrom($request) : null;

        $vs = $brand->vendorSetting;
        if (!$vs) {
            return back()->with('error', 'This vendor has no settings record yet.');
        }

        // Field-level lock — only touch the whitelisted columns. Approval
        // status, ships-to, affiliate URL, coupon, feed, scraper, pricing,
        // promos, contact info are untouched on save.
        $vs->description = $data['description'] ?? null;
        $vs->why_choose_bullets = array_values(array_filter($data['why_choose_bullets'] ?? [], fn ($b) => trim((string) $b) !== ''));
        $vs->seo_page_title = $data['seo_page_title'] ?? null;
        $vs->seo_description = $data['seo_description'] ?? null;
        $vs->seo_og_title = $data['seo_og_title'] ?? null;
        $vs->seo_og_description = $data['seo_og_description'] ?? null;

        if ($request->hasFile('logo')) {
            $logoFile = $request->file('logo');
            $ext = strtolower($logoFile->getClientOriginalExtension());
            $mime = $logoFile->getMimeType();
            if ($ext === 'svg' || $mime === 'image/svg+xml') {
                $filename = Str::random(40) . '.svg';
                $logoFile->storeAs('vendor_logos', $filename, 'public');
                $vs->logo = 'vendor_logos/' . $filename;
            } else {
                $filename = ImageHelper::convertToWebP($logoFile, 'vendor_logos');
                $vs->logo = 'vendor_logos/' . $filename;
            }
        }

        if ($request->boolean('facts_sent')) {
            // Plain text only. Each column is set only once it exists.
            if (VendorPageFields::ready()) {
                $vs->legal_name = VendorPageHtml::text($data['legal_name'] ?? null);
                $vs->returns_summary = VendorPageHtml::text($data['returns_summary'] ?? null);
                $vs->reviews_summary = VendorPageHtml::text($data['reviews_summary'] ?? null);
            }
            if (VendorSubmissions::ready()) {
                $vs->city = VendorPageHtml::text($data['city'] ?? null);
                $vs->region = VendorPageHtml::text($data['region'] ?? null);
            }
        }
        if ($ratings !== null) {
            self::applyRatings($vs, $ratings);
        }

        $vs->save();

        // The vendor page reads this copy on every request, so there is no
        // page cache to clear and nothing else on the site is touched.
        if ($request->boolean('copy_sent') && PageContent::ready()) {
            AgencyFields::save(PageContent::BRAND, (string) $brand->id, [
                'h1' => $data['h1'] ?? null,
                'intro_html' => $data['intro_html'] ?? null,
                'body_html' => $data['body_html'] ?? null,
                // Plain text: the page prints questions and answers as text.
                'faqs' => VendorPageHtml::faqs(is_array($data['faqs'] ?? null) ? $data['faqs'] : []),
            ], false, fn (?string $html): ?string => VendorPageHtml::clean($html));
        }

        return back()->with('success', 'Brand SEO updated.');
    }

    /** Labels the review refresh job stores (ExternalReviewFetcher). */
    private const PLATFORM_LABELS = [
        'trustpilot' => 'Trustpilot',
        'google' => 'Google Reviews',
        'reviews_io' => 'Reviews.io',
    ];

    /**
     * One editor row per review site the vendor page supports, from the
     * stored scores and the site link.
     *
     * @return list<array{key: string, name: string, rating: string, count: string, url: string, last_checked: string}>
     */
    private static function ratingRows(?VendorSetting $vs): array
    {
        $stored = is_array($vs?->external_ratings_json) ? $vs->external_ratings_json : [];
        $rows = [];
        foreach (RatingSources::PLATFORMS as $key => $platform) {
            $entry = is_array($stored[$key] ?? null) ? $stored[$key] : [];
            $rows[] = [
                'key' => $key,
                'name' => $platform['name'],
                'rating' => isset($entry['rating']) && is_numeric($entry['rating']) ? (string) (float) $entry['rating'] : '',
                'count' => isset($entry['count']) && is_numeric($entry['count']) ? (string) (int) $entry['count'] : '',
                'url' => (string) ($vs?->{$platform['url_field']} ?: ($entry['url'] ?? '')),
                'last_checked' => is_string($entry['last_checked'] ?? null) ? $entry['last_checked'] : '',
            ];
        }

        return $rows;
    }

    /**
     * The review scores sent from the editor, checked against the vendor
     * page's rating rule: a score from 1 to 5, a whole number of reviews of
     * 1 or more and a link on the site's own domain, all three together or
     * none. The date checked may not be in the future.
     *
     * @return array<string, array{rating: ?float, count: ?int, url: ?string, last_checked: ?string}>
     */
    private static function ratingsFrom(Request $request): array
    {
        $rows = $request->input('ratings');
        $rows = is_array($rows) ? $rows : [];
        $errors = [];
        foreach (array_keys($rows) as $key) {
            if (! isset(RatingSources::PLATFORMS[$key])) {
                $errors['ratings'] = 'Only Trustpilot, Google and Reviews.io scores can be set here.';
            }
        }

        $out = [];
        foreach (RatingSources::PLATFORMS as $key => $platform) {
            $row = is_array($rows[$key] ?? null) ? $rows[$key] : [];
            $name = $platform['name'];
            $ratingIn = trim((string) ($row['rating'] ?? ''));
            $countIn = trim((string) ($row['count'] ?? ''));
            $urlIn = trim((string) ($row['url'] ?? ''));
            $dateIn = trim((string) ($row['last_checked'] ?? ''));

            $rating = $ratingIn === '' ? null : RatingSources::rating($ratingIn);
            $count = $countIn === '' ? null : RatingSources::count($countIn);
            $url = $urlIn === '' ? null : RatingSources::url($urlIn, $key);
            $checked = $dateIn === '' ? null : RatingSources::date($dateIn);

            if ($ratingIn !== '' && $rating === null) {
                $errors["ratings.{$key}.rating"] = "{$name}: the score must be a number from 1 to 5.";
            }
            if ($countIn !== '' && $count === null) {
                $errors["ratings.{$key}.count"] = "{$name}: the number of reviews must be a whole number, 1 or more.";
            }
            if ($urlIn !== '' && ($url === null || strlen($urlIn) > 512)) {
                $errors["ratings.{$key}.url"] = "{$name}: the link must be the vendor's page on {$name}'s own site.";
            }
            if ($dateIn !== '' && $checked === null) {
                $errors["ratings.{$key}.last_checked"] = "{$name}: the date checked must be a real date, not in the future.";
            }
            if (($ratingIn !== '' || $countIn !== '') && ($ratingIn === '' || $countIn === '' || $urlIn === '')) {
                $errors["ratings.{$key}.rating"] ??= "{$name}: give the score, the number of reviews and the link together, or leave the score and number blank.";
            }

            $out[$key] = [
                'rating' => $rating,
                'count' => $count,
                'url' => $url,
                'last_checked' => $checked?->toDateString(),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /**
     * Stores the scores where the vendor page and the weekly refresh read
     * them (vendor_settings.external_ratings_json and the site links), and
     * recomputes the overall average the other pages use, as
     * reviews:set-manual does. Sites the vendor page does not support
     * (PepReviewPro) are left as they are.
     *
     * @param  array<string, array{rating: ?float, count: ?int, url: ?string, last_checked: ?string}>  $ratings
     */
    private static function applyRatings(VendorSetting $vs, array $ratings): void
    {
        $stored = is_array($vs->external_ratings_json) ? $vs->external_ratings_json : [];
        foreach ($ratings as $key => $row) {
            $vs->{RatingSources::PLATFORMS[$key]['url_field']} = $row['url'];
            if ($row['url'] === null && $row['rating'] === null) {
                unset($stored[$key]);

                continue;
            }
            $entry = ['url' => $row['url'], 'platform' => self::PLATFORM_LABELS[$key]];
            if ($row['rating'] !== null && $row['count'] !== null) {
                $entry['rating'] = $row['rating'];
                $entry['count'] = $row['count'];
                $entry['manual'] = true;
                if ($row['last_checked'] !== null) {
                    $entry['last_checked'] = $row['last_checked'];
                }
            }
            $stored[$key] = $entry;
        }

        $sum = 0.0;
        $total = 0;
        foreach ($stored as $entry) {
            if (is_array($entry) && ! empty($entry['rating']) && ! empty($entry['count'])) {
                $sum += (float) $entry['rating'] * (int) $entry['count'];
                $total += (int) $entry['count'];
            }
        }

        $vs->external_ratings_json = $stored;
        $vs->external_rating_avg = $total > 0 ? round($sum / $total, 2) : null;
        $vs->external_rating_count = $total;
    }
}
