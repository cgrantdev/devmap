<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\PageContent;
use App\Models\Product;
use App\Models\VendorCertificationClaim;
use App\Models\VendorCoa;
use App\Models\VendorSetting;
use App\Support\CompareSlug;
use App\Support\CouponPageSeo;
use App\Support\FaqPage;
use App\Support\PriceCheck;
use App\Support\ProductRowCurrency;
use App\Support\VendorSubmissions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Coupon-code landing pages — /coupon/{brand-slug}.
 *
 * Colin Sep 16 — GSC showed "glow aminos coupon code" at pos 9.3
 * with 74 imp/mo, "glow aminos discount code" at pos 9.9, and
 * similar patterns for every partner brand. Google was giving us
 * borderline page-1 for coupon-code intent but our /brand/{slug}
 * storefront isn't optimized for that query — the H1 doesn't say
 * "coupon" anywhere. A dedicated /coupon/{slug} page with
 * "{Brand} Coupon Code" as the H1 + code prominent + click-through
 * to the affiliate URL closes the intent gap. Same brand data,
 * one narrow purpose.
 *
 * Dec 2026, the agency's coupon-page mockup (BioCollex): live sale
 * banner, vendor facts, every price with the code applied, vendor
 * COAs and links to other vendors' codes, for every vendor. The H1,
 * intro, About copy and FAQs stay with the agency's coupon editor.
 */
class CouponController extends Controller
{
    /**
     * Read by couponBoostActive() and standardCoupon() for the sale
     * banner. Not storefront fields: this page maps them into its own
     * props and never serializes the model.
     */
    private const BOOST_COLUMNS = [
        'coupon_boost_starts_at',
        'coupon_boost_code',
        'coupon_discount_previous_percent',
        'coupon_code_previous',
    ];

    /** Sale end dates are entered and shown in Eastern time. */
    private const SALE_TZ = 'America/New_York';

    /**
     * Price rows in the page: eight show, the rest wait behind the button
     * (agency spec, Dec 3 2026). A bigger catalog links its brand page for
     * the full list.
     */
    private const PRICE_ROWS = 50;

