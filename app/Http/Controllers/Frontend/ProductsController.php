<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SeoPage;
use App\Models\Setting;
use App\Models\Type;
use App\Models\Puse;
use App\Models\Brand;
use App\Models\Location;
use App\Models\Deal;
use App\Models\PageContent;
use App\Support\CatalogCrossLinks;
use App\Support\FaqPage;
use App\Support\LegacyCategorySlug;
use App\Support\ProductListingSeo;
use App\Support\ProductPageSeo;
use App\Support\ProductRowCurrency;
use App\Support\Currency;
use App\Support\PriceCheck;
use App\Support\VendorPage\PriceRanks;
use App\Support\VendorPage\PriceTable;
use App\Support\VendorPage\RatingSources;
use App\Support\VendorPage\SimilarVendors;
use App\Support\VendorPage\VendorCoupon;
use App\Support\VendorPage\VendorPageData;
use App\Support\VendorPage\VendorPageFields;
use App\Support\VendorPage\VendorPageHtml;
use App\Support\VendorSubmissions;
use App\Models\ProductPriceSnapshot;
use App\Models\VendorSetting;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use RalphJSmit\Laravel\SEO\Support\SEOData;

class ProductsController extends Controller
{
    /**
     * Full product <title>, already including " — Peptidemap". Long names
     * fall back to a shorter pattern inside ProductPageSeo. The meta names
     * the vendor and, when known, how many vendors list the compound. It
     * does not quote a price or a coupon percentage.
     */
    private function buildProductSeoTitle($product, $brand): string
    {
        return ProductPageSeo::title(
            (string) ($product->display_name ?? $product->name),
            $brand?->name,
            (string) $product->name
        );
    }

    private function buildProductMetaDescription($product, $brand): string
    {
        // Colin 10/21 SEO work: Google was collapsing product pages as
        // near-duplicates partly because the meta description was
        // templated identically across every product. Unique vendor
        // copy (or the generated description) stays the source. Claim
        // language is rewritten, short lines gain a publisher tail, and
        // the cut is a sentence or clause — never a trailing ellipsis.
        $source = $product->vendor_description
            ?: $product->generated_description
            ?: null;

        $vendorCount = 0;
        if ($product->product_category_id) {
            $vendorCount = Product::visible()
                ->where('status', 'active')
                ->where('product_category_id', $product->product_category_id)
                ->distinct('brand_id')
                ->count('brand_id');
        }

        $name = ProductPageSeo::normalizeProductName(
            (string) ($product->display_name ?? $product->name),
            (string) $product->name
        );

        return ProductPageSeo::fromOwnCopy(
            $source,
            $name,
            $brand?->name,
            null,
            (int) $vendorCount
        );
    }

    /**
     * Resolve a `?location=` param to the list of country-name aliases
     * callers filter against. Accepts either a numeric id (resolved to
     * the row's name) or a country name string (the global CountrySelector
     * writes the raw country name into the URL via useGlobalLocation).
     * Returns [] when the value is empty, unknown, or unresolvable, so
     * callers skip the filter rather than returning zero rows.
     *
     * Matches the BrandsController pattern so /products filters WHERE
     * THE VENDOR SHIPS TO (not just HQ) — Oasis Labs HQ is US but ships
     * to AU, so ?location=Australia keeps their categories visible.
     */
    private function resolveLocationAliases($value): array
    {
        if ($value === null || $value === '' || $value === '0') return [];
        $name = is_numeric($value)
            ? (string) (Location::whereKey((int) $value)->value('name') ?? '')
            : trim((string) $value);
        if ($name === '') return [];

        // Canonicalize common variants to the row name used in DB.
        $canonMap = [
            'us' => 'United States', 'usa' => 'United States',
            'u.s.' => 'United States', 'u.s.a.' => 'United States',
            'united states of america' => 'United States',
            'uk' => 'United Kingdom', 'great britain' => 'United Kingdom',
            'uae' => 'United Arab Emirates',
        ];
        $canonical = $canonMap[strtolower($name)] ?? $name;

        $aliases = [$canonical];
        if (strtolower($canonical) === 'united states') {
            $aliases = array_merge($aliases, ['USA', 'US']);
        } elseif (strtolower($canonical) === 'united kingdom') {
            $aliases = array_merge($aliases, ['UK', 'Great Britain']);
        } elseif (strtolower($canonical) === 'united arab emirates') {
            $aliases = array_merge($aliases, ['UAE']);
        }
        return array_values(array_unique($aliases));
    }

    /**
     * Apply the ?location= filter to a Product query. Matches a product
     * when ANY of: the product's own location, the brand's HQ location,
     * or any country the brand explicitly ships to is in $aliases.
     */
    private function applyLocationFilter($query, array $aliases): void
    {
        if (empty($aliases)) return;
        $query->where(function ($q) use ($aliases) {
            $q->whereHas('location', fn ($lq) => $lq->whereIn('name', $aliases))
              ->orWhereHas('brand.vendorSetting.shipsToLocations', fn ($lq) => $lq->whereIn('name', $aliases))
              ->orWhereHas('brand.vendorSetting.location', fn ($lq) => $lq->whereIn('name', $aliases));
        });
    }

    /**
     * 90-day price history for the product page. Snapshots are stored only
     * when a price changes, so the series is the price in force when the
     * window opened, each change inside it, and today's price. Prices are
     * the vendor's listed price (sale price when lower), in its currency.
     * Null when there is nothing to plot.
     *
     * @return array<string, mixed>|null
     */
    private function priceHistory(Product $product, string $currencySymbol): ?array
    {
        $effective = static function ($price, $sale): float {
            $price = (float) $price;
            $sale = (float) $sale;

            return ($sale > 0 && ($price <= 0 || $sale < $price)) ? $sale : $price;
        };

        try {
            $since = now()->subDays(90);
            $window = ProductPriceSnapshot::where('product_id', $product->id)
                ->where('snapshot_at', '>=', $since)
                ->orderBy('snapshot_at')
                ->get(['price', 'discount_price', 'snapshot_at']);
            $before = ProductPriceSnapshot::where('product_id', $product->id)
                ->where('snapshot_at', '<', $since)
                ->orderByDesc('snapshot_at')
                ->first(['price', 'discount_price', 'snapshot_at']);
        } catch (\Throwable $e) {
            // A missing history must never take the product page down.
            report($e);

            return null;
        }

        $points = [];
        if ($before) {
            $opening = round($effective($before->price, $before->discount_price), 2);
            if ($opening > 0) {
                $points[] = ['date' => $since->toDateString(), 'price' => $opening];
            }
        }
        foreach ($window as $snap) {
            $value = round($effective($snap->price, $snap->discount_price), 2);
            if ($value > 0) {
                $points[] = ['date' => $snap->snapshot_at->toDateString(), 'price' => $value];
            }
        }
        $current = round($effective($product->price, $product->discount_price), 2);
        if ($current > 0) {
            $points[] = ['date' => now()->toDateString(), 'price' => $current];
        }
        if (count($points) < 2) {
            return null;
        }

        $prices = array_column($points, 'price');
        $lowest = min($prices);
        $first = $points[0]['price'];

        return [
            'points' => $points,
            'lowest' => $lowest,
            'highest' => max($prices),
            'current' => $current,
            'is_lowest' => $current > 0 && $current <= $lowest + 0.005,
            'change_pct' => $first > 0 ? round(($current - $first) / $first * 100, 1) : null,
            'currency_symbol' => $currencySymbol,
            'days' => 90,
        ];
    }

