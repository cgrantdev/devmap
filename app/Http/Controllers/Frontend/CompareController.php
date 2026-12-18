<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Brand;
use App\Models\SeoPage;
use App\Models\VendorSetting;
use App\Support\CatalogCrossLinks;
use App\Support\CompareHubBlurb;
use App\Support\ComparePageSeo;
use App\Support\ProductPageSeo;
use App\Support\ComparePriceStats;
use App\Support\ProductRowCurrency;
use App\Support\VsPageSeo;
use App\Support\VsPairIndexing;
use App\Support\CompareSlug;
use App\Support\ElamipretideMotsCCompareFaqs;
use App\Support\EncyclopediaSlug;
use App\Support\CompoundDisplay;
use App\Support\RetatrutideCompareNarrative;
use App\Support\RetatrutideSemaglutideCompareCopy;
use App\Support\RetatrutideTirzepatideCompareCopy;
use App\Support\EloralintideTirzepatideCompareCopy;
use App\Support\BpcTb500CompareCopy;
use App\Support\CagrilintideSemaglutideCompareCopy;
use App\Support\KlowCompareCopy;
use App\Support\OrforglipronOralSemaglutideComparePage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class CompareController extends Controller
{
    /**
     * The ordered list of featured compound category IDs for the compare page.
     * Maintained manually to match the product team's priority list.
     */
    /**
     * Compounds shown on /compare, in priority order. First 13 are the
     * user-curated 'top' list — the obesity GLP-1s, the popular blends,
     * and the highest-traffic singles. The rest are filled out by remaining
     * categories with healthy product counts so the page displays ~25 compounds
     * total. Categories that don't exist in the DB are silently skipped, so
     * additions here are safe even if the underlying category doesn't exist
     * yet.
     */
    public const FEATURED_COMPOUND_NAMES = [
        // Top priority (in the order the user requested)
        'Retatrutide',
        'Tirzepatide',
        'Semaglutide',
        'Tesamorelin',
        'BPC-157 / TB-500',
        'GHK-Cu',
        'GLOW',
        'KLOW',
        'CJC-1295 / Ipamorelin',
        'MOTS-c',
        'BPC-157',
        'NAD+',
        'Glutathione',
        // Then other popular compounds, ranked by current product count
        'Ipamorelin',
        'AOD-9604',
        'CJC-1295',
        'TB-500',
        'Sermorelin',
        'Cagrilintide',
        '5-AMINO-1MQ',
        'PT-141',
        'IGF-1 LR3',
        'Kisspeptin',
        'SS-31',
        'Tesofensine',
        // Colin Sep 16 — added from GSC "buy {compound}" bleed report:
        //   buy epitalon (48 imp, pos 42.8)
        //   buy kpv 10mg (58 imp, pos 59.4)
        //   buy bremelanotide (30 imp, pos 61.5)
        // Each has 60+ active products so /compare/{slug} lands with
        // real data, not an empty shell.
        'Epitalon',
        'KPV',
        'Bremelanotide',
    ];

    /**
     * Curated head-to-head pairs surfaced on the /compare hub, in every
     * per-compound compare page's "Compare with…" strip, and in the sitemap.
     * Single source of truth so the sitemap and the UI never drift.
     * Slugs must be in alphabetical order (canonical form) and must resolve
     * to active ProductCategory rows.
     */
    public const FEATURED_VS_PAIRS = [
        ['a' => 'semaglutide',   'b' => 'tirzepatide',   'tagline' => 'The two big GLP-1s'],
        ['a' => 'bpc-157',       'b' => 'tb-500',        'tagline' => 'Two peptides often compared'],
        ['a' => 'cjc-1295',      'b' => 'ipamorelin',    'tagline' => 'Growth-hormone secretagogue duo'],
        ['a' => 'bpc-157',       'b' => 'ghk-cu',        'tagline' => 'Two research peptides often listed together'],
        ['a' => 'retatrutide',   'b' => 'tirzepatide',   'tagline' => 'Triple vs. dual incretin agonist'],
        ['a' => 'mots-c',        'b' => 'nad',           'tagline' => 'Two mitochondrial research listings'],
        ['a' => 'ipamorelin',    'b' => 'tesamorelin',   'tagline' => 'GHRH vs GHRP'],
        ['a' => 'ipamorelin',    'b' => 'sermorelin',    'tagline' => 'Two GH-axis research peptides'],
        ['a' => 'aod-9604',      'b' => 'tesamorelin',   'tagline' => 'Two catalog peptides often compared'],
        ['a' => 'retatrutide',   'b' => 'semaglutide',   'tagline' => 'Two GLP-1-class listings often compared'],
        ['a' => 'ghk-cu',        'b' => 'tb-500',        'tagline' => 'Two research peptides often compared'],
        ['a' => '5-amino-1mq',   'b' => 'mots-c',        'tagline' => 'Metabolic peptides'],
        ['a' => 'bpc-157',       'b' => 'ipamorelin',    'tagline' => 'Two research peptides, listed side by side'],
        // PT-141 is the research code. The active category slug is bremelanotide.
        ['a' => 'bremelanotide', 'b' => 'kisspeptin',    'tagline' => 'Melanocortin vs. kisspeptin research'],
        ['a' => 'cagrilintide',  'b' => 'semaglutide',   'tagline' => 'Two catalog peptides often compared'],
    ];

    /**
     * Short compare-side spellings rewritten before alphabetical order,
     * so /compare/cagrilintide-vs-reta, /compare/kisspeptin-vs-pt-141,
     * and /compare/glow-vs-klow each 301 once to the live pair and keep
     * the query string. "klow" is the short side for the category
     * klow-blend-ghk-cu-bpc-157-tb-500-kpv.
     *
     * @var array<string, string>
     */
    private const VS_SIDE_ALIASES = [
        'reta' => 'retatrutide',
        // Revisit if a PT-141 category is ever reactivated.
        'pt-141' => 'bremelanotide',
        'pt141' => 'bremelanotide',
        'klow' => 'klow-blend-ghk-cu-bpc-157-tb-500-kpv',
    ];

    /** @var array<string, string|null> Resolved logo URLs by stored path. */
    private array $logoUrls = [];

    // Display-name overrides live in App\Support\CompoundDisplay so
    // ProductsController + CompareController stay in sync. Semaglutide,
    // Tirzepatide, and Retatrutide map to GLP1-S / GLP2-T / GLP3-R for
    // vendor-friendly optics; SEO stays intact because we split the
    // display label from the raw compound name used in URLs, meta
    // title, meta description, and schema.org fields.

    public function index(Request $request)
    {
        // The hub reads every priced listing once (a few seconds uncached).
        // Cache it per filter set for 10 minutes under a fixed key. Not
        // FrontendCache: its versioned keys change on every bust (up to
        // once a minute while scrapers run), and the database cache store
        // never deletes a row whose key is not read again. Logged-in users
        // get a live build.
        $filterKey = md5(json_encode([
            trim((string) $request->get('location', '')),
            trim((string) $request->get('verified', '')),
            trim((string) $request->get('usp', '')),
        ]));
        $hub = auth()->check()
            ? $this->buildHub()
            : \Illuminate\Support\Facades\Cache::remember(
                // v3: prices_updated_iso is the import date (Dec 2026).
                'compare:hub:v3:'.$filterKey,
                600,
                fn () => $this->buildHub()
            );
        // "Updated 2 hours ago" is relative to now, not to the cache write.
        $updatedIso = $hub['prices_updated_iso'] ?? null;

        // Generate SEO data (editable via Admin -> Settings -> SEO Pages, key: "compare")
        $defaultTitle = 'Compare Peptide Vendors Side-by-Side — Peptidemap';
        $defaultDescription = 'Compare research peptide listings and prices across vendors, including GLP-1s, BPC-157, GHK-Cu, and TB-500. Catalog data only: RUO.';

        $seoPage = SeoPage::where('key', 'compare')->first();
        $compareTitle = ProductPageSeo::storedTitle($seoPage?->title, $defaultTitle);
        $compareDescription = ProductPageSeo::storedDescription($seoPage?->description, $defaultDescription);
        $seo = [
            'key' => 'compare',
            'title' => $compareTitle,
            'description' => $compareDescription,
            'og_title' => ProductPageSeo::storedTitle($seoPage?->og_title, $compareTitle),
            'og_description' => ProductPageSeo::storedDescription($seoPage?->og_description, $compareDescription),
            'og_image' => $seoPage?->og_image ?: \App\Support\OgImageUrl::page('compare'),
            'image' => $seoPage?->og_image ?: \App\Support\OgImageUrl::page('compare'),
            'url' => url('/compare'),
        ];

        // Store SEO data in session for Blade template access (server-rendered OG/Twitter tags)
        session(['page_seo_data' => $seo]);

        // Location comes from the header picker (?location=), which
        // listingQuery() applies to the hub and the compound pages alike.
        return Inertia::render('Frontend/Compare', [
            'compounds' => $hub['compounds'],
            'totals' => [
                'compounds' => count($hub['compounds']),
                'vendors' => $hub['vendor_count'],
                'listings' => $hub['listing_count'],
                'prices_updated_iso' => $updatedIso,
                'prices_updated_human' => $updatedIso
                    ? \Carbon\Carbon::parse($updatedIso)->diffForHumans()
                    : null,
            ],
            'featuredPairs' => $this->resolveFeaturedPairs(),
            'seo' => $seo,
        ]);
    }

    /**
     * One hub row per compound with a compare page (the set the sitemap
     * lists), built from a single chunked pass over every priced listing
     * with the request's location / verified / usp filters applied.
     * Featured compounds lead in FEATURED_COMPOUND_NAMES order, then the
     * rest by vendor count.
     *
     * Prices follow the compound page's summary strip: the lowest listed
     * USD single-vial price and lowest listed $/mg from ComparePriceStats.
     * Compounds with no qualifying vial (blends, kits, non-USD vendors)
     * show their cheapest listing instead. After-code prices stay on the
     * compound page.
     *
     * "Prices checked" is the newest price import among the listed rows
     * (see categoryPricesUpdated()), null when none was ever imported.
     *
     * @return array{compounds: list<array<string, mixed>>, vendor_count: int, listing_count: int, prices_updated_iso: string|null}
     */
    private function buildHub(): array
    {
        $rowsByCategory = [];
        $latestByCategory = [];
        $brandsByCategory = [];
        // Narrow columns: the product table carries long description text
        // that the hub never reads.
        $this->listingQuery()
            ->whereNotNull('product_category_id')
            ->select([
                'products.id',
                'products.name',
                'products.slug',
                'products.product_type',
                'products.size_mg',
                'products.price',
                'products.discount_price',
                'products.brand_id',
                'products.product_category_id',
                'products.image_url',
                'products.product_url',
                'products.last_scraped_at',
            ])
            ->chunkById(1000, function ($chunk) use (&$rowsByCategory, &$latestByCategory, &$brandsByCategory) {
                foreach ($chunk as $product) {
                    $categoryId = (int) $product->product_category_id;
                    $rowsByCategory[$categoryId][] = $this->listingRow($product);
                    $brandsByCategory[$categoryId][(int) $product->brand_id] = true;
                    $stamp = $product->last_scraped_at;
                    if ($stamp && (! isset($latestByCategory[$categoryId]) || $stamp->gt($latestByCategory[$categoryId]))) {
                        $latestByCategory[$categoryId] = $stamp;
                    }
                }
            }, 'products.id', 'id');

        // Vendors synced by their own command date their rows by the run.
        $synced = $this->feedSyncedAt();
        foreach ($brandsByCategory as $categoryId => $brandIds) {
            foreach (array_keys($brandIds) as $brandId) {
                $stamp = $synced[$brandId] ?? null;
                if ($stamp && (! isset($latestByCategory[$categoryId]) || $stamp->gt($latestByCategory[$categoryId]))) {
                    $latestByCategory[$categoryId] = $stamp;
                }
            }
        }

        $categories = ProductCategory::query()
            ->where('is_active', true)
            ->whereIn('id', array_keys($rowsByCategory))
            ->with(['educationPost' => function ($q) {
                $q->where('status', 'published')
                  ->select('id', 'product_category_id', 'slug', 'description', 'status');
            }])
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $featuredRank = [];
        foreach (self::FEATURED_COMPOUND_NAMES as $rank => $name) {
            $featuredRank[strtolower($name)] = $rank;
        }

        $compounds = [];
        $seen = [];
        $vendors = [];
        $listingTotal = 0;
        $latest = null;
        foreach ($categories as $category) {
            $compareSlug = CompareSlug::canonical($category->slug);
            if (! $compareSlug || isset($seen[$compareSlug])) {
                continue;
            }
            $seen[$compareSlug] = true;

            // /compare/{slug} shows its owner category's listings, so the
            // hub row does too (the sitemap uses the same rule).
            $owner = ProductCategory::findForCompareSlug($compareSlug);
            if (! $owner || ! isset($rowsByCategory[$owner->id], $categories[$owner->id])) {
                continue;
            }
            $owner = $categories[$owner->id];
            $rows = $rowsByCategory[$owner->id];
            $display = $this->displayRows($rows);
            if ($display === []) {
                continue;
            }

            $stats = ComparePriceStats::fromProducts($rows);
            $eligible = (int) ($stats['per_mg']['eligible_count'] ?? 0);
            $vial = $stats['lowest_single_vial_listed'] ?? null;
            $perMg = $eligible >= 3 ? ($stats['per_mg']['lowest'] ?? null) : null;

            $from = $vial ? [
                'amount' => (float) $vial['listed_usd'],
                'usd' => (float) $vial['listed_usd'],
                'symbol' => '$',
                'currency' => 'USD',
                'size' => $vial['size_mg'].' mg',
                'vendor' => $vial['vendor'],
                'basis' => 'vial',
            ] : $this->hubCheapestListing($display);

            $sizes = [];
            if ($eligible >= 3) {
                // The three most-listed sizes, shown smallest first.
                $common = $stats['common_sizes'] ?? [];
                usort($common, fn (array $a, array $b): int => (float) $a['size_mg'] <=> (float) $b['size_mg']);
                foreach ($common as $size) {
                    $sizes[] = [
                        'label' => $size['size_mg'].' mg',
                        // CompareCompound.vue reads ?size=10mg.
                        'param' => $size['size_mg'].'mg',
                        'from_usd' => (float) $size['min_listed_usd'],
                        'listings' => (int) $size['listings'],
                    ];
                }
            }

            $vendorNames = [];
            foreach ($display as $row) {
                if (! empty($row['brand_name'])) {
                    $vendorNames[$row['brand_name']] = true;
                }
                if (! empty($row['brand_slug'])) {
                    $vendors[$row['brand_slug']] = true;
                }
            }

            $displayName = CompoundDisplay::label($owner->name);
            $post = $owner->educationPost;
            $compounds[] = [
                'id' => $owner->id,
                'name' => $displayName,
                'slug' => $compareSlug,
                'anchor' => Str::slug($displayName),
                // Encyclopedia descriptions can carry trial outcomes. The hub
                // row sits beside a listed price, so those lines are replaced
                // with a class sentence.
                'description' => CompareHubBlurb::render($owner->slug, $post?->description),
                'encyclopedia_url' => $post ? EncyclopediaSlug::path($owner->slug) : null,
                'featured_rank' => $featuredRank[strtolower(trim((string) $owner->name))] ?? null,
                'vendor_count' => count($vendorNames),
                'listing_count' => count($display),
                'from' => $from,
                'best_per_mg' => $perMg ? [
                    'usd_per_mg' => (float) $perMg['usd_per_mg'],
                    'size' => $perMg['size_mg'].' mg',
                    'vendor' => $perMg['vendor'],
                ] : null,
                'sizes' => $sizes,
            ];

            $listingTotal += count($display);
            $stamp = $latestByCategory[$owner->id] ?? null;
            if ($stamp && (! $latest || $stamp->gt($latest))) {
                $latest = $stamp;
            }
        }

        usort($compounds, function (array $a, array $b): int {
            $ar = $a['featured_rank'];
            $br = $b['featured_rank'];
            if ($ar !== null || $br !== null) {
                if ($ar === null) {
                    return 1;
                }
                if ($br === null) {
                    return -1;
                }

                return $ar <=> $br;
            }

            return [$b['vendor_count'], $b['listing_count'], strtolower($a['name'])]
                <=> [$a['vendor_count'], $a['listing_count'], strtolower($b['name'])];
        });

        return [
            'compounds' => $compounds,
            'vendor_count' => count($vendors),
            'listing_count' => $listingTotal,
            'prices_updated_iso' => $latest?->toIso8601String(),
        ];
    }

    /**
     * Cheapest listed price among a compound's display rows, compared in
     * USD, price outliers skipped. Used when no single vial qualifies for
     * ComparePriceStats (blends, kits, vendors priced in other currencies).
     *
     * @param  list<array<string, mixed>>  $display
     * @return array<string, mixed>|null
     */
    private function hubCheapestListing(array $display): ?array
    {
        $best = null;
        foreach ($display as $row) {
            if (! empty($row['price_outlier'])) {
                continue;
            }
            $listed = (float) ($row['effective_price'] ?? 0);
            if ($listed <= 0) {
                continue;
            }
            $code = (string) ($row['currency_code'] ?? 'USD');
            $usd = \App\Support\Currency::toUsd($listed, $code);
            if ($usd === null || $usd <= 0) {
                continue;
            }
            if ($best === null || $usd < $best['usd']) {
                $size = trim((string) ($row['size_mg'] ?? ''));
                $best = [
                    'amount' => round($listed, 2),
                    'usd' => round($usd, 2),
                    'symbol' => (string) ($row['currency_symbol'] ?? '$'),
                    'currency' => $code,
                    'size' => $size !== '' ? $size : null,
                    'vendor' => $row['brand_name'] ?? null,
                    'basis' => 'listing',
                ];
            }
        }

        return $best;
    }

    /**
     * Turn FEATURED_VS_PAIRS into a Vue-consumable list — filters out any
     * pair where either side isn't a real active category (so if we retire
     * a compound, the sitemap and UI go quiet without a code change).
     */
    private function resolveFeaturedPairs(): array
    {
        $slugs = collect(self::FEATURED_VS_PAIRS)->flatMap(fn ($p) => [$p['a'], $p['b']])->unique()->all();
        // MySQL matches slug case-insensitively so the whereIn works, but
        // PHP's array lookups are case-sensitive — key by lowercased slug
        // so pairs referencing DB-uppercased slugs (CJC-1295 etc.) don't
        // silently drop through the isset() gate below.
        $categories = ProductCategory::where('is_active', true)
            ->whereIn('slug', $slugs)
            ->get(['id', 'slug', 'name'])
            ->keyBy(fn ($c) => strtolower($c->slug));
        $displayName = fn (string $slug) => isset($categories[$slug])
            ? (CompoundDisplay::label($categories[$slug]->name))
            : null;

        return collect(self::FEATURED_VS_PAIRS)
            ->filter(fn ($p) => isset($categories[$p['a']], $categories[$p['b']]))
            ->map(fn ($p) => [
                'url' => "/compare/{$p['a']}-vs-{$p['b']}",
                'a_slug' => $p['a'], 'a_name' => $displayName($p['a']),
                'b_slug' => $p['b'], 'b_name' => $displayName($p['b']),
                'tagline' => $p['tagline'],
            ])
            ->values()
            ->all();
    }

    /**
     * Per-compound compare page: /compare/{slug}
     *
     * Focused destination for "{compound} vendor comparison" queries.
     * Shows the visible priced listings for one compound, with the
     * encyclopedia summary and cross-links to related compare pages.
     *
     * Emits ItemList + Offer schema so Google can treat this as a
     * commercial-intent page (matches strategist rec #10 for encyclopedia).
     *
     * Non-canonical slugs (mixed case, spaces, slashes) 301 to the
     * [a-z0-9-]+ form so old sitemap locs resolve instead of 404ing.
     */
    public function show(Request $request, string $slug)
    {
        $canonical = CompareSlug::canonical($slug);

        // Educational article, not a vendor pair. Oral semaglutide is not
        // a product category, so the alphabetical reorder would 404.
        if (OrforglipronOralSemaglutideComparePage::matchesRequestSlug($canonical)) {
            if (! OrforglipronOralSemaglutideComparePage::isCanonicalPublicSlug($canonical)) {
                return $this->redirectToCompareSlug(OrforglipronOralSemaglutideComparePage::PUBLIC_SLUG);
            }

            return app(BlogsController::class)->show(OrforglipronOralSemaglutideComparePage::BLOG_SLUG);
        }

        // X-vs-Y compare pages piggyback on the same route via the -vs-
        // separator. Since no legit compound slug contains '-vs-', a single
        // strpos check disambiguates cleanly.
        if ($canonical && str_contains($canonical, '-vs-')) {
            // Case-fold and alphabetical order in one hop. Otherwise
            // /compare/Tirzepatide-vs-Retatrutide 301s to the lowercase
            // reverse pair, and showVs 301s again to the alpha URL.
            // A pair with no live page 404s here instead of 301ing to
            // that reordered URL (tesamorelin-vs-hgh used to land on
            // hgh-vs-tesamorelin, which 404s).
            $final = $this->canonicalVsSlug($canonical);
            if (!$final) {
                abort(404);
            }
            if ($redirect = $this->redirectVsIfNeeded($slug, $final)) {
                return $redirect;
            }

            return $this->showVs($final);
        }

        if (!$canonical) {
            abort(404);
        }

        // Research aliases (ss-31 → elamipretide, pt-141 → bremelanotide)
        // and letter case fold in one hop. A missing target 404s here
        // instead of 301ing to a URL that would 404.
        $resolved = $this->canonicalCompareSide($canonical);
        $category = ProductCategory::findForCompareSlug($resolved);
        if (!$category) {
            abort(404);
        }

        // A row renamed on 2026-11-13 resolves from its old canonical
        // (/compare/selanksemax); send that to the row's own slug.
        $own = CompareSlug::canonical($category->slug);
        if ($own !== null && $own !== $resolved) {
            return $this->redirectToCompareSlug($own);
        }

        if ($resolved !== $slug) {
            return $this->redirectToCompareSlug($resolved);
        }

        $category->load(['educationPost' => function ($q) {
            $q->where('status', 'published')
              ->select('id', 'product_category_id', 'slug', 'overview', 'description');
        }]);

        $products = $this->productsForCategory($category);
        // Filtered URLs canonical to the clean compare page. Title, H1 source
        // counts, description, and FAQ schema stay on the unfiltered catalog
        // so ?location= / ?verified= cannot retitle the document to
        // "0 Vendors Compared". The table below still uses $products.
        $documentProducts = $this->compareListingIsFiltered()
            ? $this->productsForCategory($category, false)
            : $products;

        // Headline "from $X" and ItemList share the per-mg / AggregateOffer
        // eligibility rules, and both quote the listed price. The vendor
        // table still uses $products, including after-code prices.
        $claim = $this->listedPriceClaim($documentProducts);
        $claimProducts = $claim['products'];

        // Related compounds — up to 8 other featured compounds by product count.
        // Gives the reader natural next-clicks; also builds the internal-link
        // graph the strategist recommended (rec #16).
        $related = ProductCategory::where('is_active', true)
            ->where('id', '!=', $category->id)
            ->whereIn('name', self::FEATURED_COMPOUND_NAMES)
            ->withCount(['products as active_products' => function ($q) {
                $q->visible()->where('status', 'active')
                  ->where(function ($qq) {
                      $qq->where('discount_price', '>', 0)
                         ->orWhere(function ($qqq) { $qqq->whereNull('discount_price')->where('price', '>', 0); });
                  });
            }])
            ->orderByDesc('active_products')
            ->limit(8)
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => CompoundDisplay::label($c->name),
                'slug' => CompareSlug::canonical($c->slug) ?? $c->slug,
                'url' => '/compare/' . (CompareSlug::canonical($c->slug) ?? $c->slug),
                'product_count' => $c->active_products,
            ])
            ->values();

        $displayName = CompoundDisplay::label($category->name);
        // Compare pages use the raw category name for the H1, visible
        // FAQs, and FAQPage schema. CompoundDisplay labels stay
        // secondary: the alias chip, plus a fifth FAQ when the label
        // differs. That map mixes GLP codes with descriptive expansions
        // (Blend, GLOW, KLOW), so the extra FAQ stays neutrally worded.
        // Product and storefront pages still lead with the display label.
        $seoName = $category->name;
        $alias = $displayName !== $seoName ? $displayName : null;
        $educationPost = $category->educationPost;
        $research = RetatrutideCompareNarrative::forSlug($canonical);
        // Compare copy for retatrutide lives in code so the encyclopedia
        // overview is never overwritten by the TRIUMPH refresh.
        // The TRIUMPH lead carries per-dose weight-loss figures. Those stay
        // off this page. Other compounds can still use the encyclopedia blurb.
        $summary = null;
        if (!is_array($research)) {
            // The encyclopedia overview sits beside listed prices. Outcome
            // lines become the same class sentence the hub card uses.
            $summary = CompareHubBlurb::guard(
                $category->slug,
                $educationPost?->overview ?: $educationPost?->description
            );
        }

        $vendorCount = $documentProducts->pluck('brand_name')->unique()->count();
        $productCount = $documentProducts->count();
        // $cheapest and $priciest are the eligible listed min and max,
        // the same eligible set as the per-mg stats and AggregateOffer.
        // Generic FAQs do not quote them. A blend can have vendors and
        // still have no eligible low price.
        $cheapest = $claim['low'];
        $priciest = $claim['high'];

        // Retatrutide opts into the price-per-mg page body. Only that
        // page may say "price per mg" in the title and meta. Dollar
        // amounts stay out of the title, meta, and social tags.
        $priceUpgrade = is_array($research) && isset($research['h1']);
        $seoCopy = ComparePageSeo::forCompound($seoName, $vendorCount, $priceUpgrade);
        $seoTitle = $seoCopy['title'];
        $seoDescription = $seoCopy['description'];
        $ogTitle = $seoCopy['og_title'];
        $ogDescription = $seoCopy['og_description'];
        $priceIntro = null;
        $priceStats = null;
        $codeNames = null;
        $whyPrices = null;
        $relatedReading = null;
        $perMgTitle = null;
        $perMgIntro = null;
        $tokens = [];
        $pricesUpdatedHuman = null;

        if ($priceUpgrade) {
            // No import date means no date anywhere on the page: the
            // footnotes drop the sentence and the FAQ uses its undated
            // answer. Never a placeholder like "not yet recorded".
            [$pricesUpdatedIso, $pricesUpdatedHuman] = $this->categoryPricesUpdated($category);
            $priceStats = ComparePriceStats::fromProducts($documentProducts);
            $priceStats['prices_updated_iso'] = $pricesUpdatedIso;
            $priceStats['prices_updated_human'] = $pricesUpdatedHuman;
            $notes = ComparePriceStats::footnotes($priceStats, $pricesUpdatedHuman);
            $priceStats['summary_footnote'] = $notes['summary'];
            $priceStats['per_mg']['footer'] = $notes['table'];
            $tokens = [
                '{listing_count}' => (string) $productCount,
                '{vendor_count}' => (string) $vendorCount,
                '{prices_updated_human}' => (string) $pricesUpdatedHuman,
            ];
            $priceIntro = strtr((string) $research['price_intro'], $tokens);
            $perMgTitle = $research['per_mg_title'] ?? null;
            $perMgIntro = $research['per_mg_intro'] ?? null;
            $codeNames = $this->resolveCodeNames($research['code_names'] ?? null);
            $whyPrices = $this->presentWhyPrices($research['why_prices'] ?? null);
            $relatedReading = $this->presentRelatedReading($research['related_reading'] ?? []);

            $h1 = $research['h1'];
        } else {
            $h1 = $seoName;
        }

        // One source for visible FAQs and FAQPage schema. Always $seoName
        // — never the CompoundDisplay label — so on-page copy matches the
        // rich result. The alias question is added only when the label
        // differs, and it does not call that label a vendor synonym.
        // Retatrutide replaces the generic set with the narrative FAQs and
        // reuses this alias string unchanged.
        $faqPairs = [];
        if ($priceUpgrade) {
            if ($vendorCount > 0) {
                foreach ($research['faqs'] as $faq) {
                    $answer = $pricesUpdatedHuman === null && isset($faq['a_undated'])
                        ? $faq['a_undated']
                        : $faq['a'];
                    $faqPairs[] = [
                        'q' => strtr($faq['q'], $tokens),
                        'a' => strtr($answer, $tokens),
                    ];
                }
            }
        } elseif ($vendorCount > 0) {
            $listingWord = $productCount === 1 ? 'listing' : 'listings';
            $vendorWord = $vendorCount === 1 ? 'vendor' : 'vendors';
            // Neutral catalog FAQs. No dollar figure, no named vendor,
            // and no coupon or discount claim. The same strings feed
            // the visible FAQ and the FAQPage schema below. The gate
            // is vendor count only, so an ineligible catalog still
            // gets the block.
            $faqPairs = [
                [
                    'q' => "How do {$seoName} listings compare across vendors?",
                    'a' => "Peptidemap lists {$productCount} {$seoName} research {$listingWord} from {$vendorCount} {$vendorWord}. Rows show vial size and listed price. Catalog data only: RUO, and Peptidemap sells nothing and endorses no vendor.",
                ],
                [
                    'q' => "How many vendors sell {$seoName}?",
                    'a' => "Peptidemap lists {$seoName} from {$vendorCount} research-peptide {$vendorWord}, with {$productCount} distinct product {$listingWord}.",
                ],
                [
                    'q' => "Does Peptidemap sell {$seoName}?",
                    'a' => "No. Peptidemap publishes catalog data for research use only and sells nothing. Confirm vial size, price, and availability on the vendor's site.",
                ],
                [
                    'q' => "How does Peptidemap compare {$seoName} listings?",
                    'a' => "Peptidemap reads each vendor's catalog and shows vial size and listed price side by side. Listings are for research use only (RUO).",
                ],
            ];
        }
        if ($alias && $faqPairs) {
            $faqPairs[] = [
                'q' => "Is {$alias} the same as {$seoName}?",
                'a' => "{$alias} is an alternate label PeptideMap uses for {$seoName}. PeptideMap lists {$seoName} as the primary name; {$alias} appears as an alias for search and catalog matching. Listings are research use only (RUO).",
            ];
        }

        // Agency-authored FAQs (admin at /admin/seo/categories) replace
        // the generated set, on the page and in the FAQPage JSON-LD.
        // Appending the generated questions repeated the agency's own
        // ("Does Peptidemap sell BPC-157?" twice, 13 questions in the
        // schema for 9 written ones).
        $customFaqs = is_array($category->compare_custom_faqs) && !empty($category->compare_custom_faqs)
            ? $category->compare_custom_faqs
            : (is_array($category->custom_faqs) ? $category->custom_faqs : []);
        $customFaqPairs = array_values(array_filter(
            array_map(fn ($f) => [
                'q' => trim((string) ($f['q'] ?? '')),
                'a' => trim((string) ($f['a'] ?? '')),
            ], $customFaqs),
            fn ($f) => $f['q'] !== '' && $f['a'] !== ''
        ));
        if ($customFaqPairs) {
            $faqPairs = $customFaqPairs;
        }

        // The agency intro replaces the default description (the
        // encyclopedia summary, or the retatrutide price intro) so the
        // page carries one intro, not two.
        $customIntro = $category->compare_custom_intro_html ?: ($category->custom_intro_html ?: null);

        // ItemList only when at least one listing passes the same rules as
        // the headline. An all-ineligible catalog (for example a blend
        // category) omits the list rather than emitting numberOfItems: 0.
        // Offer price is the listed price, not the after-code price.
        $itemList = $claimProducts->isEmpty() ? null : [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => "{$seoName} vendor comparison",
            'numberOfItems' => $claimProducts->count(),
            'itemListElement' => $claimProducts->take(20)->values()->map(fn ($p, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'item' => [
                    '@type' => 'Product',
                    'name' => $p['name'] ?? $seoName,
                    'brand' => ['@type' => 'Brand', 'name' => $p['brand_name']],
                    'offers' => [
                        '@type' => 'Offer',
                        'price' => number_format((float) ($p['effective_price'] ?? 0), 2, '.', ''),
                        'priceCurrency' => $p['currency_code'] ?? 'USD',
                        'availability' => 'https://schema.org/InStock',
                        'url' => url("/product/{$p['brand_slug']}/{$p['slug']}/{$p['id']}"),
                        'seller' => ['@type' => 'Organization', 'name' => $p['brand_name']],
                    ],
                ],
            ])->all(),
        ];

        $breadcrumb = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home',    'item' => url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Compare', 'item' => url('/compare')],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $seoName, 'item' => url("/compare/{$slug}")],
            ],
        ];

        $ogImage = \App\Support\OgImageUrl::compound($slug, ($category->updated_at?->timestamp ?? 0).'-'.\App\Support\OgImageRevision::COPY);
        // Per-page title + meta overrides (Ashton split).
        if (!empty($category->compare_custom_title)) {
            $seoTitle = $category->compare_custom_title;
            $ogTitle = $seoTitle;
        }
        if (!empty($category->compare_custom_meta_description)) {
            $seoDescription = $category->compare_custom_meta_description;
            $ogDescription = $seoDescription;
        }
        $seo = [
            'key' => 'compare-compound',
            'title' => $seoTitle,
            'description' => $seoDescription,
            'og_title' => $ogTitle,
            'og_description' => $ogDescription,
            'og_image' => $ogImage,
            'image' => $ogImage,
            'url' => url("/compare/{$slug}"),
            // SSR H1 matches the visible Vue H1. Agency-authored custom_h1
            // (via /admin/seo/categories) wins — bots see what the agency
            // wrote. Otherwise Retatrutide uses the narrative H1 and
            // other compounds keep the bare category name.
            'h1' => $category->compare_custom_h1 ?: ($category->custom_h1 ?: $h1),
            'schema' => array_values(array_filter([
                $itemList,
                $breadcrumb,
                $priceUpgrade
                    ? $this->priceUpgradeProductSchema($slug, $seoName, $priceIntro, $priceStats)
                    : ($claimProducts->isNotEmpty() && $cheapest ? [
                        '@context' => 'https://schema.org',
                        '@type' => 'Product',
                        '@id' => url("/compare/{$slug}") . '#product',
                        'name' => $seoName,
                        'description' => 'Compare '.$seoName.' listed prices across '.$vendorCount.' research-peptide '.($vendorCount === 1 ? 'vendor' : 'vendors').'. Research use only (RUO).',
                        'offers' => [
                            '@type' => 'AggregateOffer',
                            'priceCurrency' => 'USD',
                            'lowPrice' => number_format((float) $cheapest, 2, '.', ''),
                            'highPrice' => number_format((float) ($priciest ?: $cheapest), 2, '.', ''),
                            'offerCount' => $claimProducts->count(),
                            'availability' => 'https://schema.org/InStock',
                        ],
                    ] : null),
                // FAQPage — same question/answer strings as the visible
                // FAQs ($faqPairs). $seoName on both sides so the rich
                // result matches on-page copy.
                $faqPairs ? [
                    '@context' => 'https://schema.org',
                    '@type' => 'FAQPage',
                    '@id' => url("/compare/{$slug}") . '#faq',
                    'mainEntity' => array_map(fn (array $faq) => [
                        '@type' => 'Question',
                        'name' => $faq['q'],
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => $faq['a'],
                        ],
                    ], $faqPairs),
                ] : null,
            ])),
        ];
        // An empty vendor comparison stays reachable, and it is noindex
        // until at least one priced listing exists. Filtered URLs use the
        // unfiltered vendor count above, so ?location= cannot noindex a
        // page that already has listings.
        if ($vendorCount < 1) {
            $seo['robots'] = 'noindex, follow';
        }
        session(['page_seo_data' => $seo]);

        return Inertia::render('Frontend/CompareCompound', [
            // Echo the active filter state back to the view so the chip
            // row can render with the correct selection state.
            'trustFilters' => [
                'verified' => collect(explode(',', (string) request()->get('verified', '')))
                    ->map(fn ($t) => trim($t))
                    ->filter(fn ($t) => in_array($t, ['cgmp', 'testing_7x'], true))
                    ->unique()->values()->all(),
                'usp' => trim((string) request()->get('usp', '')) ?: null,
            ],
            'compound' => [
                'id' => $category->id,
                // Colin Sep 16 — compare pages lead with the SEO name in
                // the H1 to match "cheap {compound}" / "buy {compound}"
                // search intent. The display pseudonym (e.g. GLP3-R for
                // Retatrutide) rides as an `alias` subtitle chip so
                // vendor-friendly optics stay intact without sacrificing
                // rank. Product page + storefront still lead with the
                // pseudonym as they did.
                'name' => $seoName,
                'alias' => $alias,
                'raw_name' => $category->name,
                'slug' => $category->slug,
                'summary' => $customIntro ? null : $summary,
                'research' => null,
                'trial_context' => $canonical === 'retatrutide' ? [
                    'line' => 'Retatrutide is an investigational compound.',
                    'href' => '/encyclopedia/retatrutide',
                    'link' => 'Trial context is in the encyclopedia entry.',
                ] : null,
                'encyclopedia_url' => $educationPost ? EncyclopediaSlug::path($category->slug) : null,
                // Agency-authored content (admin at /admin/seo/categories).
                // Shared with /product/{slug} via the same row.
                'custom_h1' => $category->compare_custom_h1 ?: ($category->custom_h1 ?: null),
                'custom_intro' => $customIntro,
                'product_count' => $productCount,
                'vendor_count' => $vendorCount,
                'cheapest_price' => $cheapest,
                'priciest_price' => $priciest,
                'products' => $this->displayRows($products),
                'faqs' => $faqPairs,
                'price_intro' => $customIntro ? null : $priceIntro,
                'price_stats' => $priceStats,
                'per_mg_title' => $perMgTitle,
                'per_mg_intro' => $perMgIntro,
                'code_names' => $codeNames,
                'why_prices' => $whyPrices,
                'related_reading' => $relatedReading,
            ],
            'related' => $related,
            'vsPairs' => collect($this->resolveFeaturedPairs())
                ->filter(function ($p) use ($category) {
                    // Case-insensitive: category->slug may be DB-uppercased
                    // ("CJC-1295") while pair slugs come from the lowercased
                    // FEATURED_VS_PAIRS constant.
                    $cs = strtolower($category->slug);
                    return strtolower($p['a_slug']) === $cs || strtolower($p['b_slug']) === $cs;
                })
                ->take(6)
                ->values()
                ->all(),
            'catalogLinks' => CatalogCrossLinks::share(
                CatalogCrossLinks::forCategory($category, ['encyclopedia', 'product'])
            ),
            'seo' => $seo,
        ]);
    }

    /**
     * Product schema for the retatrutide price page. AggregateOffer uses
     * USD single vials with a confirmed size. Rows that fail those rules
     * stay out of lowPrice and highPrice. No offer is emitted when none qualify.
     *
     * @param  array<string, mixed>|null  $priceStats
     * @return array<string, mixed>|null
     */
    private function priceUpgradeProductSchema(string $slug, string $seoName, ?string $priceIntro, ?array $priceStats): ?array
    {
        $rows = $priceStats['per_mg']['rows'] ?? [];
        if ($rows === [] || $priceIntro === null) {
            return null;
        }

        $listed = array_map(static fn (array $row): float => (float) $row['listed_usd'], $rows);

        return [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            '@id' => url("/compare/{$slug}") . '#product',
            'name' => $seoName,
            'description' => $priceIntro,
            'offers' => [
                '@type' => 'AggregateOffer',
                'priceCurrency' => (string) ($rows[0]['currency_code'] ?? 'USD'),
                'lowPrice' => number_format(min($listed), 2, '.', ''),
                'highPrice' => number_format(max($listed), 2, '.', ''),
                'offerCount' => count($rows),
                'availability' => 'https://schema.org/InStock',
            ],
        ];
    }

    /**
     * When the category's prices were last imported, the same rule as the
     * coupon page's "Prices checked": the newest products.last_scraped_at
     * (IngestionService and the vendor push API), or the newest
     * feed_last_synced_at among its vendors (vistara:sync and the other
     * sync commands write products directly). updated_at is not a price
     * date: the hourly image mirror and recategorisation migrations save
     * rows too. Null when no listing was ever imported; the page then
     * shows no date.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function categoryPricesUpdated(ProductCategory $category): array
    {
        $listings = Product::visible()
            ->where('status', 'active')
            ->where('product_category_id', $category->id);
        $scraped = (clone $listings)->max('last_scraped_at');
        $synced = VendorSetting::query()
            ->whereIn('brand_id', (clone $listings)->select('products.brand_id'))
            ->max('feed_last_synced_at');
        $latestRaw = collect([$scraped, $synced])
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->sort()
            ->last();
        $latestTs = $latestRaw ? \Carbon\Carbon::parse($latestRaw) : null;

        return [$latestTs?->toIso8601String(), $latestTs?->diffForHumans()];
    }

    /**
     * Each vendor's last run of its own sync command, by brand id. Those
     * commands stamp the run on vendor_settings, not on the products.
     *
     * @return array<int, \Illuminate\Support\Carbon>
     */
    private function feedSyncedAt(): array
    {
        $synced = [];
        foreach (VendorSetting::query()->whereNotNull('feed_last_synced_at')->get(['brand_id', 'feed_last_synced_at']) as $setting) {
            if ($setting->feed_last_synced_at instanceof \DateTimeInterface) {
                $synced[(int) $setting->brand_id] = $setting->feed_last_synced_at;
            }
        }

        return $synced;
    }

    /**
     * Resolve catalog-code example links by product id across categories.
     * Blend 1065 is not in the retatrutide category, so this must not go
     * through productsForCategory(). Missing or inactive products are dropped.
     *
     * @param  array<string, mixed>|null  $block
     * @return array<string, mixed>|null
     */
    private function resolveCodeNames(?array $block): ?array
    {
        if (!$block) {
            return null;
        }

        $ids = [];
        foreach ($block['rows'] ?? [] as $row) {
            $ids[] = (int) $row['product_id'];
        }
        if (!empty($block['blend']['product_id'])) {
            $ids[] = (int) $block['blend']['product_id'];
        }

        $products = Product::visible()
            ->where('status', 'active')
            ->whereIn('id', $ids)
            ->with(['brand' => fn ($q) => $q->forCard()])
            ->get()
            ->keyBy('id');

        $rows = [];
        foreach ($block['rows'] ?? [] as $row) {
            $product = $products->get((int) $row['product_id']);
            if (!$product || !$product->brand) {
                continue;
            }
            $rows[] = [
                'label' => $row['label'],
                'listed_by' => $row['listed_by'],
                'link_label' => $row['link_label'],
                'url' => '/product/'.$product->brand->slug.'/'.$product->slug.'/'.$product->id,
            ];
        }

        $blend = null;
        if (!empty($block['blend']['product_id'])) {
            $product = $products->get((int) $block['blend']['product_id']);
            if ($product && $product->brand) {
                $blend = [
                    'lead' => $block['blend']['lead'],
                    'link_label' => $block['blend']['link_label'],
                    'url' => '/product/'.$product->brand->slug.'/'.$product->slug.'/'.$product->id,
                    'after' => $block['blend']['after'],
                ];
            }
        }

        return [
            'title' => $block['title'],
            'intro' => $block['intro'],
            'rows' => $rows,
            'blend' => $blend,
            'outro' => $block['outro'],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $why
     * @return array<string, mixed>|null
     */
    private function presentWhyPrices(?array $why): ?array
    {
        if (!$why) {
            return null;
        }

        $bullets = [];
        foreach ($why['bullets'] as $bullet) {
            $slug = $bullet['requires_published_slug'] ?? null;
            $live = $slug && $this->publishedBlogExists($slug);
            $parts = ($live && isset($bullet['parts_when_testing_post_live']))
                ? $bullet['parts_when_testing_post_live']
                : $bullet['parts'];
            $bullets[] = [
                'title' => $bullet['title'],
                'parts' => $parts,
            ];
        }

        return [
            'title' => $why['title'],
            'intro' => $why['intro'],
            'bullets' => $bullets,
            'closing' => $why['closing'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $links
     * @return list<array{label: string, href: string}>
     */
    private function presentRelatedReading(array $links): array
    {
        $out = [];
        foreach ($links as $link) {
            $slug = $link['requires_published_slug'] ?? null;
            if ($slug && !$this->publishedBlogExists($slug)) {
                continue;
            }
            $out[] = [
                'label' => $link['label'],
                'href' => $link['href'],
            ];
        }

        return $out;
    }

    private function publishedBlogExists(string $slug): bool
    {
        return Blog::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->exists();
    }

    /**
     * Lowercase hyphenated pair in alphabetical order: a-vs-b with a < b.
     * Encyclopedia aliases (ss-31 / ss31 → elamipretide) and short names
     * (reta → retatrutide, pt-141 / pt141 → bremelanotide,
     * klow → klow-blend-ghk-cu-bpc-157-tb-500-kpv) are rewritten
     * on each side before ordering, so both directions 301 once to the
     * live pair. Null when the slug is not a real pair (missing side, or a vs a).
     */
    private function canonicalVsSlug(string $slug): ?string
    {
        $pos = strpos($slug, '-vs-');
        if ($pos === false) {
            return null;
        }
        $a = $this->canonicalCompareSide(substr($slug, 0, $pos));
        $b = $this->canonicalCompareSide(substr($slug, $pos + 4));
        if ($a === '' || $b === '' || $a === $b) {
            return null;
        }
        if (strcmp($a, $b) > 0) {
            return $b . '-vs-' . $a;
        }
        return $a . '-vs-' . $b;
    }

    /**
     * SS-31 is the research alias for the live elamipretide slug. Other
     * encyclopedia families stay put: their aliases are space or case
     * forms that CompareSlug::canonical already folds. "reta",
     * "pt-141" / "pt141", and "klow" are compare-only names for
     * retatrutide, bremelanotide, and
     * klow-blend-ghk-cu-bpc-157-tb-500-kpv.
     */
    private function canonicalCompareSide(string $slug): string
    {
        if (isset(self::VS_SIDE_ALIASES[$slug])) {
            return self::VS_SIDE_ALIASES[$slug];
        }

        $public = EncyclopediaSlug::publicSlug($slug);

        return $public === 'elamipretide' ? $public : $slug;
    }

    /**
     * 301 when this pair should not render. HGH vs tesamorelin has no
     * compare page (HGH scope is undecided), so both orders go to the
     * live tesamorelin encyclopedia entry — the stored slug, which is
     * /encyclopedia/Tesamorelin. A lowercase encyclopedia path would
     * 301 again. Any other pair that would 404 is not reordered first.
     */
    private function redirectVsIfNeeded(string $requested, string $final): ?RedirectResponse
    {
        if ($fallback = $this->vsFallbackRedirect($final)) {
            return redirect($fallback, 301);
        }

        if ($final !== $requested && !$this->vsPairResolves($final)) {
            abort(404);
        }

        if ($final !== $requested) {
            return $this->redirectToCompareSlug($final);
        }

        return null;
    }

    /**
     * 301 to a compare slug, keeping the request query string (utm, filters).
     */
    private function redirectToCompareSlug(string $slug): RedirectResponse
    {
        return redirect(
            EncyclopediaSlug::withRequestQuery(route('compare.compound', ['slug' => $slug])),
            301
        );
    }

    /**
     * Live destination for a pair that must not render a compare page.
     * Null leaves the request on the normal vs path (200 or 404).
     */
    private function vsFallbackRedirect(string $canonicalPair): ?string
    {
        if ($canonicalPair !== 'hgh-vs-tesamorelin') {
            return null;
        }

        $category = ProductCategory::findForCompareSlug('tesamorelin');
        if (!$category) {
            return null;
        }

        $path = EncyclopediaSlug::path($category->slug);

        return $path ? EncyclopediaSlug::withRequestQuery($path) : null;
    }

    /**
     * Compare-side alias fold (ss-31 → elamipretide, klow → the blend
     * slug, reta, pt-141). Callers that link to /compare/{slug} use the
     * returned side only when findForCompareSlug still returns the same
     * category. A fold onto a different category is a redirect, not this
     * compound's compare page.
     */
    public static function resolveCompareSide(string $slug): string
    {
        return (new self)->canonicalCompareSide($slug);
    }

    /**
     * Canonical /compare/{a}-vs-{b} slug when that URL returns 200 and is
     * indexable. Null for a 404, a redirect away from the pair (HGH vs
     * tesamorelin), or a thin noindex pair.
     */
    public static function liveIndexableVsSlug(string $slug): ?string
    {
        $canonical = CompareSlug::canonical($slug);
        if ($canonical === null || !str_contains($canonical, '-vs-')) {
            return null;
        }

        $self = new self;
        $final = $self->canonicalVsSlug($canonical);
        if ($final === null || $self->vsFallbackRedirect($final) !== null) {
            return null;
        }
        if (!$self->vsPairResolves($final)) {
            return null;
        }
        if (!VsPairIndexing::isIndexable($final)) {
            return null;
        }

        return $final;
    }

    /**
     * True when both sides are active categories, which is what showVs
     * needs before it will return 200. Checked before a canonical-order
     * 301 so a missing pair cannot redirect to its own 404.
     */
    private function vsPairResolves(string $slug): bool
    {
        $pos = strpos($slug, '-vs-');
        if ($pos === false) {
            return false;
        }

        return ProductCategory::findForCompareSlug(substr($slug, 0, $pos)) !== null
            && ProductCategory::findForCompareSlug(substr($slug, $pos + 4)) !== null;
    }

    /**
     * X-vs-Y compare page: /compare/{a}-vs-{b}
     *
     * Head-to-head compound comparison. Two-column deep-dive using
     * structured EducationPost fields (mechanism, half-life, key effects,
     * common use cases) plus a side-by-side vendor + price snapshot.
     *
     * Canonical URL is alphabetical (a<b); reverse-order requests 301
     * to the canonical to avoid duplicate-content splits.
     */
    private function showVs(string $slug)
    {
        $final = $this->canonicalVsSlug($slug);
        if (!$final) abort(404);
        if ($redirect = $this->redirectVsIfNeeded($slug, $final)) {
            return $redirect;
        }

        $pos = strpos($final, '-vs-');
        $aSlug = substr($final, 0, $pos);
        $bSlug = substr($final, $pos + 4);

        $a = ProductCategory::findForCompareSlug($aSlug);
        $b = ProductCategory::findForCompareSlug($bSlug);
        if (!$a || !$b) abort(404);
        $a->load(['educationPost' => fn ($q) => $q->where('status', 'published')]);
        $b->load(['educationPost' => fn ($q) => $q->where('status', 'published')]);

        $aData = $this->buildVsCompoundData($a);
        $bData = $this->buildVsCompoundData($b);

        // "Related pairs" — pick 6 other same-list pairs so users can hop
        // to adjacent comparisons. Rotated by day-of-year so the set feels
        // fresh across visits without needing per-user personalization.
        $related = $this->relatedVsPairs($a, $b);

        $displayA = $aData['name'];
        $displayB = $bData['name'];

        // Colin 10/21 SEO fix — split visible display from SEO meta.
        // The old code used CompoundDisplay labels for BOTH, so VS
        // pages for GLP compounds rendered "GLP3-R vs GLP2-T" in the
        // title / description / H1. Nobody searches "GLP3-R" —
        // "retatrutide vs tirzepatide" has thousands of monthly
        // searches, "GLP3-R vs GLP2-T" has none. Google was ranking
        // our pages against zero demand.
        // Fix: use raw category names ($a->name, $b->name) for SEO
        // meta + schema; keep the pseudonyms for the visible h1 /
        // body only (vendor optics on-page). Same split pattern
        // compound compare pages have used since Sep 14.
        $seoA = $a->name;
        $seoB = $b->name;
        $seoCopy = VsPageSeo::forPair($seoA, $seoB, $final);
        $seoTitle = $seoCopy['title'];
        $seoDescription = $seoCopy['description'];

        $breadcrumb = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home',    'item' => url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Compare', 'item' => url('/compare')],
                ['@type' => 'ListItem', 'position' => 3, 'name' => "{$seoA} vs {$seoB}", 'item' => url("/compare/{$aSlug}-vs-{$bSlug}")],
            ],
        ];

        $pairCopy = ElamipretideMotsCCompareFaqs::forSlug($final)
            ?? RetatrutideTirzepatideCompareCopy::forSlug($final)
            ?? RetatrutideSemaglutideCompareCopy::forSlug($final)
            ?? EloralintideTirzepatideCompareCopy::forSlug($final)
            ?? BpcTb500CompareCopy::forSlug($final)
            ?? KlowCompareCopy::forSlug($final)
            ?? CagrilintideSemaglutideCompareCopy::forSlug($final);
        $pairEvidence = $pairCopy['evidence'] ?? null;
        $pairEvidenceLink = $pairCopy['link'] ?? null;
        $pairFaqs = $pairCopy['faqs'] ?? [];
        $pairReferences = $pairCopy['references'] ?? [];
        $schema = [$breadcrumb];
        if ($pairFaqs !== []) {
            $schema[] = [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                '@id' => url("/compare/{$final}").'#faq',
                'mainEntity' => array_map(fn (array $faq) => [
                    '@type' => 'Question',
                    'name' => $faq['q'],
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => $faq['a'],
                    ],
                ], $pairFaqs),
            ];
        }

        // Per-pair OG: render the leading compound's dynamic og.compound
        // card so each vs page carries a distinct social preview instead
        // of falling back to the site default. Picking the A slug keeps
        // the pair identifiable — the B name shows in the title already.
        $vsOgImage = \App\Support\OgImageUrl::compound((string) $aSlug, (string) \App\Support\OgImageRevision::COPY);

        $seo = [
            'key' => 'compare-vs',
            'title' => $seoTitle,
            'description' => $seoDescription,
            'og_title' => $seoTitle,
            'og_description' => $seoDescription,
            'og_image' => $vsOgImage,
            'image' => $vsOgImage,
            'url' => url("/compare/{$aSlug}-vs-{$bSlug}"),
            'h1' => $seoCopy['h1'],
            'schema' => $schema,
        ];
        // Thin long-tail pairs are noindex,follow when the kill switch is
        // on. Allowlisted, featured, and editorial pairs stay indexable.
        // The self-canonical URL above is unchanged either way.
        $robots = VsPairIndexing::robotsDirective($final);
        if ($robots !== null) {
            $seo['robots'] = $robots;
        }
        session(['page_seo_data' => $seo]);

        $evidenceUrl = null;
        if ($aSlug === 'bpc-157' && $bSlug === 'tb-500') {
            $evidenceUrl = '/blog/bpc-157-vs-tb-500-evidence';
        }

        return Inertia::render('Frontend/CompareCompoundVs', [
            'a' => $aData,
            'b' => $bData,
            'related' => $related,
            'evidenceUrl' => $evidenceUrl,
            'faqs' => $pairFaqs,
            'references' => $pairReferences,
            'evidence' => $pairEvidence,
            'evidenceLink' => $pairEvidenceLink,
            'catalogLinks' => CatalogCrossLinks::share(CatalogCrossLinks::forPair($a, $b)),
            'seo' => $seo,
        ]);
    }

    /**
     * Build the compact per-compound payload used by the vs page.
     * Fewer products than the single-compound page (top 5 only) since the
     * point here is the head-to-head, not the full vendor drilldown —
     * a "See all N vendors" link routes to /compare/{slug} for that.
     */
    private function buildVsCompoundData(ProductCategory $category): array
    {
        $products = $this->productsForCategory($category);
        $ep = $category->educationPost;
        $displayName = CompoundDisplay::label($category->name);
        $vsNarrative = RetatrutideCompareNarrative::forSlug($category->slug);

        // These fields might be plain text, JSON array of subsections, or null.
        // Normalize to arrays of {heading, text} entries so the Vue can render
        // consistently without special-casing every field.
        $normalize = function ($value) {
            if (!$value) return [];
            if (is_string($value)) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) $value = $decoded;
                else return [['heading' => null, 'text' => strip_tags($value)]];
            }
            if (!is_array($value)) return [];
            $out = [];
            foreach ($value as $item) {
                if (is_string($item)) {
                    $out[] = ['heading' => null, 'text' => strip_tags($item)];
                } elseif (is_array($item)) {
                    $out[] = [
                        'heading' => $item['heading'] ?? $item['title'] ?? null,
                        'text' => isset($item['content']) ? strip_tags($item['content']) : (isset($item['text']) ? strip_tags($item['text']) : null),
                    ];
                }
            }
            return array_values(array_filter($out, fn ($x) => !empty($x['text']) || !empty($x['heading'])));
        };

        $claim = $this->listedPriceClaim($products);

        return [
            'id' => $category->id,
            'name' => $displayName,
            'slug' => $category->slug,
            'compare_url' => '/compare/' . (CompareSlug::canonical($category->slug) ?? $category->slug),
            'encyclopedia_url' => $ep ? EncyclopediaSlug::path($category->slug) : null,
            'vendor_count' => $products->pluck('brand_name')->unique()->count(),
            'product_count' => $products->count(),
            'cheapest_price' => $claim['low'],
            'cheapest_currency_symbol' => $claim['symbol'],
            'top_vendors' => array_slice($this->displayRows($products), 0, 5),
            'summary' => $this->vsSummary($category, $vsNarrative, $ep),
            'mechanism' => ($m = strip_tags((string) $ep?->mechanism_of_action_intro)) !== '' && ! CompareHubBlurb::hasOutcomeClaim($m) ? $m : null,
            'half_life' => $ep?->half_life,
            'administration' => CompareHubBlurb::hasOutcomeClaim($ep?->administration) ? null : $ep?->administration,
            'key_effects' => array_values(array_filter($normalize($ep?->key_effects ?? null), fn ($x) => ! CompareHubBlurb::hasOutcomeClaim($t = trim(($x['heading'] ?? '').' '.($x['text'] ?? ''))) && ! preg_match('/\b(?:supports?|supporting|stabiliz\w*|\w*protective|protects?|suppress\w*|synergistic|fuels?|lipolysis|lean\s+body|recovery|repair|elasticity|testosterone|mood|anti[-\s]?inflammatory|longevity|libido|desire|arousal)\b/iu', $t))),
            'use_cases' => [],
        ];
    }

    /**
     * A handful of curated compare-pair suggestions so every vs-page has
     * next-clicks. Ordered by relevance to the current pair (same class
     * of compound first, then popular pairs).
     */
    private function relatedVsPairs(ProductCategory $a, ProductCategory $b): array
    {
        // Curated set — pairs known to be commonly compared. Filter out any
        // that reference either of the current two compounds so we don't
        // suggest a duplicate.
        $curated = [
            ['bpc-157', 'tb-500', 'Two peptides often compared'],
            ['cjc-1295', 'ipamorelin', 'Growth-hormone secretagogue duo'],
            ['bpc-157', 'ghk-cu', 'Two research peptides often listed together'],
            ['retatrutide', 'tirzepatide', 'Triple vs. dual incretin agonist'],
            ['mots-c', 'nad', 'Two mitochondrial research listings'],
            ['ipamorelin', 'tesamorelin', 'GHRH vs GHRP'],
            ['ipamorelin', 'sermorelin', 'Two GH-axis research peptides'],
            ['semaglutide', 'tirzepatide', 'The two big GLP-1s'],
        ];
        $excluded = array_map(fn ($slug) => strtolower((string) $slug), [$a->slug, $b->slug]);
        $out = [];
        foreach ($curated as [$s1, $s2, $tagline]) {
            if (in_array(strtolower($s1), $excluded, true) || in_array(strtolower($s2), $excluded, true)) {
                continue;
            }
            $left = $s1;
            $right = $s2;
            if (strcmp($left, $right) > 0) {
                [$left, $right] = [$right, $left];
            }
            $out[] = [
                'url' => "/compare/{$left}-vs-{$right}",
                // Title-cased catalog names, the same names these cards
                // showed before (not CompoundDisplay code names). The page
                // heading still uses the code name. The href is canonical.
                'title' => self::relatedLabel($left).' vs '.self::relatedLabel($right),
                'name_a' => self::relatedLabel($left),
                'name_b' => self::relatedLabel($right),
                'raw_a' => $left,
                'raw_b' => $right,
                'tagline' => $tagline,
            ];
            if (count($out) >= 6) break;
        }
        return $out;
    }

    private static function relatedLabel(string $slug): string
    {
        $labels = [
            'bpc-157' => 'BPC-157',
            'tb-500' => 'TB-500',
            'cjc-1295' => 'CJC-1295',
            'ipamorelin' => 'Ipamorelin',
            'ghk-cu' => 'GHK-Cu',
            'retatrutide' => 'Retatrutide',
            'tirzepatide' => 'Tirzepatide',
            'mots-c' => 'MOTS-c',
            'nad' => 'NAD+',
            'tesamorelin' => 'Tesamorelin',
            'sermorelin' => 'Sermorelin',
            'semaglutide' => 'Semaglutide',
        ];

        if (isset($labels[$slug])) {
            return $labels[$slug];
        }

        return implode('-', array_map(
            fn ($part) => mb_convert_case($part, MB_CASE_TITLE, 'UTF-8'),
            explode('-', $slug)
        ));
    }

    /**
     * True when the compare URL is a filtered view (location, verified
     * badges, or USP). Empty query values do not count.
     */
    private function compareListingIsFiltered(): bool
    {
        if (trim((string) request()->get('location', '')) !== '') {
            return true;
        }
        if (trim((string) request()->get('usp', '')) !== '') {
            return true;
        }

        return collect(explode(',', (string) request()->get('verified', '')))
            ->map(fn ($t) => trim($t))
            ->filter(fn ($t) => in_array($t, ['cgmp', 'testing_7x'], true))
            ->isNotEmpty();
    }

    /**
     * Listings that pass ComparePriceStats: USD single vials with a confirmed
     * size, above the median floor, and the other per-mg rules.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>|array<int, array<string, mixed>>  $products
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function priceClaimProducts($products)
    {
        $eligible = array_fill_keys(
            array_map(
                static fn ($id): string => (string) $id,
                array_column(ComparePriceStats::fromProducts($products)['per_mg']['rows'], 'id')
            ),
            true
        );

        return collect($products)
            ->filter(fn ($product) => isset($eligible[(string) ($product['id'] ?? '')]))
            ->values();
    }

    /**
     * Eligible listings ordered by listed price (effective_price). The
     * headline low, the vs "Lowest listed" cell, and ItemList use low/high
     * from this set. After-code prices stay on the vendor table.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>|array<int, array<string, mixed>>  $products
     * @return array{products: \Illuminate\Support\Collection<int, array<string, mixed>>, low: float|null, high: float|null, symbol: string}
     */
    private function listedPriceClaim($products): array
    {
        $claim = $this->priceClaimProducts($products)
            ->sortBy(fn ($product) => (float) ($product['effective_price'] ?? INF))
            ->values();

        if ($claim->isEmpty()) {
            return ['products' => $claim, 'low' => null, 'high' => null, 'symbol' => '$'];
        }

        $low = round((float) $claim->first()['effective_price'], 2);
        $high = round((float) $claim->max(fn ($product) => (float) ($product['effective_price'] ?? 0)), 2);

        return [
            'products' => $claim,
            'low' => $low,
            'high' => $high,
            'symbol' => $claim->first()['currency_symbol'] ?? '$',
        ];
    }

    /**
     * Vs-page overview. Retatrutide's narrative lead quotes per-dose trial
     * figures, so that page gets the investigational line instead. Other
     * compounds keep the narrative lead or the encyclopedia blurb.
     */
    private function vsSummary(ProductCategory $category, ?array $vsNarrative, $ep): ?string
    {
        if (strtolower((string) $category->slug) === 'retatrutide') {
            return 'Retatrutide is an investigational compound and is not FDA-approved. Trial context is in the encyclopedia entry.';
        }

        if (is_array($vsNarrative) && filled($vsNarrative['lead'] ?? null)) {
            return CompareHubBlurb::guard($category->slug, (string) $vsNarrative['lead']);
        }

        return CompareHubBlurb::guard($category->slug, $ep?->overview ?: $ep?->description);
    }

    /**
     * Vendor rows for one category, cheapest final_price first (in USD),
     * priced only ($0 excluded), with brand + coupon info attached. Used
     * by /compare/{slug} (show) and the vs pages.
     *
     * Pass $applyRequestFilters false when building the canonical document
     * (title, description, FAQ schema) for a filtered URL.
     */
    private function productsForCategory(ProductCategory $category, bool $applyRequestFilters = true)
    {
        return $this->listingQuery($applyRequestFilters)
            ->where('product_category_id', $category->id)
            ->get()
            ->map(fn (Product $product) => $this->listingRow($product))
            // Cheapest first on what the visitor pays, compared in USD so a
            // GBP or RON price is not ranked as if it were dollars.
            ->pipe(fn ($rows) => collect(ProductRowCurrency::sortByUsdPrice($rows->values()->all())));
    }

    /**
     * Visible, active, priced listings with brand, vendor settings and
     * category loaded, narrowed by the request's location / verified / usp
     * filters unless $applyRequestFilters is false.
     */
    private function listingQuery(bool $applyRequestFilters = true)
    {
        $locationFilter = '';
        $verifiedTypes = collect();
        $uspFilter = '';

        if ($applyRequestFilters) {
            // Site-wide header location filter (?location=Country). When set,
            // scope to vendors based in that country so the compare table only
            // shows relevant rows.
            $locationFilter = trim((string) request()->get('location', ''));

            // Trust filters — Colin PMAP tab 1 asked for these on compare
            // pages too. Same URL contract as /vendors: ?verified=cgmp,testing_7x
            // (AND across selected badges) and ?usp=us_manufactured. Filter
            // narrows to products whose BRAND holds the required trust
            // signals — verified via approved VendorCertificationClaim rows
            // and self-declared usps on vendor_settings.
            $verifiedTypes = collect(explode(',', (string) request()->get('verified', '')))
                ->map(fn ($t) => trim($t))
                ->filter(fn ($t) => in_array($t, ['cgmp', 'testing_7x'], true))
                ->unique()
                ->values();
            $uspFilter = trim((string) request()->get('usp', ''));
        }

        return Product::visible()
            ->where('status', 'active')
            ->where(function ($q) {
                $q->where('discount_price', '>', 0)
                  ->orWhere(function ($qq) {
                      $qq->whereNull('discount_price')->where('price', '>', 0);
                  });
            })
            ->when($locationFilter, fn ($q) => $q->whereHas(
                'brand.vendorSetting.location',
                fn ($l) => $l->where('name', $locationFilter)
            ))
            ->when($verifiedTypes->isNotEmpty(), function ($q) use ($verifiedTypes) {
                foreach ($verifiedTypes as $type) {
                    $q->whereIn('brand_id', function ($sub) use ($type) {
                        $sub->select('brand_id')
                            ->from('vendor_certification_claims')
                            ->where('type', $type)
                            ->where('status', 'approved');
                    });
                }
            })
            ->when($uspFilter, fn ($q) => $q->whereHas(
                'brand.vendorSetting',
                fn ($vs) => $vs->whereJsonContains('usps', $uspFilter)
            ))
            ->with([
                'brand' => fn ($q) => $q->forPublic(),
                'brand.vendorSetting' => fn ($q) => $q->forPublic()->with('location'),
                // display_name reads the category name; without this each
                // row ran its own category query (100+ per compare page).
                'category:id,name',
            ]);
    }

    /**
     * publicLogoUrl() checks the disk on every call. The hub maps every
     * listing, so each logo path is resolved once per request.
     */
    private function vendorLogoUrl($setting): ?string
    {
        $key = (string) ($setting?->logo ?? '');
        if (! array_key_exists($key, $this->logoUrls)) {
            $this->logoUrls[$key] = $setting?->publicLogoUrl();
        }

        return $this->logoUrls[$key];
    }

    /**
     * One vendor-table row for a listing loaded by listingQuery().
     *
     * @return array<string, mixed>
     */
    private function listingRow(Product $product): array
    {
        $retail = (float) (
            $product->discount_price && $product->discount_price < $product->price
                ? $product->discount_price
                : $product->price
        );
        $pct = $product->brand?->vendorSetting?->coupon_discount_percent;
        $pmapPrice = ($pct !== null && $pct > 0 && $pct < 100 && $retail > 0)
            ? round($retail * (1 - ((float) $pct / 100)), 2)
            : null;
        $finalPrice = $pmapPrice ?? $retail;

        $countryName = $product->brand?->vendorSetting?->location?->name;
        [$currencyCode, $currencySymbol] = \App\Support\Currency::forVendor($product->brand?->slug, $countryName);

        // withPricing adds the USD figures and $/mg used for
        // cross-currency ordering and value badges.
        return ProductRowCurrency::withPricing([
            'brand_id' => $product->brand_id,
            'brand_location_id' => $product->brand?->vendorSetting?->location_id,
            'id' => $product->id,
            'name' => $product->display_name,
            'raw_name' => $product->name,
            'product_type' => $product->product_type,
            'slug' => $product->slug,
            'price' => $product->price !== null ? (float) $product->price : null,
            'discount_price' => $product->discount_price !== null ? (float) $product->discount_price : null,
            'effective_price' => $retail,
            'final_price' => $finalPrice,
            'pmap_price' => $pmapPrice,
            'currency_code' => $currencyCode,
            'currency_symbol' => $currencySymbol,
            'image_url' => $product->image_url,
            'product_url' => $product->product_url,
            'go_url' => "/go/{$product->id}",
            'brand_name' => $product->brand?->name,
            'brand_slug' => $product->brand?->slug,
            'brand_location' => $countryName,
            // Null for a missing file; VendorLogo shows initials.
            'brand_logo' => $this->vendorLogoUrl($product->brand?->vendorSetting),
            'brand_coupon_code' => $product->brand?->vendorSetting?->coupon_code,
            'brand_discount_percent' => $pct !== null ? (float) $pct : null,
            'size_mg' => $product->size_mg,
        ]);
    }

    /**
     * Vendor-table rows for display: repeat scrapes collapsed, value
     * ranked per size, cheapest-first in USD with price outliers last, and
     * fields the tables never read dropped. Claims, counts and schema keep
     * using the full productsForCategory() rows.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>|array<int, array<string, mixed>>  $products
     * @return list<array<string, mixed>>
     */
    private function displayRows($products): array
    {
        $rows = ProductRowCurrency::sortByUsdPrice(
            ProductRowCurrency::rankValue(
                ProductRowCurrency::collapseDuplicates(collect($products)->values()->all())
            )
        );

        // usd_final_price and usd_per_mg stay so the tables can compare
        // and sort rows priced in different currencies on one scale.
        return array_map(function (array $row) {
            unset(
                $row['product_url'],
                $row['raw_name'],
                $row['image_url'],
                $row['size_mg_value'],
                $row['brand_id']
            );

            return $row;
        }, $rows);
    }
}