    public function show(string $slug)
    {
        $brand = Brand::where('slug', $slug)
            ->where('is_active', true)
            // feed_last_synced_at and prices_confirmed_at date the prices
            // (PriceCheck). The code check columns feed the "Code last
            // verified" card, and city and region (approved in
            // /admin/vendor-submissions) the shipping card and About. None
            // of them is serialized.
            ->with(['vendorSetting' => fn ($q) => $q->forPublic()->addSelect([
                ...self::BOOST_COLUMNS,
                'feed_last_synced_at',
                ...(PriceCheck::ready() ? ['prices_confirmed_at'] : []),
                ...(VendorSetting::codeCheckReady() ? VendorSetting::CODE_CHECK_COLUMNS : []),
                ...(VendorSubmissions::ready() ? ['city', 'region'] : []),
            ])->with('location')])
            ->firstOrFail();

        $vs = $brand->vendorSetting;
        // No coupon? 404 out — a coupon landing page with no code is
        // worse than not existing; Google would rank it for the query
        // then bounce visitors when they realize there's no discount.
        abort_unless($vs && !empty($vs->coupon_code), 404);

        $productCount = Product::visible()
            ->where('status', 'active')
            ->where('brand_id', $brand->id)
            ->count();

        $lowest = Product::visible()
            ->where('status', 'active')
            ->where('brand_id', $brand->id)
            ->where(function ($q) {
                $q->where('discount_price', '>', 0)
                  ->orWhere(function ($qq) { $qq->whereNull('discount_price')->where('price', '>', 0); });
            })
            // Same figure as LEAST(COALESCE(discount_price, price), price).
            // CASE is used so the page runs on SQLite as well as MySQL.
            ->selectRaw('CASE WHEN discount_price IS NOT NULL AND discount_price > 0 AND discount_price < price THEN discount_price ELSE price END as effective')
            ->orderBy('effective')
            ->limit(1)
            ->value('effective');

        $couponCode = strtoupper($vs->coupon_code);
        $percentOff = CouponPageSeo::percentOff($vs->coupon_discount_percent);
        // The day the agency or an admin last applied this code at
        // checkout, if within 30 days (set in Coupon SEO).
        $codeVerified = VendorSetting::codeCheckReady() ? $vs->codeVerifiedOn() : null;

        $affiliateUrl = $vs->referral_url ?: ($vs->shop_url ?: $vs->website);

        // SEO — coupon-intent queries want the code + brand in the title
        // and description, per the GSC "glow aminos coupon code" cluster.
        $seoTitle = CouponPageSeo::defaultTitle($brand->name, $couponCode, $percentOff);
        $seoDescription = CouponPageSeo::defaultDescription($brand->name, $couponCode, $percentOff, $productCount);

        // Agency copy (/admin/seo/coupons, Nov 2026): title, meta, H1,
        // intro, body and FAQs. Each part replaces its default.
        $copy = PageContent::forPage(PageContent::COUPON, $brand->id);
        $copyFaqs = $copy ? $copy->faqPairs() : [];
        if ($copy?->title) {
            $seoTitle = $copy->title;
        }
        if ($copy?->meta_description) {
            $seoDescription = $copy->meta_description;
        }

        // Schema.org DiscountOffer + Organization — signals to Google
        // this page is a legitimate coupon listing, not affiliate spam.
        $schema = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'Offer',
                'name' => "{$brand->name} coupon: {$couponCode}",
                'description' => $seoDescription,
                'priceCurrency' => 'USD',
                'availability' => 'https://schema.org/InStock',
                'url' => url("/coupon/{$slug}"),
                'seller' => [
                    '@type' => 'Organization',
                    'name' => $brand->name,
                    'url' => $affiliateUrl,
                ],
                'category' => 'CouponCode',
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => url('/')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Coupons', 'item' => url('/coupon')],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $brand->name, 'item' => url("/coupon/{$slug}")],
                ],
            ],
        ];
        // FAQPage only from the agency FAQs the page shows. The default
        // Q&A blocks never had one.
        if ($faqSchema = FaqPage::schema($copyFaqs, url("/coupon/{$slug}").'#faq')) {
            $schema[] = $faqSchema;
        }

        $seo = [
            'key' => 'coupon',
            'title' => $seoTitle,
            'description' => $seoDescription,
            'og_title' => $seoTitle,
            'og_description' => $seoDescription,
            'url' => url("/coupon/{$slug}"),
            'canonical' => url("/coupon/{$slug}"),
            'og_image' => \App\Support\OgImageUrl::coupon($slug),
            'image' => \App\Support\OgImageUrl::coupon($slug),
            'schema' => $schema,
        ];
        if ($copy?->h1) {
            $seo['h1'] = $copy->h1;
        }
        session(['page_seo_data' => $seo]);

        $prices = $this->priceRows($brand);
        $rows = $prices['rows'];
        $priceCheck = PriceCheck::latest($prices['imported'], $vs);
        $shipsTo = $vs->shipsToLocations()->pluck('name')->values()->all();
        $usps = is_array($vs->usps) ? array_values(array_filter($vs->usps, 'is_string')) : [];
        $coas = VendorCoa::cardsFor($brand);

        return Inertia::render('Frontend/Coupon', [
            'brand' => [
                'id' => $brand->id,
                'name' => $brand->name,
                'slug' => $brand->slug,
                'logo' => $vs->logo ? asset('storage/' . $vs->logo) : null,
                'website' => $vs->website,
                'shop_url' => $vs->shop_url,
                // Colin 10/21 SEO push — surface the brand's unique
                // description on the coupon page body. Previously every
                // coupon page was templated identically down to the FAQ,
                // so Google saw ~30 near-duplicate URLs. Prefer vendor-
                // authored description, fall back to AI-generated.
                'description' => $vs->description ?: $vs->generated_description,
                'location' => $vs->location?->name,
            ],
            'coupon' => [
                'code' => $couponCode,
                'percent_off' => $percentOff,
                'affiliate_url' => $affiliateUrl,
                'lowest_price' => $lowest ? (float) $lowest : null,
                'product_count' => $productCount,
            ],
            'copy' => $copy ? [
                'h1' => $copy->h1,
                'intro_html' => $copy->intro_html,
                'body_html' => $copy->body_html,
                'faqs' => $copyFaqs,
            ] : null,
            'seo' => $seo,
            'sales' => $this->liveSales($brand, $vs, $couponCode),
            'facts' => $this->trustFacts($brand, $vs, $usps, $shipsTo, $codeVerified),
            'codeVerified' => $codeVerified?->format('M j, Y'),
            'prices' => array_slice($rows, 0, self::PRICE_ROWS),
            'pricesTotal' => count($rows),
            'highlights' => self::highlights($rows),
            // The last time the prices were checked: import, sync or by
            // hand, whichever is newest. No record, no date.
            'pricesChecked' => $priceCheck['checked']?->format('M j, Y'),
            // An import or sync has refreshed these prices in the last 30
            // days. A check by hand never makes this claim.
            'pricesAuto' => PriceCheck::automatic($priceCheck['automatic']),
            'testing' => [
                'lab_tested' => in_array('lab_tested', $usps, true),
                'coa_per_batch' => in_array('coa_per_batch', $usps, true),
                'notes' => self::clip($vs->independent_testing_notes, 600),
                'coas' => $coas,
            ],
            'about' => $this->aboutFacts($vs, $shipsTo, $rows),
            'compareLinks' => $prices['compare_links'],
            'moreCodes' => $this->moreCodes($brand),
        ]);
    }

    /**
     * Every listing with its price before and after the code, most
     * expensive first. Repeat rows of one offer are collapsed. Also the
     * newest import stamp on these listings (products.last_scraped_at, which
     * every import writes on each product it reads; PriceCheck adds the sync
     * and hand records) and the vendor's two biggest compounds, for the
     * default About block's compare links. updated_at also moves when the
     * image mirror or a recategorisation saves a row, so it says nothing
     * about prices.
     *
     * @return array{rows: list<array<string, mixed>>, imported: ?Carbon, compare_links: list<array{name: string, url: string}>}
     */
    private function priceRows(Brand $brand): array
    {
        $products = Product::with([
                'brand' => fn ($q) => $q->forCard(),
                'brand.vendorSetting' => fn ($q) => $q->forCard(),
                'brand.vendorSetting.location:id,name',
                'category:id,name,slug,is_active',
            ])
            ->visible()
            ->where('brand_id', $brand->id)
            ->where('status', 'active')
            ->orderBy('products.id')
            ->get();

        $imported = null;
        $compounds = [];
        foreach ($products as $product) {
            $stamp = $product->last_scraped_at;
            if ($stamp instanceof \DateTimeInterface && ($imported === null || $stamp > $imported)) {
                $imported = Carbon::instance($stamp);
            }

            // Compare links skip the vendor-labelled GLP compounds, like
            // the compound line on the rows below.
            $category = $product->category;
            $compareSlug = $category ? CompareSlug::canonical($category->slug) : null;
            if ($compareSlug && $category->is_active && !in_array(trim($category->name), Product::VENDOR_LABEL_COMPOUNDS, true)) {
                $compounds[$compareSlug] ??= ['name' => trim($category->name), 'url' => '/compare/'.$compareSlug, 'count' => 0];
                $compounds[$compareSlug]['count']++;
            }
        }
        uasort($compounds, fn ($a, $b) => $b['count'] <=> $a['count']);
        $compareLinks = array_map(
            fn ($c) => ['name' => $c['name'], 'url' => $c['url']],
            array_slice(array_values($compounds), 0, 2)
        );

        $rows = [];
        $cards = ProductRowCurrency::collapseDuplicates($products->map(fn (Product $p) => ProductRowCurrency::cardRow($p)));
        foreach ($cards as $row) {
            $price = (float) ($row['price'] ?? 0);
            $sale = (float) ($row['discount_price'] ?? 0);
            // The vendor's own sale price counts as the price before the code.
            $listed = ($sale > 0 && ($price <= 0 || $sale < $price)) ? $sale : $price;
            if ($listed <= 0) {
                continue;
            }
            $final = (float) ($row['final_price'] ?? $listed);

            $name = trim((string) ($row['display_name'] ?: $row['name']));
            $compound = trim((string) ($row['category']['name'] ?? ''));
            // Shown under the name, except where the name already starts
            // with it or the vendor labels the compound its own way.
            $showCompound = $compound !== ''
                && !in_array($compound, Product::VENDOR_LABEL_COMPOUNDS, true)
                && !str_starts_with(mb_strtolower($name), mb_strtolower($compound));
            $size = trim((string) ($row['size_mg'] ?? ''));
            if (preg_match('/^\d+(\.\d+)?$/', $size)) {
                $size .= 'mg';
            }

            // The product's own page on Peptidemap (Colin, Dec 4 2026). The
            // Shop button is the way out to the store.
            $productSlug = trim((string) ($row['slug'] ?? ''));

            $rows[] = [
                'id' => $row['id'],
                'url' => $productSlug !== '' ? "/product/{$brand->slug}/{$productSlug}/{$row['id']}" : null,
                'name' => $name,
                'compound' => $showCompound ? $compound : null,
                'size' => $size !== '' ? $size : null,
                'price' => round($listed, 2),
                'final_price' => round($final, 2),
                'saves' => round(max(0, $listed - $final), 2),
                'per_mg' => $row['price_per_mg'],
                'currency' => $row['currency_symbol'],
            ];
        }
        usort($rows, fn ($a, $b) => [$b['price'], $a['name']] <=> [$a['price'], $b['name']]);

        return ['rows' => $rows, 'imported' => $imported, 'compare_links' => $compareLinks];
    }

    /**
     * "Where {code} saves the most": the three rows the code saves most on
     * (the bigger price first on a tie), picked from every row, not only the
     * ones in the table. None when the code changes no price.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function highlights(array $rows): array
    {
        $saving = array_filter($rows, fn (array $row) => $row['saves'] > 0);
        if ($saving === []) {
            return [];
        }
        // usort is stable, so equal rows keep the table's order.
        usort($rows, fn ($a, $b) => [$b['saves'], $b['price']] <=> [$a['saves'], $a['price']]);

        return array_slice($rows, 0, 3);
    }

    /**
     * Sales running now: a coupon boost (the code's % raised for a set
     * time) and the vendor's live storefront promotions. Each shows as a
     * banner until it ends, then the standing offer is all that's left.
     *
     * @return list<array{title: string, code: ?string, ends_label: ?string, detail: ?string}>
     */
    private function liveSales(Brand $brand, VendorSetting $vs, string $code): array
    {
        $sales = [];

        if ($vs->couponBoostActive()) {
            [$standardPercent, $standardCode] = $vs->standardCoupon();
            $pct = CouponPageSeo::percentOff($vs->coupon_discount_percent);
            $standardPct = CouponPageSeo::percentOff($standardPercent);
            $after = null;
            if ($standardCode && $standardPct) {
                $after = strcasecmp(trim((string) $standardCode), $code) === 0
                    ? "Then the standing {$standardPct}% offer returns."
                    : "Then the standing {$standardPct}% offer returns with code ".strtoupper(trim((string) $standardCode)).'.';
            }
            $sales[] = [
                'title' => $pct ? "{$pct}% off with code {$code}" : "Code {$code}",
                'code' => null,
                'ends_label' => $this->saleEnd($vs->coupon_boost_expires_at),
                'detail' => $after,
            ];
        }

        $promotions = $brand->livePromotions()
            ->with('category:id,name,slug')
            ->orderBy('ends_at')
            ->orderBy('id')
            ->get();
        foreach ($promotions as $promo) {
            $detail = implode(' ', array_filter([
                $promo->description ? rtrim(trim($promo->description), '.').'.' : null,
                $promo->terms ? rtrim(trim($promo->terms), '.').'.' : null,
                $promo->category ? 'Applies to '.$promo->category->name.'.' : null,
                $promo->stacks_with_affiliate ? "Stacks with {$code}." : null,
            ]));
            $sales[] = [
                // The banner adds its own full stop.
                'title' => rtrim(trim((string) $promo->title), '.!'),
                'code' => $promo->code ? strtoupper(trim($promo->code)) : null,
                'ends_label' => $this->saleEnd($promo->ends_at),
                'detail' => $detail !== '' ? $detail : null,
            ];
        }

        return $sales;
    }

    private function saleEnd(?\DateTimeInterface $endsAt): ?string
    {
        return $endsAt ? Carbon::instance($endsAt)->setTimezone(self::SALE_TZ)->format('M j') : null;
    }

    /**
     * The proof strip, as the agency's Dec 2026 spec lists it. A card shows
     * only when its data exists: the last code check (within 30 days, for
     * the code shown), the Peptidemap rating (approved reviews left on
     * Peptidemap, never imported ones), three testing claims the vendor
     * states, and one shipping card. Peptidemap tests no products.
     *
     * @param  list<string>  $usps
     * @param  list<string>  $shipsTo
     * @return list<array{title: string, detail: string}>
     */
    private function trustFacts(Brand $brand, VendorSetting $vs, array $usps, array $shipsTo, ?Carbon $codeVerified): array
    {
        $stated = 'Stated by '.$brand->name;
        $facts = [];

        if ($codeVerified) {
            $facts[] = ['title' => 'Code last verified', 'detail' => $codeVerified->format('M j, Y')];
        }

        $reviews = (int) ($brand->rating_count ?? 0);
        $average = (float) ($brand->rating_average ?? 0);
        if ($reviews > 0 && $average > 0) {
            $facts[] = [
                'title' => 'Peptidemap rating',
                'detail' => number_format($average, 1).' from '.number_format($reviews).' review'.($reviews === 1 ? '' : 's'),
            ];
        }

        // An approved 7+ compound testing claim is third-party testing the
        // vendor has stated, with COAs Julia reviewed.
        $tested = in_array('lab_tested', $usps, true)
            || VendorCertificationClaim::where('brand_id', $brand->id)
                ->where('type', VendorCertificationClaim::TYPE_TESTING_7X)
                ->where('status', 'approved')
                ->exists();
        if ($tested) {
            $facts[] = ['title' => 'Third-party lab tested', 'detail' => $stated];
        }
        if (in_array('coa_per_batch', $usps, true)) {
            $facts[] = ['title' => 'COA with every batch', 'detail' => $stated];
        }
        if (in_array('high_purity', $usps, true)) {
            $facts[] = ['title' => '99%+ purity', 'detail' => $stated];
        }

        if ($shipping = $this->shippingFact($brand, $vs, $usps, $shipsTo)) {
            $facts[] = $shipping;
        }

        return $facts;
    }

    /**
     * One shipping card. "Same-day shipping" when the vendor's shipping
     * policy says so, or when they ticked it and wrote no policy; a written
     * policy wins over the tick (Certified Pep ticks same-day but its policy
     * says next business day). Otherwise where the vendor ships, from its
     * ships-to list rather than the "Ships internationally" tick, which
     * disagreed with that list for 33 of 36 vendors in Dec 2026. The
     * vendor's approved city, when there is one, says where it ships from.
     *
     * @param  list<string>  $usps
     * @param  list<string>  $shipsTo
     * @return array{title: string, detail: string}|null
     */
    private function shippingFact(Brand $brand, VendorSetting $vs, array $usps, array $shipsTo): ?array
    {
        $policy = trim((string) $vs->shipping_info);
        $hasPolicy = $policy !== '' && !preg_match('~^https?://\S+$~i', $policy);
        $sameDay = $hasPolicy
            ? (bool) preg_match('/\bsame[\s-]?day\b/i', $policy)
            : in_array('same_day_shipping', $usps, true);
        $destinations = self::shipsToPhrase($shipsTo);
        $place = self::placePhrase($vs);

        if ($sameDay) {
            return [
                'title' => 'Same-day shipping',
                'detail' => match (true) {
                    $place !== null && $destinations !== null => "Ships from {$place} to {$destinations}",
                    $place !== null => "Ships from {$place}",
                    $destinations !== null => 'Ships to '.$destinations,
                    default => 'Stated by '.$brand->name,
                },
            ];
        }
        if ($destinations === null) {
            return null;
        }
        $hq = $vs->location?->name;

        return [
            'title' => 'Ships to '.$destinations,
            'detail' => match (true) {
                $place !== null => 'Based in '.$place,
                $hq !== null => 'Based in '.self::countryPhrase($hq),
                default => 'Listed by '.$brand->name,
            },
        ];
    }

    /** "Austin, Texas": the vendor's approved city and region, or null without a city. */
    private static function placePhrase(VendorSetting $vs): ?string
    {
        if (! VendorSubmissions::ready()) {
            return null;
        }
        $city = trim((string) $vs->city);
        if ($city === '') {
            return null;
        }
        $region = trim((string) $vs->region);

        return $region !== '' ? "{$city}, {$region}" : $city;
    }

    /**
     * "the United States", "Canada and the United States", "27 countries".
     *
     * @param  list<string>  $shipsTo
     */
    private static function shipsToPhrase(array $shipsTo): ?string
    {
        $count = count($shipsTo);

        return match (true) {
            $count === 0 => null,
            $count <= 4 => self::joinList(array_map(fn ($c) => self::countryPhrase($c), $shipsTo)),
            default => "{$count} countries",
        };
    }

    /**
     * Facts for the default About block. Agency body copy replaces it.
     *
     * @param  list<string>  $shipsTo
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function aboutFacts(VendorSetting $vs, array $shipsTo, array $rows): array
    {
        $payment = is_array($vs->payment_methods) ? array_values(array_filter($vs->payment_methods, 'is_string')) : [];
        $prices = array_column($rows, 'price');

        return [
            'founded' => $vs->founded_year ?: null,
            // "Austin, Texas, United States" with an approved city.
            'based_in' => ($place = self::placePhrase($vs))
                ? implode(', ', array_filter([$place, $vs->location?->name]))
                : ($vs->location?->name ? self::countryPhrase($vs->location->name) : null),
            'ships_to' => self::shipsToPhrase($shipsTo),
            'shipping' => self::shortText($vs->shipping_info),
            'payment' => $payment ? implode(', ', $payment) : null,
            'returns' => self::shortText($vs->return_policy),
            'catalog' => $prices ? [
                'count' => count($rows),
                'min' => min($prices),
                'max' => max($prices),
                'currency' => $rows[0]['currency'],
            ] : null,
        ];
    }

    /**
     * Four other vendors' coupon pages, the same four on every visit
     * (agency spec, Dec 3 2026). Every vendor with a coupon page (an active
     * brand with a code, as in show() and the sitemap) sits on a ring in a
     * fixed shuffled order: by crc32 of its id. A page links the vendors
     * ringSteps() places after it, so every coupon page is linked from
     * exactly four others (fewer only when there are four vendors or
     * fewer). Shown biggest discount first; codes without a known % go
     * last. The page links the full list on /deals.
     *
     * @return list<array{name: string, slug: string, percent: ?int, code: string}>
     */
    private function moreCodes(Brand $brand): array
    {
        $ring = Brand::where('is_active', true)
            ->whereHas('vendorSetting', fn ($q) => $q->whereNotNull('coupon_code')->where('coupon_code', '!=', ''))
            ->with(['vendorSetting' => fn ($q) => $q->select(['id', 'brand_id', 'coupon_code', 'coupon_discount_percent'])])
            ->get(['id', 'name', 'slug'])
            ->sort(fn (Brand $a, Brand $b) => [crc32('coupon-links:'.$a->id), $a->id] <=> [crc32('coupon-links:'.$b->id), $b->id])
            ->values();

        $count = $ring->count();
        $at = $ring->search(fn (Brand $b) => $b->id === $brand->id);
        $picks = $at === false
            // Not on the ring (its code is blank to the database): the
            // first four others.
            ? $ring->reject(fn (Brand $b) => $b->id === $brand->id)->take(4)
            : collect(self::ringSteps($count))->map(fn (int $step) => $ring[($at + $step) % $count]);

        return $picks
            ->map(fn (Brand $b) => [
                'name' => $b->name,
                'slug' => $b->slug,
                'percent' => CouponPageSeo::percentOff($b->vendorSetting?->coupon_discount_percent),
                'code' => strtoupper(trim((string) $b->vendorSetting?->coupon_code)),
            ])
            ->sortBy([['percent', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * How many places along the ring a page's four links sit. Four
     * different steps between 1 and $count - 1 mean four different
     * vendors, never the page itself, and four pages linking each vendor.
     * From 12 vendors: 1, 2, 5 and 11. No two of their differences are
     * equal, so from 21 vendors no two pages share more than one link.
     * Fewer vendors spread the four evenly; five or fewer link all the
     * others.
     *
     * @return list<int>
     */
    private static function ringSteps(int $count): array
    {
        if ($count <= 5) {
            return $count > 1 ? range(1, $count - 1) : [];
        }
        if ($count >= 12) {
            return [1, 2, 5, 11];
        }

        return array_map(fn (int $k) => 1 + intdiv($k * $count, 4), range(0, 3));
    }

    /** "the United States", "Canada". */
    private static function countryPhrase(string $country): string
    {
        $country = trim($country);
        $needsThe = str_starts_with($country, 'United ')
            || in_array($country, ['Netherlands', 'Czech Republic', 'Philippines', 'Bahamas'], true);

        return ($needsThe ? 'the ' : '').$country;
    }

    /** @param  list<string>  $items */
    private static function joinList(array $items): string
    {
        if (count($items) < 2) {
            return implode('', $items);
        }
        $last = array_pop($items);

        return implode(', ', $items).' and '.$last;
    }

    /** A vendor-written line short enough for a facts list, or null. */
    private static function shortText(?string $text, int $max = 160): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        return ($text !== '' && mb_strlen($text) <= $max) ? $text : null;
    }

    /** Vendor-written text cut at a word near $max characters, or null. */
    private static function clip(?string $text, int $max): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        // Fourth argument: cut at a word boundary.
        return $text !== '' ? Str::limit($text, $max, '…', true) : null;
    }
}
