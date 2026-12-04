<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use App\Models\Brand;
use App\Models\VendorReview;
use App\Models\Product;
use App\Models\VendorSetting;
use App\Models\ProductClick;
use App\Models\PageView;
use App\Models\Location;
use App\Helpers\ImageHelper;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->first();

        $productsQuery = $brand
            ? Product::query()->where('brand_id', $brand->id)
            : Product::query()->whereRaw('1 = 0');

        $approvedReviewsQuery = $brand
            ? VendorReview::query()->where('brand_id', $brand->id)
            : VendorReview::query()->whereRaw('1 = 0');

        $approvedReviewsQuery->where('status', 'approved');

        $flaggedReviewsQuery = $brand
            ? VendorReview::query()->where('brand_id', $brand->id)->where('flagged', true)
            : VendorReview::query()->whereRaw('1 = 0');

        // Last-30-day vs previous-30-day summary (deltas the vendor cares about).
        // If we don't have a brand for this user yet, everything is 0 — safe.
        $now = now();
        $since30 = $now->copy()->subDays(30);
        $since60 = $now->copy()->subDays(60);
        $brandId = $brand?->id;

        $countPageViews = fn ($from, $to = null) => $brandId
            ? PageView::humans()->where('brand_id', $brandId)
                ->where('created_at', '>=', $from)
                ->when($to, fn ($q) => $q->where('created_at', '<', $to))
                ->count()
            : 0;
        $countClicks = fn ($from, $to = null) => $brandId
            ? ProductClick::humans()->where('brand_id', $brandId)
                ->where('created_at', '>=', $from)
                ->when($to, fn ($q) => $q->where('created_at', '<', $to))
                ->count()
            : 0;
        $countReviews = fn ($from, $to = null) => $brandId
            ? VendorReview::where('brand_id', $brandId)
                ->where('created_at', '>=', $from)
                ->when($to, fn ($q) => $q->where('created_at', '<', $to))
                ->count()
            : 0;

        $views30 = $countPageViews($since30);
        $viewsPrev = $countPageViews($since60, $since30);
        $clicks30 = $countClicks($since30);
        $clicksPrev = $countClicks($since60, $since30);
        $reviews30 = $countReviews($since30);
        $reviewsPrev = $countReviews($since60, $since30);

        // % change vs previous 30-day window. Null when previous period is zero
        // (division-by-zero would give a misleading "+∞" spike).
        $pct = function ($current, $previous) {
            if ($previous === 0) return null;
            return round((($current - $previous) / $previous) * 100);
        };

        $stats = [
            'totalProducts' => (clone $productsQuery)->count(),
            'activeProducts' => (clone $productsQuery)
                ->when(Schema::hasColumn('products', 'hidden'), fn ($query) => $query->where('hidden', false))
                ->count(),
            'totalViews' => 0,
            'totalReviews' => (clone $approvedReviewsQuery)->count(),
            'averageRating' => number_format((clone $approvedReviewsQuery)->avg('rating') ?? 0, 1),
            'flaggedReviews' => (clone $flaggedReviewsQuery)->count(),

            // Last 30 days summary
            'views30' => $views30,
            'viewsChange' => $pct($views30, $viewsPrev),
            'clicks30' => $clicks30,
            'clicksChange' => $pct($clicks30, $clicksPrev),
            'reviews30' => $reviews30,
            'reviewsChange' => $pct($reviews30, $reviewsPrev),
            'clickRate30' => $views30 > 0 ? round(($clicks30 / $views30) * 100, 1) : null,
        ];

        $recentProducts = (clone $productsQuery)
            ->latest()
            ->take(5)
            ->get()
            ->map(function ($product) {
                $salePrice = $product->discount_price && $product->discount_price < $product->price
                    ? $product->discount_price
                    : $product->price;

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'image_url' => $product->image_url,
                    'product_url' => $product->product_url,
                    'price' => $salePrice,
                    'original_price' => $product->discount_price && $product->discount_price < $product->price
                        ? $product->price
                        : null,
                    'status' => $product->status,
                    'hidden' => (bool) ($product->hidden ?? false),
                    'rating_average' => $product->rating_average,
                    'rating_count' => $product->rating_count,
                ];
            });

        return Inertia::render('Vendor/Dashboard', [
            'stats' => $stats,
            'recentProducts' => $recentProducts,
        ]);
    }

    public function storefrontAnalytics()
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->first();

        $stats = [
            'totalClicks' => 0,
            'clicks30d' => 0,
            'clicks7d' => 0,
            'uniqueVisitors30d' => 0,
        ];
        $topProducts = [];
        $clicksByDay = [];

        if ($brand) {
            $baseClicks = ProductClick::humans()->where('brand_id', $brand->id);

            $stats['totalClicks'] = (clone $baseClicks)->count();
            $stats['clicks30d'] = (clone $baseClicks)->where('created_at', '>=', now()->subDays(30))->count();
            $stats['clicks7d'] = (clone $baseClicks)->where('created_at', '>=', now()->subDays(7))->count();
            $stats['uniqueVisitors30d'] = (clone $baseClicks)
                ->where('created_at', '>=', now()->subDays(30))
                ->distinct('ip_hash')
                ->count('ip_hash');

            // Top 5 products by clicks in the last 30 days
            $topProducts = ProductClick::humans()
                ->where('brand_id', $brand->id)
                ->where('created_at', '>=', now()->subDays(30))
                ->selectRaw('product_id, COUNT(*) as click_count')
                ->groupBy('product_id')
                ->orderByDesc('click_count')
                ->take(5)
                ->with('product:id,name')
                ->get()
                ->map(fn ($row) => [
                    'id' => $row->product_id,
                    'name' => $row->product?->name ?? 'Unknown product',
                    'clicks' => (int) $row->click_count,
                ])
                ->values();

            // Daily click counts for a 30-day sparkline
            $clicksByDay = ProductClick::humans()
                ->where('brand_id', $brand->id)
                ->where('created_at', '>=', now()->subDays(30))
                ->selectRaw('DATE(created_at) as day, COUNT(*) as click_count')
                ->groupBy('day')
                ->orderBy('day')
                ->get()
                ->map(fn ($row) => [
                    'day' => (string) $row->day,
                    'clicks' => (int) $row->click_count,
                ])
                ->values();
        }

        return Inertia::render('Vendor/StorefrontAnalytics', [
            'stats' => $stats,
            'topProducts' => $topProducts,
            'clicksByDay' => $clicksByDay,
        ]);
    }

    public function advertisementAnalytics()
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->first();

        // Until paid advertisement/impression tracking exists, we surface click metrics
        // for featured products so the vendor has something real to look at.
        $stats = [
            'totalClicks' => 0,
            'clicks30d' => 0,
            'featuredProductClicks30d' => 0,
        ];
        $activeAds = [];

        if ($brand) {
            $baseClicks = ProductClick::humans()->where('brand_id', $brand->id);
            $stats['totalClicks'] = (clone $baseClicks)->count();
            $stats['clicks30d'] = (clone $baseClicks)->where('created_at', '>=', now()->subDays(30))->count();

            $featuredProductIds = $brand->products()->where('featured', true)->pluck('id');
            $stats['featuredProductClicks30d'] = ProductClick::humans()
                ->whereIn('product_id', $featuredProductIds)
                ->where('created_at', '>=', now()->subDays(30))
                ->count();
        }

        return Inertia::render('Vendor/AdvertisementAnalytics', [
            'stats' => $stats,
            'activeAds' => $activeAds,
        ]);
    }

    public function reviews()
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->first();
        
        if (!$brand) {
            return Inertia::render('Vendor/Reviews', [
                'stats' => [
                    'totalReviews' => 0,
                    'averageRating' => '0.0',
                    'pendingReviews' => 0,
                    'respondedReviews' => 0,
                ],
                'reviews' => [],
            ]);
        }
        
        // Approved reviews (for rating/response stats)
        $approvedReviewsQuery = VendorReview::where('brand_id', $brand->id)
            ->where('status', 'approved');

        // Pending reviews (approval pending from admin)
        $pendingReviewsQuery = VendorReview::where('brand_id', $brand->id)
            ->where('status', 'pending');

        $totalApprovedReviews = (clone $approvedReviewsQuery)->count();
        $averageRating = number_format((clone $approvedReviewsQuery)->avg('rating') ?? 0, 1);
        $respondedReviews = (clone $approvedReviewsQuery)
            ->whereNotNull('vendor_replied_at')
            ->count();

        $stats = [
            'totalReviews' => $totalApprovedReviews,
            'averageRating' => $averageRating,
            'pendingReviews' => (clone $pendingReviewsQuery)->count(),
            'respondedReviews' => $respondedReviews,
        ];

        // Get recent reviews for the list (all statuses for vendor triage)
        // Note: `vendor_reviews` currently has no `product_id` column, so we cannot eager-load a `product` relationship here.
        $recentReviews = VendorReview::where('brand_id', $brand->id)
            ->latest()
            ->take(50)
            ->get();
        $verifiedMap = VendorReview::computeVerifiedMap($recentReviews);

        $reviews = $recentReviews
            ->map(function ($review) use ($verifiedMap) {
                return [
                    'id' => $review->id,
                    'user_name' => $review->user_name,
                    'user_email' => $review->user_email,
                    'rating' => $review->rating,
                    'review' => $review->review,
                    'status' => $review->status,
                    'verified' => $verifiedMap[$review->id] ?? false,
                    'created_at' => $review->created_at,
                    'vendor_reply' => $review->vendor_reply,
                    'vendor_replied_at' => $review->vendor_replied_at,
                    'flagged' => $review->flagged ?? false,
                    'flag_reason' => $review->flag_reason,
                    'flag_reviewed_by' => $review->flag_reviewed_by,
                    'flag_reviewed_at' => $review->flag_reviewed_at,
                    'flag_resolution' => $review->flag_resolution,
                    'flag_resolution_note' => $review->flag_resolution_note,
                    'shipping_time' => $review->shipping_time,
                    'customer_service' => $review->customer_service,
                    'quality' => $review->quality,
                    'cost' => $review->cost,
                    'packaging' => $review->packaging,
                ];
            });
        
        return Inertia::render('Vendor/Reviews', [
            'stats' => $stats,
            'reviews' => $reviews,
        ]);
    }

    public function products(Request $request)
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->first();

        if (!$brand) {
            return Inertia::render('Vendor/Products', [
                'stats' => [
                    'totalProducts' => 0,
                    'activeProducts' => 0,
                    'hiddenProducts' => 0,
                    'averageRating' => '0.0',
                ],
                'products' => [
                    'data' => [],
                    'links' => [],
                    'meta' => [],
                ],
                'filters' => [
                    'q' => '',
                    'visibility' => 'all',
                    'status' => 'all',
                    'sort' => 'newest',
                ],
            ]);
        }

        $validated = $request->validate([
            'q' => 'nullable|string|max:100',
            'visibility' => ['nullable', Rule::in(['all', 'visible', 'hidden'])],
            'status' => 'nullable|string|max:50',
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'price_asc', 'price_desc', 'rating_desc', 'reviews_desc'])],
            'per_page' => 'nullable|integer|min:6|max:60',
        ]);

        $q = trim((string) ($validated['q'] ?? ''));
        $visibility = $validated['visibility'] ?? 'all';
        $status = $validated['status'] ?? 'all';
        $sort = $validated['sort'] ?? 'newest';
        $perPage = (int) ($validated['per_page'] ?? 24);

        $productsBaseQuery = Product::query()->where('brand_id', $brand->id);

        $productsQuery = (clone $productsBaseQuery)
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('product_url', 'like', "%{$q}%");
                });
            })
            ->when($visibility === 'visible', fn ($query) => $query->where('hidden', false))
            ->when($visibility === 'hidden', fn ($query) => $query->where('hidden', true))
            ->when($status !== 'all' && $status !== '', fn ($query) => $query->where('status', $status));

        // Sorting
        if ($sort === 'oldest') {
            $productsQuery->orderBy('created_at', 'asc');
        } elseif ($sort === 'price_asc') {
            $productsQuery->orderByRaw('COALESCE(discount_price, price) asc');
        } elseif ($sort === 'price_desc') {
            $productsQuery->orderByRaw('COALESCE(discount_price, price) desc');
        } elseif ($sort === 'rating_desc') {
            $productsQuery->orderBy('rating_average', 'desc');
        } elseif ($sort === 'reviews_desc') {
            $productsQuery->orderBy('rating_count', 'desc');
        } else { // newest
            $productsQuery->orderBy('created_at', 'desc');
        }

        $stats = [
            'totalProducts' => (clone $productsBaseQuery)->count(),
            'activeProducts' => (clone $productsBaseQuery)->where('hidden', false)->count(),
            'hiddenProducts' => (clone $productsBaseQuery)->where('hidden', true)->count(),
            'averageRating' => number_format(
                (clone $productsBaseQuery)->avg('rating_average') ?? 0,
                1
            ),
        ];

        $products = $productsQuery
            ->paginate($perPage)
            ->withQueryString()
            ->through(function ($product) {
                $salePrice = $product->discount_price && $product->discount_price < $product->price
                    ? $product->discount_price
                    : $product->price;

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'image_url' => $product->image_url,
                    'product_url' => $product->product_url,
                    'price' => $salePrice,
                    'original_price' => $product->discount_price && $product->discount_price < $product->price
                        ? $product->price
                        : null,
                    'status' => $product->status,
                    'hidden' => (bool) ($product->hidden ?? false),
                    'rating_average' => $product->rating_average,
                    'rating_count' => $product->rating_count,
                    'created_at' => optional($product->created_at)?->toDateTimeString(),
                    'auto_scraped' => (bool) ($product->auto_scraped ?? false),
                    'auto_update' => (bool) ($product->auto_update ?? false),
                    'last_scraped_at' => optional($product->last_scraped_at)?->toDateTimeString(),
                ];
            });

        return Inertia::render('Vendor/Products', [
            'stats' => $stats,
            'products' => $products,
            'filters' => [
                'q' => $q,
                'visibility' => $visibility,
                'status' => $status,
                'sort' => $sort,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function editProduct(Product $product)
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->firstOrFail();
        abort_unless($product->brand_id === $brand->id, 403);

        return Inertia::render('Vendor/ProductEdit', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'display_name' => $product->display_name,
                'description' => $product->description,
                'price' => $product->price,
                'discount_price' => $product->discount_price,
                'image_url' => $product->image_url,
                'product_url' => $product->product_url,
                'size_mg' => $product->size_mg,
                'featured' => (bool) ($product->featured ?? false),
                'hidden' => (bool) ($product->hidden ?? false),
                'availability' => $product->availability,
                'category' => $product->category?->name,
                'auto_update' => (bool) ($product->auto_update ?? true),
                'auto_scraped' => (bool) ($product->auto_scraped ?? false),
                'last_scraped_at' => $product->last_scraped_at?->toIso8601String(),
            ],
        ]);
    }

    public function updateProduct(Request $request, Product $product)
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->firstOrFail();
        abort_unless($product->brand_id === $brand->id, 403);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'price' => 'required|numeric|min:0|max:99999.99',
            'discount_price' => 'nullable|numeric|min:0|max:99999.99',
            'image_url' => 'nullable|url|max:2048',
            'product_url' => 'nullable|url|max:2048',
            'size_mg' => 'nullable|string|max:64',
            'featured' => 'sometimes|boolean',
            'hidden' => 'sometimes|boolean',
            'availability' => 'nullable|in:in_stock,out_of_stock',
            'auto_update' => 'sometimes|boolean',
        ]);

        // If discount is >= retail, ignore it (would render as 0% savings).
        if (!empty($validated['discount_price']) && $validated['discount_price'] >= $validated['price']) {
            $validated['discount_price'] = null;
        }

        $product->fill($validated)->save();

        // For a vendor whose prices are kept by hand, a price change dates
        // the prices on its coupon page.
        if ($product->wasChanged(['price', 'discount_price'])) {
            \App\Support\PriceCheck::priceChangedByHand($product);
        }

        return redirect()
            ->route('vendor.products')
            ->with('success', 'Product updated.');
    }

    public function setProductHidden(Request $request, Product $product)
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->firstOrFail();

        abort_unless($product->brand_id === $brand->id, 403);

        $validated = $request->validate([
            'hidden' => 'required|boolean',
        ]);

        $product->hidden = (bool) $validated['hidden'];
        $product->save();

        return back()->with('success', $product->hidden ? 'Product hidden.' : 'Product is now visible.');
    }

    public function bulkSetProductHidden(Request $request)
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->firstOrFail();

        $validated = $request->validate([
            'product_ids' => 'required|array|min:1|max:200',
            'product_ids.*' => 'integer',
            'hidden' => 'required|boolean',
        ]);

        $hidden = (bool) $validated['hidden'];

        Product::where('brand_id', $brand->id)
            ->whereIn('id', $validated['product_ids'])
            ->update(['hidden' => $hidden]);

        return back()->with('success', $hidden ? 'Selected products hidden.' : 'Selected products set to visible.');
    }

    public function reply(Request $request, $id)
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->first();

        if (!$brand) {
            return back()->withErrors(['error' => 'Vendor not found.']);
        }

        $review = VendorReview::where('id', $id)
            ->where('brand_id', $brand->id)
            ->firstOrFail();

        $validated = $request->validate([
            'vendor_reply' => 'required|string|max:2000',
        ]);

        $review->vendor_reply = $validated['vendor_reply'];
        $review->vendor_replied_at = now();
        $review->save();

        return back()->with('success', 'Reply submitted successfully.');
    }

    public function flag(Request $request, $id)
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->first();

        if (!$brand) {
            return back()->withErrors(['error' => 'Vendor not found.']);
        }

        $review = VendorReview::where('id', $id)
            ->where('brand_id', $brand->id)
            ->firstOrFail();

        $validated = $request->validate([
            'flag_reason' => 'required|string|max:1000',
        ]);

        $review->flagged = true;
        $review->flag_reason = $validated['flag_reason'];
        $review->save();

        return back()->with('success', 'Review flagged successfully.');
    }

    public function unflag($id)
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->first();

        if (!$brand) {
            return back()->withErrors(['error' => 'Vendor not found.']);
        }

        $review = VendorReview::where('id', $id)
            ->where('brand_id', $brand->id)
            ->firstOrFail();

        $review->flagged = false;
        $review->flag_reason = null;
        $review->save();

        return back()->with('success', 'Review unflagged successfully.');
    }

    public function profile()
    {
        $user = Auth::user();
        $brand = Brand::with(['vendorSetting.location', 'user'])->where('user_id', $user->id)->first();
        
        if (!$brand) {
            return Inertia::render('Vendor/Profile', [
                'vendor' => null,
            ]);
        }

        $vendorData = [
            'id' => $brand->id,
            'name' => $brand->name,
            'user' => [
                'name' => $brand->user->name ?? $user->name,
                'email' => $brand->user->email ?? $user->email,
            ],
            'settings' => null,
        ];

        if ($brand->vendorSetting) {
            $settings = $brand->vendorSetting;
            $vendorData['settings'] = [
                'website' => $settings->website ?? $settings->shop_url ?? null,
                'founded_year' => $settings->founded_year ?? null,
                'location_id' => $settings->location_id ?? null,
                'location' => $settings->location ? $settings->location->name : null,
                'description' => $settings->description ?? null,
                'contact_email' => $settings->contact_email ?? $user->email,
                'phone_number' => $settings->phone_number ?? null,
                'shipping_info' => $settings->shipping_info ?? null,
                'return_policy' => $settings->return_policy ?? null,
                'business_hours' => $settings->business_hours ?? null,
                'payment_methods' => $settings->payment_methods ?? [],
                'usps' => $settings->usps ?? [],
                'logo' => $settings->logo ? asset('storage/' . $settings->logo) : null,
                'approval_status' => $settings->approval_status ?? 'pending',
            ];
        }

        $locations = Location::orderBy('name')->get(['id', 'name']);

        return Inertia::render('Vendor/Profile', [
            'vendor' => $vendorData,
            'locations' => $locations,
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::user();
        $brand = Brand::where('user_id', $user->id)->first();

        if (!$brand) {
            return back()->withErrors(['error' => 'Vendor profile not found.']);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'website' => 'required|url|max:255',
            'founded_year' => 'nullable|integer|min:1800|max:' . date('Y'),
            'location_id' => 'required|exists:locations,id',
            'description' => 'nullable|string|max:5000',
            'contact_email' => 'required|email|max:255',
            'phone_number' => 'nullable|string|max:50',
            'shipping_info' => 'nullable|string|max:5000',
            'return_policy' => 'nullable|string|max:5000',
            'business_hours' => 'nullable|string|max:255',
            'payment_methods' => 'nullable|array',
            'payment_methods.*' => VendorSetting::paymentMethodRule(),
            'usps' => 'nullable|array',
            'usps.*' => 'nullable|string|max:64',
            'logo' => 'nullable|mimes:png|max:2048',
        ]);

        try {
            // Update brand name
            $brand->update([
                'name' => $validated['name'],
            ]);

            // Get or create vendor settings
            $settings = $brand->vendorSetting ?: new VendorSetting(['brand_id' => $brand->id]);

            // Handle logo upload (PNG only)
            if ($request->hasFile('logo')) {
                // Delete old logo if exists
                if ($settings->logo) {
                    ImageHelper::deleteImage(basename($settings->logo), 'vendor_logos');
                }
                
                $logoFile = $request->file('logo');
                $extension = strtolower($logoFile->getClientOriginalExtension());
                $mimeType = $logoFile->getMimeType();
                
                // Validate PNG file
                if ($extension !== 'png' && $mimeType !== 'image/png') {
                    return back()->withErrors(['logo' => 'Only PNG files are allowed for company logo.'])->withInput();
                }
                
                // Convert PNG to WebP
                try {
                    $logoFilename = ImageHelper::convertToWebP($logoFile, 'vendor_logos');
                    $settings->logo = 'vendor_logos/' . $logoFilename;
                } catch (\Exception $e) {
                    // If WebP conversion fails, save as PNG
                    $logoFilename = \Illuminate\Support\Str::random(40) . '.png';
                    $logoFile->storeAs('vendor_logos', $logoFilename, 'public');
                    $settings->logo = 'vendor_logos/' . $logoFilename;
                }
            }

            // Update settings
            $settings->website = $validated['website'];
            $settings->shop_url = $validated['website'];
            $settings->founded_year = $validated['founded_year'] ?? null;
            $settings->location_id = $validated['location_id'];
            $settings->description = $validated['description'] ?? null;
            $settings->contact_email = $validated['contact_email'];
            $settings->phone_number = $validated['phone_number'] ?? null;
            $settings->shipping_info = $validated['shipping_info'] ?? null;
            $settings->return_policy = $validated['return_policy'] ?? null;
            $settings->business_hours = $validated['business_hours'] ?? null;
            $settings->payment_methods = $validated['payment_methods'] ?? [];
            $settings->usps = $validated['usps'] ?? [];

            // Set status if this is a new settings record
            if (!$settings->exists) {
                $settings->status = 0;
                $settings->approval_status = 'pending';
            }

            $settings->save();

            return redirect()->route('vendor.profile')->with('success', 'Profile updated successfully!');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'An error occurred while updating your profile. Please try again.'])->withInput();
        }
    }
} 