    /**
     * Safely truncate a string to a given length
     * Works without mbstring extension
     */
    private function safeLimit($value, $limit = 100, $end = '...')
    {
        if (empty($value)) {
            return '';
        }

        $value = strip_tags($value);
        
        // If mbstring is available, use it
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($value) <= $limit) {
                return $value;
            }
            return mb_substr($value, 0, $limit) . $end;
        }
        
        // Fallback to regular string functions
        if (strlen($value) <= $limit) {
            return $value;
        }
        return substr($value, 0, $limit) . $end;
    }
    public function index(Request $request)
    {
        // The global CountrySelector drops ?location=<country-name> onto
        // the URL. On this categories grid the filter narrows BOTH the
        // per-category product count AND which categories render at all
        // (a category with zero products from that country is dropped).
        // Match rule mirrors BrandsController: SHIPS-TO first, HQ as
        // fallback for vendors that haven't filled their ships-to list.
        $locationAliases = $request->has('location') && $request->location
            ? $this->resolveLocationAliases($request->location)
            : [];

        $countScope = function ($q) use ($locationAliases) {
            $q->visible()->where('status', 'active');
            $this->applyLocationFilter($q, $locationAliases);
        };

        $categories = ProductCategory::where('is_active', true)
            ->withCount(['products as products_count' => $countScope])
            ->having('products_count', '>', 0)
            ->orderByDesc('products_count')
            ->orderBy('name')
            ->get()
            ->map(function ($category) use ($locationAliases) {
                // Priority order:
                //  1. A product explicitly flagged is_peptide_thumb for
                //     this category — this is the VA's deliberate pick.
                //  2. The category's own image_url (only if the underlying
                //     file actually exists on disk — stale DB references
                //     from deleted uploads otherwise render as broken).
                //  3. Any visible product in this category with an image.
                //  4. null — Vue card renders the themed SVG placeholder.
                //
                // Every product query here also honors the ?location=X
                // filter — otherwise Colin's AU view rendered Oasis-Labs
                // branded thumbnails for categories where Oasis happens
                // to hold the is_peptide_thumb flag but doesn't ship to
                // the active country (11/12 catch).
                $image = null;

                // Flagged pick — but skip when the image URL is on a host
                // we know hotlink-blocks (certified-pep serves 403 to any
                // request without a valid Referer from their own site).
                $flaggedQ = Product::visible()
                    ->where('status', 'active')
                    ->where('product_category_id', $category->id)
                    ->where('is_peptide_thumb', true)
                    ->whereNotNull('image_url')
                    ->where('image_url', '!=', '')
                    ->where('image_url', 'not like', '%certified-pep.com%');
                $this->applyLocationFilter($flaggedQ, $locationAliases);
                $flagged = $flaggedQ->first();

                // Our WebP mirror before the vendor's file: vendor originals
                // ran to 4 MB per card, and hotlink-protected hosts 403.
                if ($flagged) {
                    $image = $flagged->mirrored_image_url ?: $flagged->image_url;
                } elseif ($category->image_url
                    && \Illuminate\Support\Facades\Storage::disk('public')->exists('categories/' . $category->image_url)
                ) {
                    $image = \Illuminate\Support\Facades\Storage::url('categories/' . $category->image_url);
                } else {
                    // Prefer image URLs from hosts we know serve publicly
                    // (Julia Sep 1: category tiles were rendering the SVG
                    // placeholder because the arbitrary ->first() picked
                    // products whose image_url was blocked / needed auth /
                    // 403'd from outside the vendor's own site).
                    // Reliable-host list — verified externally-serveable
                    // as of Sep 1. NOTE: certified-pep.com images 403 to
                    // external requests (hotlink protection) even though
                    // they're on WordPress uploads paths, so we exclude
                    // certified-pep here AND put /wp-content/uploads/
                    // AFTER an explicit exclusion of that host.
                    $reliablePatterns = [
                        '%nurapeptide.com%',
                        '%instantpeptides.com%',
                        '%certapeptides.com%',
                        '%peptidegiants.com%',
                        '%cdn11.bigcommerce.com%',
                        '%cdn.shopify.com%',
                        '%.supabase.co%',
                        '%myoasislabs.com/wp-content/uploads/%',
                    ];
                    // A product with our own mirror always serves, so it
                    // qualifies whatever the vendor's host; mirrored first.
                    $sampleQ = Product::visible()
                        ->where('status', 'active')
                        ->where('product_category_id', $category->id)
                        ->whereNotNull('image_url')
                        ->where('image_url', '!=', '')
                        ->where(function ($q) use ($reliablePatterns) {
                            $q->where(fn ($m) => $m->whereNotNull('mirrored_image_url')->where('mirrored_image_url', '!=', ''));
                            foreach ($reliablePatterns as $p) $q->orWhere('image_url', 'like', $p);
                        })
                        ->orderByRaw('mirrored_image_url IS NULL')
                        ->orderBy('id');
                    $this->applyLocationFilter($sampleQ, $locationAliases);
                    $sample = $sampleQ->first();
                    // Fall back to any visible product with an image if
                    // no reliable-host match exists (e.g. small compound
                    // category where every vendor's on their own domain).
                    // Same certified-pep + location constraints.
                    if (!$sample) {
                        $sampleFallbackQ = Product::visible()
                            ->where('status', 'active')
                            ->where('product_category_id', $category->id)
                            ->whereNotNull('image_url')
                            ->where('image_url', '!=', '')
                            ->where('image_url', 'not like', '%certified-pep.com%')
                            ->orderByRaw('mirrored_image_url IS NULL')
                            ->orderBy('id');
                        $this->applyLocationFilter($sampleFallbackQ, $locationAliases);
                        $sample = $sampleFallbackQ->first();
                    }
                    $image = $sample ? ($sample->mirrored_image_url ?: $sample->image_url) : null;
                }

                return [
                    'id' => $category->id,
                    'name' => \App\Support\CompoundDisplay::label($category->name),
                    'slug' => $category->slug,
                    'total_items' => $category->products_count,
                    'image' => $image,
                    'description' => $category->description,
                    'research_area' => $category->research_area,
                ];
            });
        
        // Generate SEO data (editable via Admin -> Settings -> SEO Pages, key: "products")
        $siteName = Setting::where('key', 'site_name')->value('value') ?? 'Peptidemap';
        $defaultTitle = 'Peptides - Browse All Products';
        $defaultDescription = 'Browse our comprehensive collection of peptides. Compare products, prices, and vendors to find the best peptides for your research needs.';

        $seoPage = SeoPage::where('key', 'products')->first();

        // ItemList JSON-LD for the category groups shown on this page (rendered by app.blade.php)
        $itemListSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => 'Research Peptide Categories',
            'numberOfItems' => $categories->count(),
            'itemListElement' => $categories->take(20)->values()->map(fn ($c, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'url' => url("/product/{$c['slug']}"),
                'name' => $c['name'],
            ])->all(),
        ];

        $seo = [
            'key' => 'products',
            'title' => $seoPage?->title ?: $defaultTitle,
            'description' => $seoPage?->description ?: $defaultDescription,
            'og_title' => $seoPage?->og_title ?: ($seoPage?->title ?: $defaultTitle),
            'og_description' => $seoPage?->og_description ?: ($seoPage?->description ?: $defaultDescription),
            'og_image' => $seoPage?->og_image ?: \App\Support\OgImageUrl::page('products'),
            // Backward-compatible field used by some pages
            'image' => $seoPage?->og_image ?: \App\Support\OgImageUrl::page('products'),
            'url' => url('/products'),
            'schema' => [$itemListSchema],
        ];

        // Store SEO data in session for Blade template access (server-rendered OG/Twitter tags)
        session(['page_seo_data' => $seo]);

        return Inertia::render('Frontend/Products', [
            'productGroups' => $categories,
            'seo' => $seo,
        ]);
    }

    public function showProduct(Request $request, $vendorSlug, $productSlug, $id)
    {
        // Find product by id and slug
        $product = Product::with([
            'brand' => fn ($q) => $q->forPublic(),
            'brand.vendorSetting' => fn ($q) => $q->forPublic(),
            'brand.vendorSetting.location:id,name',
            'location', 'types', 'puses', 'category',
        ])
            ->visible()
            ->where('id', $id)
            ->where('slug', $productSlug)
            ->where('status', 'active')
            ->first();

        if (!$product) {
            abort(404, 'Product not found');
        }

        // Related products: comparison-shopping angle first — same compound
        // (category) from OTHER vendors so the visitor can price-compare, then
        // fill from same brand's other products if there's still room. Cap at
        // 12 total to keep the section scannable.
        //
        // Guard against the NULL-category footgun: without this, an uncategorized
        // product would "match" every OTHER uncategorized product in the DB
        // because Laravel translates ->where('col', null) into `col IS NULL`.
        $relatedLimit = 12;
        // Card relations: coupon fields for the "with code" price, location
        // for currency, and a slim category so display_name doesn't query
        // once per row.
        $relatedWith = [
            'brand' => fn ($q) => $q->forCard(),
            'brand.vendorSetting' => fn ($q) => $q->forCard(),
            'brand.vendorSetting.location:id,name',
            'category:id,name,slug',
        ];
        $relatedRows = [];

        if ($product->product_category_id) {
            // Other vendors' same-compound listings first, so the visitor can
            // price-compare. A wider pool is pulled and ranked here: same
            // vial size first by USD $/mg, then other sizes by $/mg.
            $otherVendorQuery = Product::with($relatedWith)
                ->visible()
                ->where('status', 'active')
                ->where('product_category_id', $product->product_category_id)
                ->where('id', '!=', $product->id)
                ->where('brand_id', '!=', $product->brand_id);
            // If the current product has a type, prefer same-type matches.
            if ($product->product_type) {
                $otherVendorQuery->where('product_type', $product->product_type);
            }
            $pool = $otherVendorQuery
                ->orderByRaw('COALESCE(discount_price, price) ASC')
                ->take(80)
                ->get()
                ->map(fn ($p) => ProductRowCurrency::cardRow($p))
                ->all();
            $pool = ProductRowCurrency::rankValue(ProductRowCurrency::collapseDuplicates($pool));

            $currentMg = \App\Support\ComparePriceStats::parseSizeMg($product->size_mg !== null ? (string) $product->size_mg : null);
            $sameSize = [];
            $otherSize = [];
            foreach ($pool as $row) {
                $rowMg = $row['size_mg_value'] ?? null;
                if ($currentMg !== null && $rowMg !== null && abs((float) $rowMg - $currentMg) < 0.0001) {
                    $sameSize[] = $row;
                } else {
                    $otherSize[] = $row;
                }
            }
            $relatedRows = array_slice(array_merge(
                ProductRowCurrency::sortByValue($sameSize),
                ProductRowCurrency::sortByValue($otherSize)
            ), 0, $relatedLimit);
        }

        // Top-up from same brand's other products if we still have room.
        if (count($relatedRows) < $relatedLimit && $product->brand_id) {
            $fill = Product::with($relatedWith)
                ->visible()
                ->where('status', 'active')
                ->where('brand_id', $product->brand_id)
                ->where('id', '!=', $product->id)
                ->whereNotIn('id', array_column($relatedRows, 'id'))
                ->orderByDesc('rating_count')
                ->orderByDesc('featured')
                ->take($relatedLimit - count($relatedRows))
                ->get()
                ->map(fn ($p) => ProductRowCurrency::cardRow($p))
                ->all();
            $relatedRows = array_merge($relatedRows, $fill);
        }

        $relatedProducts = collect($relatedRows)->map(fn (array $row) => [
            'id' => $row['id'],
            'name' => $row['display_name'] ?: $row['name'],
            // Vendor's own name, for the card's pack-size line.
            'raw_name' => $row['name'],
            'product_type' => $row['product_type'],
            'slug' => $row['slug'],
            'image_url' => $row['image_url'],
            'price' => $row['price'],
            'discount_price' => $row['discount_price'],
            'size_mg' => $row['size_mg'],
            'currency_code' => $row['currency_code'],
            'currency_symbol' => $row['currency_symbol'],
            'brand_discount_percent' => $row['brand_discount_percent'],
            'brand_coupon_code' => $row['brand_coupon_code'],
            'rating_average' => $row['rating_average'],
            'rating_count' => $row['rating_count'],
            'price_per_mg' => $row['price_per_mg'],
            'best_value' => (bool) ($row['best_value'] ?? false),
            'brand' => $row['brand'] ? ['name' => $row['brand']['name'], 'slug' => $row['brand']['slug']] : null,
        ])->values();

        // Get brand initials
        $brand = $product->brand;
        $initials = 'PS';
        if ($brand && !empty($brand->name)) {
            // Split by spaces and filter out empty strings
            $words = array_filter(explode(' ', trim($brand->name)));
            $words = array_values($words); // Re-index array
            
            if (count($words) >= 2) {
                // Take first letter of first two words
                $initials = strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
            } elseif (count($words) == 1) {
                // If only one word, take first two characters
                $word = $words[0];
                $initials = strtoupper(substr($word, 0, 2));
                // If word is only one character, pad with first character
                if (strlen($initials) < 2) {
                    $initials = strtoupper($word[0] . $word[0]);
                }
            } else {
                // Fallback
                $initials = strtoupper(substr($brand->name, 0, 2));
            }
        }

        // Get brand reviews if brand exists
        $reviews = [];
        if ($brand) {
            $approvedReviews = $brand->approvedReviews()
                ->with('user')
                ->orderBy('created_at', 'desc')
                ->get();
            
            $verifiedMap = \App\Models\VendorReview::computeVerifiedMap($approvedReviews);
            $reviews = $approvedReviews->map(function ($review) use ($verifiedMap) {
                return [
                    'id' => $review->id,
                    'rating' => $review->rating,
                    'review' => $review->review ?? '',
                    'user_name' => $review->user ? $review->user->name : $review->user_name,
                    'user_id' => $review->user_id,
                    'created_at' => $review->created_at->format('Y-m-d'),
                    'shipping_time' => $review->shipping_time,
                    'customer_service' => $review->customer_service,
                    'quality' => $review->quality,
                    'cost' => $review->cost,
                    'packaging' => $review->packaging,
                    'verified' => $verifiedMap[$review->id] ?? false,
                ];
            })->toArray();
        }

        // Get discount code: check for active deal first, then vendorSetting coupon_code, then default to PMAP
        $discountCode = 'PMAP';
        if ($brand) {
            if (Schema::hasTable('deals')) {
                $activeDeal = Deal::where('brand_id', $brand->id)
                    ->where('active', true)
                    ->where(function ($query) {
                        $query->whereNull('expiry_date')
                            ->orWhere('expiry_date', '>=', now());
                    })
                    ->where(function ($query) {
                        $query->whereNull('usage_limit')
                            ->orWhereRaw('used_count < usage_limit');
                    })
                    ->first();
                
                if ($activeDeal) {
                    $discountCode = $activeDeal->code;
                } elseif ($brand->vendorSetting && $brand->vendorSetting->coupon_code) {
                    $discountCode = $brand->vendorSetting->coupon_code;
                }
            } elseif ($brand->vendorSetting && $brand->vendorSetting->coupon_code) {
                $discountCode = $brand->vendorSetting->coupon_code;
            }
        }

        // Generate SEO data for product detail.
        // Priority: stored SEO from the database, otherwise the neutral auto title.
        $productSlugForUrl = $product->slug ?: Str::slug($product->display_name ?? $product->name ?? 'product');
        $productUrl = $brand && $brand->slug
            ? url("/product/{$brand->slug}/{$productSlugForUrl}/{$product->id}")
            : url("/product/{$productSlugForUrl}/{$product->id}");
        
        // Build product image URL - handle both absolute URLs and relative paths
        $productImage = null;
        if ($product->image_url) {
            if (str_starts_with($product->image_url, 'http')) {
                $productImage = $product->image_url;
            } else {
                $productImage = url($product->image_url);
            }
        }
        
        // Check if stored SEO data exists
        $hasStoredSeo = !empty($product->seo_page_title) || !empty($product->seo_description);

        $autoSeoDescription = $this->buildProductMetaDescription($product, $brand);
        $autoSeoTitle = $this->buildProductSeoTitle($product, $brand);

        if ($hasStoredSeo) {
            // Stored seo_page_title / seo_description / og copies are
            // filtered here, at render time. The database row is not
            // rewritten. Claim text falls back to the generated copy,
            // and a long title is cut at the last space to 60 characters.
            $seoTitle = ProductPageSeo::storedTitle($product->seo_page_title, $autoSeoTitle);
            $seoDescription = ProductPageSeo::storedDescription($product->seo_description, $autoSeoDescription);
            $seoOgTitle = ProductPageSeo::storedTitle($product->seo_og_title, $seoTitle);
            $seoOgDescription = ProductPageSeo::storedDescription($product->seo_og_description, $seoDescription);
            // Version param tied to updated_at — when the product changes
            // (price, image, name, category), the OG URL changes too, which
            // busts every downstream cache (Cloudflare edge + Discord/FB/X/
            // LinkedIn OG scrapers that key on URL). Without this, a shared
            // link's preview never updates after the first scrape.
            $ogV = ($product->updated_at?->timestamp ?? 0).'-'.\App\Support\OgImageRevision::COPY.'-'.\App\Support\OgImageRevision::PRODUCT;
            $seoOgImage = $product->seo_og_image
                ? (str_starts_with($product->seo_og_image, 'http') ? $product->seo_og_image : url($product->seo_og_image))
                : route('og.product', ['id' => $product->id]) . '?v=' . $ogV;
        } else {
            $seoTitle = $autoSeoTitle;
            $seoDescription = $autoSeoDescription;
            $seoOgTitle = $seoTitle;
            $seoOgDescription = $seoDescription;
            $ogV = ($product->updated_at?->timestamp ?? 0).'-'.\App\Support\OgImageRevision::COPY.'-'.\App\Support\OgImageRevision::PRODUCT;
            $seoOgImage = route('og.product', ['id' => $product->id]) . '?v=' . $ogV;
        }
        
        // Product + BreadcrumbList JSON-LD (rendered by app.blade.php)
        $productSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->display_name,
            'image' => $productImage ? [$productImage] : null,
            'description' => ProductPageSeo::schemaDescription(
                $product->description ?: $product->vendor_description ?: $product->generated_description,
                ProductPageSeo::normalizeProductName(
                    (string) ($product->display_name ?? $product->name),
                    (string) $product->name
                ),
                $brand?->name
            ),
            'brand' => $brand ? ['@type' => 'Brand', 'name' => $brand->name] : null,
            'sku' => (string) $product->id,
            'offers' => [
                '@type' => 'Offer',
                'url' => $productUrl,
                'priceCurrency' => 'USD',
                'price' => number_format((float) ($product->discount_price ?: $product->price), 2, '.', ''),
                'availability' => 'https://schema.org/' . ($product->availability === 'in_stock' ? 'InStock' : 'OutOfStock'),
                'seller' => $brand ? ['@type' => 'Organization', 'name' => $brand->name] : null,
            ],
        ];
        // Product aggregateRating only when this listing has its own reviews.
        // A vendor-level score (native, Trustpilot, or Reviews.io) describes
        // the store, not this product, so it is not attached here.
        $productRatingCount = (int) ($product->rating_count ?? 0);
        if ($productRatingCount > 0) {
            $productSchema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => round((float) $product->rating_average, 1),
                'reviewCount' => $productRatingCount,
            ];
        }

        $breadcrumbSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_values(array_filter([
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => 'https://peptidemap.com/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Vendors', 'item' => 'https://peptidemap.com/brands'],
                $brand ? ['@type' => 'ListItem', 'position' => 3, 'name' => $brand->name, 'item' => 'https://peptidemap.com/brand/' . $brand->slug] : null,
                ['@type' => 'ListItem', 'position' => $brand ? 4 : 3, 'name' => $product->display_name],
            ])),
        ];

        // Build SEO array (same format as products/brands pages)
        $seo = [
            'key' => 'product',
            'title' => $seoTitle,
            'description' => $seoDescription,
            'og_title' => $seoOgTitle,
            'og_description' => $seoOgDescription,
            'og_image' => $seoOgImage,
            // Backward-compatible field used by some pages
            'image' => $seoOgImage,
            'url' => $productUrl,
            'canonical' => $productUrl,
            'schema' => [$productSchema, $breadcrumbSchema],
        ];

        // Store SEO data in session for Blade template access (server-rendered OG/Twitter tags)
        session(['page_seo_data' => $seo]);

        [$detailCurrencyCode, $detailCurrencySymbol] = ProductRowCurrency::resolve($product);
        $detailPricing = ProductRowCurrency::withPricing([
            'name' => $product->name,
            'slug' => $product->slug,
            'product_type' => $product->product_type,
            'size_mg' => $product->size_mg,
            'price' => $product->price,
            'discount_price' => $product->discount_price,
            'brand_discount_percent' => $product->brand_discount_percent,
            'currency_code' => $detailCurrencyCode,
        ]);

        return Inertia::render('Frontend/ProductDetail', [
            'priceHistory' => $this->priceHistory($product, $detailCurrencySymbol),
            'product' => [
                'price_per_mg' => $detailPricing['price_per_mg'],
                'id' => $product->id,
                'name' => $product->display_name,
                'original_name' => $product->getRawOriginal('name'),
                'product_type' => $product->product_type,
                'slug' => $product->slug,
                // Fallback chain (Colin 10/20 — Google dedup fix):
                //   1. vendor_description (scraped from vendor site)
                //   2. generated_description (Claude AI gap-filler)
                //   3. description (original stored boilerplate)
                // Each layer is more fallback-y than the last; every one
                // is strictly more unique than our old approach of showing
                // the same boilerplate on every page.
                'description' => $product->vendor_description
                    ?: $product->generated_description
                    ?: $product->description,
                'price' => $product->price,
                'discount_price' => $product->discount_price,
                'currency_code' => ProductRowCurrency::resolve($product)[0],
                'currency_symbol' => ProductRowCurrency::resolve($product)[1],
                'size_mg' => $product->size_mg,
                'image_url' => $product->mirrored_image_url ?: $product->image_url,
                'availability' => $product->availability,
                'verified' => $product->verified,
                'rating_average' => (float) ($product->rating_average ?? 0),
                'rating_count' => (int) ($product->rating_count ?? 0),
                'product_url' => $product->product_url,
                'category' => $product->category ? [
                    'id' => $product->category->id,
                    // Visible label uses the compound pseudonym map
                    // (Sep 14) — vendor-friendly optics. The raw name
                    // is retained on the SEO side via slug + schema.
                    'name' => \App\Support\CompoundDisplay::label($product->category->name),
                    'slug' => $product->category->slug,
                ] : null,
            ],
            'brand' => $brand ? [
                'id' => $brand->id,
                'name' => $brand->name,
                'slug' => $brand->slug,
                'is_active' => $brand->is_active,
                'initials' => $initials,
                'logo' => $brand->vendorSetting && $brand->vendorSetting->logo 
                    ? asset('storage/' . $brand->vendorSetting->logo) 
                    : null,
                'shop_url' => $brand->vendorSetting->shop_url ?? null,
                'discount_code' => $discountCode,
                'discount_percent' => $brand->vendorSetting?->coupon_discount_percent !== null
                    ? (float) $brand->vendorSetting->coupon_discount_percent
                    : null,
            ] : null,
            'relatedProducts' => $relatedProducts,
            'reviews' => $reviews,
            'seo' => $seo,
        ]);
    }

    public function show(Request $request, $slug)
    {
        // Find category by slug. The exact match is checked in PHP because
        // production MySQL's case-insensitive collation would otherwise treat
        // /product/bpc-157 as an exact match for the stored slug BPC-157.
        // If there is no exact match, a single case-insensitive match is used;
        // two or more case-insensitive matches return 404.
        $category = ProductCategory::where('slug', $slug)
            ->where('is_active', true)
            ->get()
            ->first(fn (ProductCategory $c) => (string) $c->slug === (string) $slug);

        if (! $category) {
            $matches = ProductCategory::where('is_active', true)
                ->whereRaw('LOWER(slug) = ?', [strtolower($slug)])
                ->orderBy('id')
                ->get();
            $category = $matches->count() === 1 ? $matches->first() : null;
        }

        // Slugs renamed on 2026-11-13 (/product/HGH%20191AA) 301 to the
        // new slug below, like a letter-case variant.
        if (! $category) {
            $category = LegacyCategorySlug::find((string) $slug);
        }

        if (!$category) {
            abort(404, 'Category not found');
        }

        // Each listing has one URL. A request that loaded a row whose
        // stored slug differs (letter case, or trailing spaces under
        // MySQL PAD SPACE) 301s to the stored slug and keeps the query
        // string. The target resolves exactly, so it cannot loop.
        if ((string) $category->slug !== (string) $slug) {
            $qs = $request->getQueryString();

            return redirect(
                '/product/'.rawurlencode((string) $category->slug).($qs ? '?'.$qs : ''),
                301
            );
        }

        // Start building query for products in this category. Only what
        // the card renders is loaded: the full category row carried both
        // pages' agency intro/FAQ text into every listing (2.3MB on
        // BPC-157), and location/types/puses were never rendered.
        $query = Product::with([
                'brand' => fn ($q) => $q->forCard(),
                'brand.vendorSetting' => fn ($q) => $q->forCard(),
                // Needed for ProductRowCurrency::cardRow(): maps the
                // brand's HQ country to a currency symbol so a non-US
                // vendor's prices render in their own currency instead
                // of defaulting to USD.
                'brand.vendorSetting.location:id,name',
                'category:id,name,slug',
            ])
            ->visible()
            ->where('product_category_id', $category->id)
            ->where('status', 'active');

        // Apply search
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%");
                //   ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Apply filters
        if ($request->has('use') && $request->use) {
            $query->whereHas('puses', function ($q) use ($request) {
                $q->where('puses.id', $request->use);
            });
        }

        if ($request->has('type') && $request->type) {
            $query->whereHas('types', function ($q) use ($request) {
                $q->where('types.id', $request->type);
            });
        }

        if ($request->has('location') && $request->location) {
            // Accept a numeric id OR a country name (the global CountrySelector
            // dumps the raw name into the URL via useGlobalLocation.applyLocation
            // — "?location=United States" etc). Match ships-to first, HQ as
            // fallback — mirrors BrandsController so a US-HQ vendor that ships
            // to AU still surfaces on ?location=Australia.
            $this->applyLocationFilter($query, $this->resolveLocationAliases($request->location));
        }

        if ($request->has('verification') && $request->verification !== '') {
            $query->where('verified', $request->verification === '1' || $request->verification === 'true');
        }

        if ($request->has('brand') && $request->brand) {
            $query->where('brand_id', $request->brand);
        }

        // Dosage size filter — multi-select. URL carries a
        // comma-separated list (?size=10mg,10mg/2.5mg). Matches any
        // product whose size_mg is in the set. Backwards-compatible
        // with the older single-value ?size=X shape. Colin PMAP Sep 22.
        if ($request->filled('size')) {
            $sizes = collect(explode(',', $request->size))
                ->map(fn ($s) => trim($s))
                ->filter()
                ->unique()
                ->values();
            if ($sizes->isNotEmpty()) {
                $query->whereIn('size_mg', $sizes);
            }
        }

        // Product Format filter — Colin PMAP Sep 30 (#13). URL carries
        // ?format=Peptide,Capsule,Nasal%20Spray,Topical,Kit as a
        // comma-separated whitelist. NULL product_type reads as
        // "Peptide" (the implicit default), so include NULL rows when
        // "Peptide" is in the selection.
        if ($request->filled('format')) {
            $formats = collect(explode(',', $request->format))
                ->map(fn ($f) => trim($f))
                ->filter(fn ($f) => in_array($f, ['Peptide', 'Capsule', 'Nasal Spray', 'Topical', 'Kit', 'Pens'], true))
                ->unique()
                ->values();
            if ($formats->isNotEmpty()) {
                $query->where(function ($q) use ($formats) {
                    $q->whereIn('product_type', $formats->all());
                    if ($formats->contains('Peptide')) {
                        $q->orWhereNull('product_type');
                    }
                });
            }
        }

        if ($request->has('cost_min') && $request->cost_min) {
            $query->where('price', '>=', $request->cost_min);
        }

        if ($request->has('cost_max') && $request->cost_max) {
            $query->where('price', '<=', $request->cost_max);
        }

        if ($request->has('in_stock') && $request->in_stock === '1') {
            $query->where('availability', 'in_stock');
        }

        // On Sale filter - product has a discount price
        if ($request->has('on_sale') && $request->on_sale === '1') {
            $query->whereNotNull('discount_price');
        }

        // lab_tested and min_purity are ignored. Scraped rows no longer
        // carry invented flags, so honoring old URLs would hide almost
        // every listing. The catalog UI no longer sends these params.

        // First-Timer Deals filter
        if ($request->has('first_timer_deals') && $request->first_timer_deals === '1') {
            $query->where('first_timer_deals', true);
        }

        // Sort default is 'featured' — is_peptide_thumb curated picks first,
        // then popular (rating_count DESC), then higher effective price DESC
        // as the tiebreak. Colin Sep 7: 'we need to focus on ways to sell
        // the BEST products not cheapest, or we make less money'. Cheapest-
        // first is revenue-hostile on an affiliate model — higher AOV means
        // higher commission per outbound click. Users can still opt into
        // cheapest via ?sort=price&sort_dir=asc.
        // Allowlist: an unknown ?sort= value used to reach orderBy() raw
        // and 500 the page.
        $sortBy = (string) $request->get('sort', 'featured');
        if (!in_array($sortBy, ['featured', 'price', 'value', 'popular', 'reviews', 'rating'], true)) {
            $sortBy = 'featured';
        }
        $sortDir = in_array(strtolower($request->get('sort_dir', 'desc')), ['asc', 'desc'])
            ? strtolower($request->get('sort_dir', 'desc'))
            : 'desc';

        if ($sortBy === 'featured') {
            // Pinned picks first, then single vials ahead of multi-unit
            // listings (kits, packs, bundles, bulk). With review counts near
            // zero the price tiebreak otherwise opened pages with 2,000+
            // dollar 10-vial kits. Mirrors ComparePriceStats' multi-unit
            // signals using LIKE so it runs on MySQL and SQLite.
            $query->orderByDesc('is_peptide_thumb')
                  ->orderByRaw(
                      "CASE WHEN product_type = 'Kit'"
                      . " OR LOWER(name) LIKE '%kit%' OR LOWER(name) LIKE '%pack%'"
                      . " OR LOWER(name) LIKE '%vials%' OR LOWER(name) LIKE '%bundle%'"
                      . " OR LOWER(name) LIKE '%box%' OR LOWER(name) LIKE '%bulk%'"
                      . " OR name LIKE '%\u{00D7}%'"
                      . ' THEN 1 ELSE 0 END ASC'
                  )
                  ->orderByDesc('rating_count')
                  ->orderByRaw('COALESCE(discount_price, price) DESC');
        } elseif ($sortBy === 'price' || $sortBy === 'value') {
            // value is re-ordered by USD $/mg in PHP below; price order is
            // a sane base if a caller asks for a small per_page.
            $query->orderByRaw('COALESCE(discount_price, price) ' . ($sortBy === 'value' ? 'asc' : $sortDir));
        } elseif ($sortBy === 'popular') {
            $query->orderByDesc('rating_count');
        } elseif ($sortBy === 'reviews') {
            $query->orderBy('rating_count', $sortDir);
        } else {
            $query->orderBy('rating_average', $sortDir);
        }
        // Unique tiebreaker: rows tied on every key above come back in a
        // different order per query, so pages repeated some and skipped
        // others.
        $query->orderBy('products.id');

        // Category pages should show every product in the category, not a
        // paginated slice — researchers compare vendor pricing across the
        // whole catalog for one compound, so cutting it off at page 1 hides
        // exactly the data they came for. Default per_page to a high cap
        // and respect an explicit smaller override if a user/bot wants one.
        $perPage = (int) $request->get('per_page', 1000);
        if ($perPage < 1 || $perPage > 1000) {
            $perPage = 1000;
        }
        $paged = $query->paginate($perPage)
            ->through(fn ($p) => ProductRowCurrency::cardRow($p) + ['featured_pin' => (bool) $p->is_peptide_thumb]);

        // Collapse repeat scrapes of one offer, then rank value per size.
        // Price-based sorts compare in USD so a GBP or RON listing is not
        // ranked as if it were dollars.
        $pageRows = $paged->items();
        $rows = ProductRowCurrency::rankValue(ProductRowCurrency::collapseDuplicates($pageRows));
        $removed = count($pageRows) - count($rows);
        if ($sortBy === 'featured') {
            $rows = ProductRowCurrency::sortFeatured($rows);
        } elseif ($sortBy === 'value') {
            $rows = ProductRowCurrency::sortByValue($rows);
        } elseif ($sortBy === 'price') {
            $rows = ProductRowCurrency::sortByUsdPrice($rows);
            if ($sortDir === 'desc') {
                // Reverse priced rows only; outliers stay at the end.
                $outliers = array_values(array_filter($rows, fn ($r) => ! empty($r['price_outlier'])));
                $priced = array_values(array_filter($rows, fn ($r) => empty($r['price_outlier'])));
                $rows = array_merge(array_reverse($priced), $outliers);
            }
        }
        $rows = array_map(function (array $row) {
            unset($row['product_url'], $row['featured_pin']);

            return $row;
        }, $rows);

        $products = new LengthAwarePaginator(
            $rows,
            max(count($rows), $paged->total() - $removed),
            $paged->perPage(),
            $paged->currentPage(),
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Get filter options for this category
        $baseQuery = Product::visible()
            ->where('status', 'active')
            ->where('product_category_id', $category->id);

        // Available dosage sizes for this category — string column now,
        // sort by the leading numeric token so "5mg" comes before "10mg"
        // and bare blends sort to the end naturally.
        // Filter out junk size strings like "2vials+water+syringes" that land
        // in size_mg at scrape time. Only clean dose patterns survive.
        $availableSizes = (clone $baseQuery)
            ->whereNotNull('size_mg')
            ->where('size_mg', '!=', '')
            ->selectRaw('DISTINCT size_mg')
            ->pluck('size_mg')
            ->filter(function ($s) {
                if (!is_string($s)) return false;
                return (bool) preg_match('/^[0-9]+(?:\.[0-9]+)?\s*(?:mg|mcg|ml|iu|g|oz)?(?:\s*\/\s*[0-9]+(?:\.[0-9]+)?\s*(?:mg|mcg|ml|iu|g|oz)?)*$/i', trim($s));
            })
            ->sortBy(fn ($s) => (float) preg_replace('/^([0-9.]+).*/', '$1', (string) $s))
            ->values();

        $filterOptions = [
            'brands' => Brand::whereHas('products', function ($q) use ($category) {
                $q->visible()
                  ->where('status', 'active')
                  ->where('product_category_id', $category->id);
            })->get(['id', 'name']),
            'sizes' => $availableSizes,
        ];

        // Get price range
        $priceRange = $baseQuery->selectRaw('MIN(price) as min_price, MAX(price) as max_price')->first();

        // Generate SEO data for category listing (automatically from category fields)
        $siteName = Setting::where('key', 'site_name')->value('value') ?? 'Peptidemap';
        $categoryUrl = url('/product/'.rawurlencode($category->slug));
        
        // OG image: always serve a unique-per-compound card via the
        // dynamic /og/compound/{slug}.png render so every /product/{slug}
        // page has its own social preview (was falling back to the site
        // default whenever a category didn't have a stored image_url).
        // The ?v= version bumps when the category or its copy rev changes.
        $ogV = ($category->updated_at?->timestamp ?? 0).'-'.\App\Support\OgImageRevision::COPY;
        $categoryImage = \App\Support\OgImageUrl::compound((string) $category->slug, (string) $ogV);
        
        // Slugs that fail the sitemap's route-safe check are the 8 broken
        // category rows (a slash or whitespace in the stored slug). They
        // keep the previous title and meta. Colin is cleaning those rows.
        // uncategorized is route-safe, but it is a bucket, not a compound,
        // so it keeps the previous title and meta too.
        if (! ProductListingSeo::usesVendorTemplate($category->slug)) {
            $seoTitle = $category->name.' – '.$siteName;
            $seoDescription = $category->description
                ? $this->safeLimit($category->description, 155)
                : 'Browse '.$category->name.' peptides. Compare products, prices, and vendors.';
            $seoH1 = null;
        } else {
            $vendorCount = Product::visible()
                ->where('status', 'active')
                ->where('product_category_id', $category->id)
                ->distinct('brand_id')
                ->count('brand_id');
            $listingName = ProductListingSeo::compoundName($category->name);
            $seoTitle = ProductListingSeo::title($listingName, (int) $vendorCount);
            $seoDescription = ProductListingSeo::description($listingName, (int) $vendorCount);
            // Keep the bot heading on the raw compound name. The visible
            // H1 stays the uppercased display label, including GLP codes.
            $seoH1 = $category->name;
        }

        // BreadcrumbList + ItemList + AggregateOffer schema for parity
        // with /compare/{slug} (Ashton 11/11 blocker #4).
        $breadcrumbSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Peptides', 'item' => url('/products')],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $category->name, 'item' => $categoryUrl],
            ],
        ];
        $pageSchemas = [$breadcrumbSchema];

        $itemsForSchema = method_exists($products, 'items') ? $products->items() : [];
        if (!empty($itemsForSchema)) {
            $listRows = array_values(array_slice($itemsForSchema, 0, 30));
            $elements = [];
            // AggregateOffer covers every visible listing (after duplicate
            // collapse), not just the 30 ItemList rows, so offerCount and the
            // price range match the page. Mixed currencies compare and emit
            // in USD via config/currency_rates.php. Price outliers (a stale
            // $4.95 vial among ~$100 listings) count as offers but cannot
            // set lowPrice.
            $usdOffers = [];
            $usdLowCandidates = [];
            foreach ($itemsForSchema as $offerRow) {
                $offerRow = is_array($offerRow) ? $offerRow : (array) $offerRow;
                $listed = isset($offerRow['discount_price']) && $offerRow['discount_price']
                    ? (float) $offerRow['discount_price']
                    : (isset($offerRow['price']) ? (float) $offerRow['price'] : 0.0);
                $usd = $listed > 0 ? Currency::toUsd($listed, (string) ($offerRow['currency_code'] ?? 'USD')) : null;
                if ($usd !== null && $usd > 0) {
                    $usdOffers[] = $usd;
                    if (empty($offerRow['price_outlier'])) {
                        $usdLowCandidates[] = $usd;
                    }
                }
            }
            $offerCount = count($usdOffers);
            $lowPrice = $usdLowCandidates ? number_format(min($usdLowCandidates), 2, '.', '') : null;
            $highPrice = $offerCount ? number_format(max($usdOffers), 2, '.', '') : null;
            foreach ($listRows as $i => $p) {
                $row = is_array($p) ? $p : (array) $p;
                $brandName = $row['brand']['name'] ?? ($row['brand_name'] ?? null);
                $brandSlug = $row['brand']['slug'] ?? ($row['brand_slug'] ?? null);
                $prodSlug = $row['slug'] ?? '';
                $prodId = $row['id'] ?? null;
                $prodUrl = ($brandSlug && $prodSlug && $prodId)
                    ? url("/product/{$brandSlug}/{$prodSlug}/{$prodId}")
                    : null;
                $price = isset($row['discount_price']) && $row['discount_price']
                    ? (float) $row['discount_price']
                    : (isset($row['price']) ? (float) $row['price'] : null);
                $elements[] = [
                    '@type' => 'ListItem',
                    'position' => $i + 1,
                    'item' => array_filter([
                        '@type' => 'Product',
                        'name' => $row['name'] ?? $category->name,
                        'url' => $prodUrl,
                        'category' => $category->name,
                        'brand' => $brandName ? ['@type' => 'Brand', 'name' => $brandName] : null,
                        'offers' => $price ? [
                            '@type' => 'Offer',
                            'price' => (string) $price,
                            'priceCurrency' => $row['currency_code'] ?? 'USD',
                            'availability' => 'https://schema.org/InStock',
                            'url' => $prodUrl,
                            'seller' => $brandName ? ['@type' => 'Organization', 'name' => $brandName] : null,
                        ] : null,
                    ]),
                ];
            }
            $pageSchemas[] = [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'name' => $category->name . ' vendor listings',
                'numberOfItems' => count($elements),
                'itemListElement' => $elements,
            ];
            if ($offerCount > 0 && $lowPrice !== null) {
                $pageSchemas[] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'Product',
                    'name' => $category->name,
                    'description' => $seoDescription,
                    'url' => $categoryUrl,
                    'offers' => [
                        '@type' => 'AggregateOffer',
                        'offerCount' => $offerCount,
                        'lowPrice' => $lowPrice,
                        'highPrice' => $highPrice,
                        'priceCurrency' => 'USD',
                    ],
                ];
            }
        }

        // Build SEO array (same format as other pages)
        $seo = [
            'key' => 'product-listing',
            'title' => $seoTitle,
            'description' => $seoDescription,
            'og_title' => $seoTitle,
            'og_description' => $seoDescription,
            'og_image' => $categoryImage,
            // Backward-compatible field used by some pages
            'image' => $categoryImage,
            'url' => $categoryUrl,
            'canonical' => $categoryUrl,
            'schema' => $pageSchemas,
        ];
        if ($seoH1 !== null) {
            $seo['h1'] = $seoH1;
        }

        // Agency-authored content for this compound PEPTIDES page
        // (Ashton split: Peptides and Compare pages now carry separate
        // copy). Reads products_custom_* fields; falls back to the
        // legacy shared columns until the agency fills in both sides.
        $compoundContent = [
            'h1'    => $category->products_custom_h1 ?: ($category->custom_h1 ?: null),
            'intro' => $category->products_custom_intro_html ?: ($category->custom_intro_html ?: null),
            'faqs'  => is_array($category->products_custom_faqs) && !empty($category->products_custom_faqs)
                ? array_values($category->products_custom_faqs)
                : (is_array($category->custom_faqs) ? array_values($category->custom_faqs) : []),
        ];

        if (!empty($category->products_custom_title)) {
            $seoTitle = $category->products_custom_title;
            $seo['title'] = $seoTitle;
            $seo['og_title'] = $seoTitle;
        }
        if (!empty($category->products_custom_meta_description)) {
            $seoDescription = $category->products_custom_meta_description;
            $seo['description'] = $seoDescription;
            $seo['og_description'] = $seoDescription;
        }

        if ($compoundContent['h1']) {
            $seo['h1'] = $compoundContent['h1'];
        }
        if (!empty($compoundContent['faqs'])) {
            $seo['schema'] = array_merge($seo['schema'] ?? [], [[
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => array_map(fn ($f) => [
                    '@type' => 'Question',
                    'name' => $f['q'] ?? '',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => $f['a'] ?? '',
                    ],
                ], $compoundContent['faqs']),
            ]]);
        }
        // uncategorized and stored slugs the /product/{slug} route cannot
        // treat as one segment stay out of the index. A slug containing
        // "/" never reaches this action. Titles and metas are unchanged.
        // Same predicate as the title template above, so the two cannot drift.
        if (! ProductListingSeo::usesVendorTemplate($category->slug)) {
            $seo['robots'] = 'noindex, follow';
        }
        
        // Store SEO data in session for Blade template access (server-rendered OG/Twitter tags)
        session(['page_seo_data' => $seo]);

        // Visible label uses the compound pseudonym map (Sep 14) so
        // the compound page shows "GLP1-S" instead of "Semaglutide"
        // for vendor-safe optics. The title above uses that display
        // name too, except the three GLP entries, which keep the raw
        // name in the title and meta.
        $displayName = \App\Support\CompoundDisplay::label($category->name);
        return Inertia::render('Frontend/ProductListing', [
            'category' => [
                'id' => $category->id,
                'name' => strtoupper($displayName),
                'slug' => $category->slug,
                'description' => $category->description,
            ],
            'productName' => strtoupper($displayName), // Keep for backward compatibility
            'slug' => $slug,
            'products' => $products,
            'filterOptions' => $filterOptions,
            'priceRange' => [
                'min' => $priceRange->min_price ?? 0,
                'max' => $priceRange->max_price ?? 1000,
            ],
            'filters' => $request->only(['use', 'type', 'location', 'verification', 'brand', 'cost_min', 'cost_max']),
            'sort' => $sortBy,
            'sortDir' => $sortDir,
            'search' => $request->get('search', ''),
            'catalogLinks' => CatalogCrossLinks::share(
                CatalogCrossLinks::forCategory($category, ['encyclopedia', 'compare', 'calculator'])
            ),
            'compoundContent' => $compoundContent,
            'seo' => $seo,
        ]);
    }

    public function byBrand(Request $request, $slug)
    {
        $brand = Brand::with(['approvedReviews.user'])->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $brandId = $brand->id;

        // Build query for all products of this brand. Filter out $0 rows —
        // those are broken scrapes (Peptiva has 11 like this today) and
        // they render as ghost cards on the brand page with no price/image.
        $query = Product::with([
                'brand' => fn ($q) => $q->forCard(),
                'brand.vendorSetting' => fn ($q) => $q->forCard(),
                'brand.vendorSetting.location:id,name',
                'category:id,name,slug',
            ])
            ->visible()
            ->where('brand_id', $brandId)
            ->where('status', 'active')
            ->where('price', '>', 0);

        // Apply search
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%");
                //   ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Apply filters
        if ($request->has('use') && $request->use) {
            $query->whereHas('puses', function ($q) use ($request) {
                $q->where('puses.id', $request->use);
            });
        }

        if ($request->has('type') && $request->type) {
            $query->whereHas('types', function ($q) use ($request) {
                $q->where('types.id', $request->type);
            });
        }

        if ($request->has('location') && $request->location) {
            $this->applyLocationFilter($query, $this->resolveLocationAliases($request->location));
        }

        if ($request->has('verification') && $request->verification !== '') {
            $query->where('verified', $request->verification === '1' || $request->verification === 'true');
        }

        if ($request->has('cost_min') && $request->cost_min) {
            $query->where('price', '>=', $request->cost_min);
        }

        if ($request->has('cost_max') && $request->cost_max) {
            $query->where('price', '<=', $request->cost_max);
        }

        if ($request->has('in_stock') && $request->in_stock === '1') {
            $query->where('availability', 'in_stock');
        }

        // min_purity is ignored for the same reason as the catalog index:
        // old brand URLs must not hide listings that no longer carry a purity.

        // Sort default is 'featured': the vendor page spec's order (Dec 7
        // 2026, 10.2, below), then popular (rating_count DESC), then higher
        // effective price DESC as the tiebreak. Colin Sep 7: 'we need to
        // focus on ways to sell the BEST products not cheapest, or we make
        // less money'. Cheapest-first is revenue-hostile on an affiliate
        // model — higher AOV means higher commission per outbound click.
        // Users can still opt into cheapest via ?sort=price&sort_dir=asc.
        // Allowlist: an unknown ?sort= value used to reach orderBy() raw
        // and 500 the page.
        $sortBy = (string) $request->get('sort', 'featured');
        if (!in_array($sortBy, ['featured', 'price', 'popular', 'reviews', 'rating'], true)) {
            $sortBy = 'featured';
        }
        $sortDir = in_array(strtolower($request->get('sort_dir', 'desc')), ['asc', 'desc'])
            ? strtolower($request->get('sort_dir', 'desc'))
            : 'desc';

        // This vendor's single vials from the cached price index (vendor
        // page spec, Advantage Collective, Dec 7 2026: sections 3, 4, 10.2).
        $rankSlice = PriceRanks::forBrand((int) $brandId);

        if ($sortBy === 'featured') {
            // Default order (spec 10.2): single vials that name their
            // compound first, the compound and size most listings share
            // first, then product id. Packs, kits, sprays, capsules, blends
            // and listings under a product code follow, single units ahead
            // of multi-unit ones (ComparePriceStats' signals, as LIKE so it
            // runs on MySQL and SQLite). Pinned picks (is_peptide_thumb) no
            // longer open this page. In the query, so every page of the
            // grid and the ItemList follow it.
            $leadIds = PriceTable::order($rankSlice, 'lead');
            if ($leadIds !== []) {
                $whens = '';
                foreach ($leadIds as $position => $leadId) {
                    $whens .= ' WHEN '.(int) $leadId.' THEN '.(int) $position;
                }
                $query->orderByRaw('CASE products.id'.$whens.' ELSE '.count($leadIds).' END');
            }
            $query->orderByRaw(
                      "CASE WHEN product_type = 'Kit'"
                      . " OR LOWER(name) LIKE '%kit%' OR LOWER(name) LIKE '%pack%'"
                      . " OR LOWER(name) LIKE '%vials%' OR LOWER(name) LIKE '%bundle%'"
                      . " OR LOWER(name) LIKE '%box%' OR LOWER(name) LIKE '%bulk%'"
                      . " OR name LIKE '%\u{00D7}%'"
                      . ' THEN 1 ELSE 0 END ASC'
                  )
                  ->orderByDesc('rating_count')
                  ->orderByRaw('COALESCE(discount_price, price) DESC');
        } elseif ($sortBy === 'price') {
            $query->orderByRaw('COALESCE(discount_price, price) ' . $sortDir);
        } elseif ($sortBy === 'popular') {
            $query->orderByDesc('rating_count');
        } elseif ($sortBy === 'reviews') {
            $query->orderBy('rating_count', $sortDir);
        } else {
            $query->orderBy('rating_average', $sortDir);
        }
        // Unique tiebreaker. A fresh import is mostly ties (same price, no
        // reviews), which came back in a different order per page query,
        // so paging repeated some listings and never showed others
        // (Capital Precision Labs, 241 listings, 24 Nov 2026).
        $query->orderBy('products.id');

        // Paginate — vendor pages now use a 12-item grid so each product
        // image gets room to breathe. Users can opt into larger pages via
        // ?per_page=N up to a sane cap.
        $perPage = (int) $request->get('per_page', 12);
        if ($perPage < 1 || $perPage > 1000) {
            $perPage = 12;
        }
        // Lean card rows (what ProductSimpleCard renders, plus $/mg). The
        // full model shipped descriptions, scrape metadata and relations
        // the page never read. product_url is dropped: cards link to our
        // listing page, and outbound clicks go through /go/{id}.
        $products = $query->paginate($perPage)
            ->withQueryString()
            ->through(function ($p) {
                $row = ProductRowCurrency::cardRow($p);
                unset($row['product_url']);

                return $row;
            });

        // Get filter options for this brand
        $baseQuery = Product::visible()
            ->where('status', 'active')
            ->where('brand_id', $brandId);

        $filterOptions = [
            'uses' => Puse::whereHas('products', function ($q) use ($brandId) {
                $q->visible()
                  ->where('status', 'active')
                  ->where('brand_id', $brandId);
            })->get(['id', 'name']),
            'types' => Type::whereHas('products', function ($q) use ($brandId) {
                $q->visible()
                  ->where('status', 'active')
                  ->where('brand_id', $brandId);
            })->get(['id', 'name']),
            'brands' => Brand::where('id', $brandId)->get(['id', 'name']),
            // Provide all locations from the locations table so the filter always shows full list
            'locations' => Location::orderBy('name')->get(['id', 'name']),
        ];

        // Get price range
        $priceRange = $baseQuery->selectRaw('MIN(price) as min_price, MAX(price) as max_price')->first();

        // Get brand details with vendor settings (approved reviews came with
        // the brand). The vendor page sections also read the code's boost
        // state, the price-check dates, the city or state and the new
        // vendor facts; none of the setting is sent to the page as a model.
        $vendorPageColumns = array_values(array_diff(array_merge(
            VendorCoupon::COLUMNS,
            ['feed_last_synced_at'],
            PriceCheck::ready() ? ['prices_confirmed_at'] : [],
            VendorSubmissions::ready() ? ['city', 'region'] : [],
            VendorPageFields::settingColumns(),
        ), VendorSetting::PUBLIC_COLUMNS));
        $brand->load([
            'vendorSetting' => fn ($q) => $q->forPublic()->addSelect($vendorPageColumns)->with('location'),
        ]);
        
        // Get initials for logo
        $words = explode(' ', $brand->name);
        $initials = count($words) >= 2 
            ? strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1))
            : strtoupper(substr($brand->name, 0, 2));

        // Get location - prefer vendor setting location if set; otherwise derive from products
        $location = null;
        if ($brand->vendorSetting && $brand->vendorSetting->location) {
            $location = $brand->vendorSetting->location;
        } else {
            $locationId = Product::visible()
                ->where('status', 'active')
                ->where('brand_id', $brand->id)
                ->whereNotNull('location_id')
                ->selectRaw('location_id, COUNT(*) as count')
                ->groupBy('location_id')
                ->orderByDesc('count')
                ->first()
                ?->location_id;
            
            if (!$locationId) {
                $locationId = Product::visible()
                    ->where('status', 'active')
                    ->where('brand_id', $brand->id)
                    ->whereNotNull('location_id')
                    ->value('location_id');
            }
            
            $location = $locationId ? Location::find($locationId) : null;
        }

        // Calculate grading averages from reviews if available
        $approvedReviews = $brand->approvedReviews;
        $shippingTime = $approvedReviews->whereNotNull('shipping_time')->avg('shipping_time') ?? 0;
        $customerService = $approvedReviews->whereNotNull('customer_service')->avg('customer_service') ?? 0;
        $quality = $approvedReviews->whereNotNull('quality')->avg('quality') ?? 0;
        $cost = $approvedReviews->whereNotNull('cost')->avg('cost') ?? 0;
        $packaging = $approvedReviews->whereNotNull('packaging')->avg('packaging') ?? 0;

        // Map reviews with all fields including review comment
        $verifiedMap = \App\Models\VendorReview::computeVerifiedMap($approvedReviews);
        $mappedReviews = $approvedReviews->map(function ($review) use ($verifiedMap) {
            return [
                'id' => $review->id,
                'rating' => $review->rating,
                'review' => $review->review ?? '', // Ensure review field is included
                'user_name' => $review->user ? $review->user->name : $review->user_name,
                'user_id' => $review->user_id,
                'created_at' => $review->created_at->format('Y-m-d'),
                'shipping_time' => $review->shipping_time,
                'customer_service' => $review->customer_service,
                'quality' => $review->quality,
                'cost' => $review->cost,
                'packaging' => $review->packaging,
                'verified' => $verifiedMap[$review->id] ?? false,
            ];
        });

        // Vendor page sections (Advantage Collective spec, Dec 7 2026).
        // Every rating on the page goes through RatingSources: a source
        // that does not count shows nowhere.
        $pageSetting = $brand->vendorSetting;
        $ratingSources = RatingSources::counting($pageSetting, $approvedReviews);
        $ownRating = null;
        foreach ($ratingSources as $source) {
            if ($source['key'] === RatingSources::OWN) {
                $ownRating = $source;
            }
        }
        $countingOutside = array_values(array_filter(array_map(
            fn ($source) => $source['external'] ? $source['key'] : null,
            $ratingSources
        )));
        $pageCoupon = VendorCoupon::active($pageSetting);
        $pageCurrency = Currency::forVendor((string) $brand->slug, $pageSetting?->location?->name);
        $pricesChecked = PriceCheck::latest(PriceCheck::importedAt((int) $brand->id), $pageSetting)['checked'];
        $pricesCheckedLabel = $pricesChecked ? 'Prices checked '.VendorPageData::date($pricesChecked) : null;
        // Every listing the grid can show, whatever the filters.
        $listingCount = $request->hasAny(['search', 'use', 'type', 'location', 'verification', 'cost_min', 'cost_max', 'in_stock'])
            ? Product::visible()->where('brand_id', $brand->id)->where('status', 'active')->where('price', '>', 0)->count()
            : (int) $products->total();
        $shipsTo = $pageSetting ? $pageSetting->shipsToLocations()->pluck('name')->values()->all() : [];
        $shipsAbroad = VendorPageData::shipsAbroad($shipsTo, $location?->name);
        $priceTable = PriceTable::build($brand, $rankSlice, $pageCoupon, $pageCurrency, $pricesCheckedLabel, $listingCount);
        $similarVendors = SimilarVendors::build($brand, $pageSetting, $pageSetting?->location?->name, $listingCount, $rankSlice, $pageCoupon);

        // Get discount code: check for active deal first, then vendorSetting coupon_code, then default to PMAP
        $discountCode = 'PMAP';
        if (Schema::hasTable('deals')) {
            $activeDeal = Deal::where('brand_id', $brand->id)
                ->where('active', true)
                ->where(function ($query) {
                    $query->whereNull('expiry_date')
                        ->orWhere('expiry_date', '>=', now());
                })
                ->where(function ($query) {
                    $query->whereNull('usage_limit')
                        ->orWhereRaw('used_count < usage_limit');
                })
                ->first();
            
            if ($activeDeal) {
                $discountCode = $activeDeal->code;
            } elseif ($brand->vendorSetting && $brand->vendorSetting->coupon_code) {
                $discountCode = $brand->vendorSetting->coupon_code;
            }
        } elseif ($brand->vendorSetting && $brand->vendorSetting->coupon_code) {
            $discountCode = $brand->vendorSetting->coupon_code;
        }

        // Generate SEO data for brand products
        // Priority: Use stored SEO data from database, fallback to auto-generated from vendor fields
        $siteName = Setting::where('key', 'site_name')->value('value') ?? 'PeptideMap';
        $brandUrl = url("/brand/{$slug}");
        $brandImage = $this->getBrandLogoUrl($brand);
        
        // Check if stored SEO data exists in vendorSetting
        $vendorSetting = $brand->vendorSetting;
        $hasStoredSeo = $vendorSetting && (!empty($vendorSetting->seo_page_title) || !empty($vendorSetting->seo_description));

        // Search-intent-optimized default. Beats the previous "we are a
        // family-owned company…" truncation which had zero query match.
        // Uses real counts so the description carries specificity Google
        // rewards, plus the "coupon codes" trigger that competitors miss.
        $brandProductCount = \App\Models\Product::visible()->where('brand_id', $brand->id)->count();
        $otherVendorCount = \App\Models\Brand::where('is_active', true)
            ->where('id', '!=', $brand->id)
            ->whereHas('vendorSetting', fn ($q) => $q->where('approval_status', 'approved'))
            ->count();
        $couponClause = ($vendorSetting && !empty($vendorSetting->coupon_code))
            ? "Coupon code {$vendorSetting->coupon_code}, "
            : '';
        $defaultBrandDescription = "{$couponClause}real customer reviews, and live prices for {$brandProductCount} peptides from {$brand->name}. Compare against {$otherVendorCount} other listed vendors on Peptidemap.";

        if ($hasStoredSeo) {
            // Stored brand titles and metas are Colin's copy. They are
            // not run through the vendor promo filter.
            $seoTitle = $vendorSetting->seo_page_title ?: ($brand->name . ': Coupon Codes, Reviews & Prices - ' . $siteName);
            $seoDescription = $vendorSetting->seo_description ?: $defaultBrandDescription;
            $seoOgTitle = $vendorSetting->seo_og_title ?: $seoTitle;
            $seoOgDescription = $vendorSetting->seo_og_description ?: $seoDescription;
            // updated_at plus the copy revision so social platforms refetch when the card changes.
            $ogV = (($brand->updated_at?->timestamp) ?: ($vendorSetting->updated_at?->timestamp ?? 0)).'-'.\App\Support\OgImageRevision::COPY;
            $seoOgImage = $vendorSetting->seo_og_image
                ? \App\Support\OgImageUrl::fold(str_starts_with($vendorSetting->seo_og_image, 'http') ? $vendorSetting->seo_og_image : url($vendorSetting->seo_og_image))
                : \App\Support\OgImageUrl::brand((string) $brand->slug, (string) $ogV);
        } else {
            $seoTitle = $brand->name . ': Coupon Codes, Reviews & Prices - ' . $siteName;
            $seoDescription = $defaultBrandDescription;
            $seoOgTitle = $seoTitle;
            $seoOgDescription = $seoDescription;
            $ogV = (($brand->updated_at?->timestamp) ?: ($vendorSetting->updated_at?->timestamp ?? 0)).'-'.\App\Support\OgImageRevision::COPY;
            $seoOgImage = \App\Support\OgImageUrl::brand((string) $brand->slug, (string) $ogV);
        }
        
        // ItemList JSON-LD for this brand's products (rendered by app.blade.php)
        $itemListSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => "Products from {$brand->name}",
            'numberOfItems' => $products->total(),
            // After ProductRowCurrency::tag() runs via ->through(), items
            // are arrays, not Product models — access with [] not ->.
            'itemListElement' => collect($products->items())->take(20)->values()->map(fn ($p, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'url' => url("/product/{$brand->slug}/{$p['slug']}/{$p['id']}"),
                'name' => $p['display_name'] ?? $p['name'] ?? '',
            ])->all(),
        ];

        // BreadcrumbList — SERP-visible trail (Home › Brands › Brand name).
        $breadcrumbSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Brands', 'item' => url('/brands')],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $brand->name, 'item' => $brandUrl],
            ],
        ];

        // --- Vendor-page SEO uplift (Sep 6 2026) -------------------------
        // GSC data + Colin: 'we need to get all our vendors more views'.
        // Same schema push we did for /compare/{compound} applied to every
        // /brand/{slug} page: AggregateRating stars in SERP + FAQPage rich
        // Q&A block. Lifts branded-search CTR ('{vendor} reviews',
        // '{vendor} coupon', 'is {vendor} legit') across all 40 vendors.

        // AggregateRating only from Peptidemap's own approved reviews, which
        // this page lists in full (vendor page spec, Dec 7 2026, section 5).
        // Outside platforms' figures are never marked up as ratings.
        $vs = $brand->vendorSetting;

        $organizationSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            '@id' => $brandUrl . '#org',
            'name' => $brand->name,
            'url' => $brandUrl,
            'logo' => $vs?->logo ? asset('storage/' . $vs->logo) : null,
            'description' => $vs?->description ? mb_substr((string) ProductPageSeo::schemaDescription($vs->description, (string) $brand->name), 0, 300) : null,
        ];
        if ($ownRating !== null) {
            $organizationSchema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => VendorPageData::rating((float) $ownRating['rating']),
                'reviewCount' => (int) $ownRating['count'],
                'bestRating' => 5,
                'worstRating' => 1,
            ];
        }
        // Drop nulls to keep the JSON tight.
        $organizationSchema = array_filter($organizationSchema, fn ($v) => $v !== null);

        // FAQPage — dynamic answers pulled from real vendor state so the
        // SERP snippet doubles as social proof. Only rendered when there's
        // enough data to give truthful answers.
        $couponPct = $vs?->coupon_discount_percent ? (float) $vs->coupon_discount_percent : null;
        $couponCode = $vs?->coupon_code ?: 'PMAP';
        $shipsCount = count($shipsTo);
        $productCount = $listingCount;
        $mainEntity = [];

        if ($productCount > 0) {
            if ($couponPct > 0) {
                $mainEntity[] = [
                    '@type' => 'Question',
                    'name' => "Does {$brand->name} have a coupon code?",
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => "{$brand->name} supplied code {$couponCode} to Peptidemap. Confirm the discount at checkout. Catalog data only: RUO, and Peptidemap sells nothing.",
                    ],
                ];
            }

            if ($shipsCount > 0) {
                $shipsNames = array_slice($shipsTo, 0, 5);
                $shipsListText = count($shipsNames) > 3
                    ? implode(', ', array_slice($shipsNames, 0, 3)) . ", and " . ($shipsCount - 3) . " other" . (($shipsCount - 3) === 1 ? '' : 's')
                    : implode(', ', $shipsNames);
                $mainEntity[] = [
                    '@type' => 'Question',
                    'name' => "Where does {$brand->name} ship?",
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => "{$brand->name} ships to " . ($shipsCount === 1 ? $shipsListText : "{$shipsCount} countries including {$shipsListText}") . ".",
                    ],
                ];
            }

            $mainEntity[] = [
                '@type' => 'Question',
                'name' => "How many products does {$brand->name} sell?",
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => "{$productCount} distinct research-peptide products are currently listed on {$brand->name}'s Peptidemap storefront, updated from their live catalog daily.",
                ],
            ];

            // Only from outside sources that count (rule 3), so the answer
            // never quotes a figure the page does not show.
            $outsideRating = RatingSources::externalAggregate($vs);
            if ($outsideRating !== null && $outsideRating['count'] >= 5) {
                $mainEntity[] = [
                    '@type' => 'Question',
                    'name' => "Is {$brand->name} reputable?",
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => "{$brand->name} holds a " . number_format($outsideRating['rating'], 2) . "/5 average across " . number_format($outsideRating['count']) . " customer reviews imported from third-party review platforms. All listings are for research use only.",
                    ],
                ];
            }
        }

        // Agency copy for this page (Jake, Nov 17 2026): H1, main copy and
        // FAQs. Agency FAQs replace the automatic ones. Either way the page
        // shows the same list it sends as FAQPage JSON-LD; the automatic
        // ones used to be JSON-LD only, with nothing visible.
        $copy = PageContent::forPage(PageContent::BRAND, $brand->id);
        // Plain text, as the page prints it; a pair missing either half is
        // dropped. No FAQs left, no section and no FAQPage.
        $faqPairs = $copy ? VendorPageHtml::faqs($copy->faqPairs()) : [];
        if ($faqPairs === []) {
            $defaults = [];
            foreach ($mainEntity as $entity) {
                $defaults[] = ['question' => $entity['name'], 'answer' => $entity['acceptedAnswer']['text']];
            }
            $faqPairs = VendorPageHtml::faqs($defaults);
        }
        $faqSchema = FaqPage::schema($faqPairs, $brandUrl . '#faq');
        // Agency intro (under the H1) and page copy, cleaned to the vendor
        // page's own allowlist on save and again here.
        $introHtml = VendorPageHtml::clean($copy?->intro_html);
        $bodyHtml = VendorPageHtml::clean($copy?->body_html);

        // Build SEO array (same format as other pages)
        $seo = [
            'key' => 'brand',
            'title' => $seoTitle,
            'description' => $seoDescription,
            'og_title' => $seoOgTitle,
            'og_description' => $seoOgDescription,
            'og_image' => $seoOgImage,
            // Backward-compatible field used by some pages
            'image' => $seoOgImage,
            'url' => $brandUrl,
            'canonical' => $brandUrl,
            'schema' => array_values(array_filter([$organizationSchema, $itemListSchema, $breadcrumbSchema, $faqSchema])),
        ];
        if ($copy?->h1) {
            // Server-rendered heading matches the agency H1.
            $seo['h1'] = $copy->h1;
        }

        // Store SEO data in session for Blade template access (server-rendered OG/Twitter tags)
        session(['page_seo_data' => $seo]);

        return Inertia::render('Frontend/BrandProducts', [
            'brand' => [
                'id' => $brand->id,
                'slug' => $brand->slug,
                'name' => $brand->name,
                'initials' => $initials,
                'rating' => (float) ($brand->rating_average ?? 0),
                'reviews' => (int) ($brand->rating_count ?? 0),
                // Colin 10/21 SEO push — fall back through the dedup
                // chain so every /brand/{slug} has a unique body
                // description instead of the "Premium quality peptides
                // for research purposes." boilerplate that was shared
                // across ~40 vendors with no manual description.
                'description' => $brand->vendorSetting->description
                    ?: $brand->vendorSetting->generated_description
                    ?: 'Research peptide supplier listed on Peptidemap.',
                'shop_url' => $brand->vendorSetting->shop_url ?? null,
                'contact_email' => $brand->vendorSetting->contact_email ?? null,
                'phone_number' => $brand->vendorSetting->phone_number ?? null,
                'logo' => $brand->vendorSetting?->publicLogoUrl(),
                'banner' => $brand->vendorSetting && $brand->vendorSetting->banner ? asset('storage/' . $brand->vendorSetting->banner) : null,
                'banner_image_url' => $brand->vendorSetting->banner_image_url ?? null,
                'location' => $location ? $location->name : null,
                // Countries the vendor ships to. Separate from `location`
                // (their HQ). Frontend renders these as a chip row.
                'ships_to' => $shipsTo,
                'is_partner' => $brand->vendorSetting && $brand->vendorSetting->is_partner ? true : false,
                'founded_year' => $brand->vendorSetting && $brand->vendorSetting->founded_year ? $brand->vendorSetting->founded_year : null,
                'tagline' => $brand->vendorSetting->tagline ?? null,
                // Hours; the structured USPs are set once, below.
                'business_hours_json' => $brand->vendorSetting->business_hours_json ?? null,
                // Review platform URLs and the stored outside ratings are no
                // longer sent: every rating on this page comes from
                // RatingSources (vendor page spec, Dec 7 2026, rule 3), and
                // the page does not link out to review platforms.
                // True when the logged-in user owns this brand OR is an
                // admin — unlocks inline-edit affordances on the storefront.
                // Admins get the same affordances so Julia can fix things
                // in-place from the live page. Save endpoint enforces the
                // same rule server-side.
                'is_owner' => auth()->check() && (
                    auth()->id() === $brand->user_id
                    || (bool) (auth()->user()->is_admin ?? false)
                ),
                // Per-vendor Why-Choose bullets the agency writes. Shown only
                // when filled in; there is no generic default list.
                'why_choose_bullets' => $brand->vendorSetting->why_choose_bullets ?? null,
                // Agency H1, intro and main copy (cleaned HTML) and the FAQ
                // list the page shows (agency or automatic, same as the
                // JSON-LD).
                'h1' => $copy?->h1,
                'intro_html' => $introHtml,
                'body_html' => $bodyHtml,
                'faqs' => $faqPairs,
                // Verified badges — only APPROVED certification claims
                // show as trust signals on storefront + vendor cards.
                // See docs/vendor-certifications.md for the workflow.
                'verified_badges' => \App\Models\VendorCertificationClaim::where('brand_id', $brand->id)
                    ->where('status', 'approved')
                    ->get(['type'])
                    ->map(fn($c) => ['type' => $c->type, 'label' => $c->label()])
                    ->values(),
                // Fields already on vendor_settings that we needed to
                // expose for inline editing on /brand/{slug}.
                'phone_number' => $brand->vendorSetting->phone_number ?? null,
                'coupon_code' => $brand->vendorSetting->coupon_code ?? null,
                'payment_methods' => is_array($brand->vendorSetting->payment_methods ?? null)
                    ? $brand->vendorSetting->payment_methods
                    : [],
                // Structured USPs (preset keys) for the Why Choose panel.
                // "Ships internationally" comes from the ships-to list, not
                // from the stored pick (spec 10.1).
                'usps' => VendorPageData::usps($brand->vendorSetting->usps ?? null, $shipsAbroad),
                // Vendor-declared certifications only. Empty array hides the
                // panel — never fall back to a default list (IDUN flagged that
                // as an unearned FDA/ISO claim in Aug 2026).
                'certifications' => (function () use ($brand) {
                    $raw = $brand->vendorSetting->certifications ?? null;
                    if (is_array($raw)) return array_values(array_filter($raw));
                    if (is_string($raw) && trim($raw)) {
                        $decoded = json_decode($raw, true);
                        if (is_array($decoded)) return array_values(array_filter($decoded));
                    }
                    return [];
                })(),
                'shipping_info' => $brand->vendorSetting && $brand->vendorSetting->shipping_info ? $brand->vendorSetting->shipping_info : null,
                'manufacturing_notes' => $brand->vendorSetting?->manufacturing_notes,
                'independent_testing_notes' => $brand->vendorSetting?->independent_testing_notes,
                // Stackable marketing promos (PMAP #3). Live rows only.
                'live_promotions' => $brand->livePromotions()
                    ->with('category:id,name,slug')
                    ->get()
                    ->map(fn ($p) => [
                        'id' => $p->id,
                        'promo_type' => $p->promo_type,
                        'title' => $p->title,
                        'description' => $p->description,
                        'percent' => $p->percent !== null ? (float) $p->percent : null,
                        'code' => $p->code,
                        'terms' => $p->terms,
                        'category_name' => $p->category?->name,
                        'category_slug' => $p->category?->slug,
                        'stacks_with_affiliate' => (bool) $p->stacks_with_affiliate,
                        'ends_at' => $p->ends_at?->toIso8601String(),
                    ])
                    ->values(),
                'return_policy' => $brand->vendorSetting && $brand->vendorSetting->return_policy ? $brand->vendorSetting->return_policy : null,
                'payment_methods' => $brand->vendorSetting && $brand->vendorSetting->payment_methods ? $brand->vendorSetting->payment_methods : [],
                'discount_code' => $discountCode,
                // /coupon/{slug} 404s without a stored coupon_code, so the
                // vendor page only links there when the page exists.
                'has_coupon_page' => !empty($brand->vendorSetting?->coupon_code),
                'affiliate_visit_url' => $this->buildAffiliateVisitUrl($brand),
                'shipping_time' => round($shippingTime, 1),
                'customer_service' => round($customerService, 1),
                'quality' => round($quality, 1),
                'cost' => round($cost, 1),
                'packaging' => round($packaging, 1),
            ],
            'reviews' => $mappedReviews,
            // External reviews (Trustpilot, etc.) seeded via
            // `php artisan reviews:import-trustpilot`. Displayed under the
            // native reviews section with the source named. Only from
            // outside sources that count on this page (rule 3), so a
            // source the page does not show never shows through its
            // reviews either.
            'externalReviews' => $countingOutside === [] ? [] : \App\Models\ExternalReview::where('brand_id', $brand->id)
                ->whereIn('source', $countingOutside)
                ->orderByDesc('published_at')
                ->limit(30)
                ->get(['id', 'source', 'author', 'author_location', 'rating', 'title', 'body', 'source_url', 'published_at'])
                ->map(fn ($r) => [
                    'id' => $r->id,
                    'source' => $r->source,
                    'author' => $r->author,
                    'author_location' => $r->author_location,
                    'rating' => $r->rating,
                    'title' => $r->title,
                    'body' => $r->body,
                    'source_url' => $r->source_url,
                    'published_at' => $r->published_at?->format('M j, Y'),
                ]),
            // The vendor page sections (Advantage Collective spec, Dec 7
            // 2026). A section with no data is null and does not render.
            'vendorPage' => [
                'trust' => VendorPageData::trustLine($brand, $pageSetting, $location?->name, $ratingSources, $pricesChecked),
                'price_table' => $priceTable,
                'listing_count' => $listingCount,
                'similar' => $similarVendors,
                'reputation' => VendorPageData::reputation($pageSetting, $ratingSources),
                // The sidebar rating: Peptidemap's own reviews, when they count.
                'own_rating' => $ownRating === null ? null : [
                    'rating' => VendorPageData::rating((float) $ownRating['rating']),
                    'reviews' => VendorPageData::reviews((int) $ownRating['count']),
                ],
                'company' => VendorPageData::company(),
            ],
            'products' => $products,
            'filterOptions' => $filterOptions,
            'priceRange' => [
                'min' => $priceRange->min_price ?? 0,
                'max' => $priceRange->max_price ?? 1000,
            ],
            'filters' => $request->only(['use', 'type', 'location', 'verification', 'cost_min', 'cost_max']),
            'sort' => $sortBy,
            'sortDir' => $sortDir,
            'search' => $request->get('search', ''),
            'seo' => $seo,
        ]);
    }

    /**
     * Get brand logo URL if file exists in storage
     */
    private function getBrandLogoUrl($brand)
    {
        if ($brand->vendorSetting && $brand->vendorSetting->logo) {
            // Check if the file actually exists in storage
            if (Storage::disk('public')->exists($brand->vendorSetting->logo)) {
                return asset('storage/' . $brand->vendorSetting->logo);
            }
        }
        return null;
    }

    /**
     * Build an affiliate-tagged URL for the brand-level 'Visit website'
     * button. This is the vendor root, not a product hop — /go/{id}
     * resolves the product deep link separately.
     *   1. vendor_settings.referral_url (affiliate entry link)
     *   2. brands.affiliate_url_template applied to shop_url
     *   3. raw shop_url
     */
    protected function buildAffiliateVisitUrl($brand): ?string
    {
        $referral = $brand->vendorSetting->referral_url ?? null;
        if (!empty($referral)) {
            return $referral;
        }

        $shopUrl = $brand->vendorSetting->shop_url ?? null;
        if (!$shopUrl) return null;

        $template = $brand->affiliate_url_template;
        if (empty($template)) return $shopUrl;

        return strtr($template, [
            '{product_url}' => $shopUrl,
            '{slug}' => $brand->slug ?? '',
            '{id}' => (string) $brand->id,
            '{affiliate_tag}' => (string) ($brand->affiliate_tag ?? ''),
        ]);
    }
}
