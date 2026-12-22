<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Brand;
use App\Models\VendorSetting;
use App\Models\ProductCategory;
use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use GuzzleHttp\Client;
use Symfony\Component\DomCrawler\Crawler;
use App\Helpers\ImageHelper;
use App\Helpers\ActivityLogger;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Models\ScrapingConfig;

class VendorsController extends Controller
{
    /**
     * Dedicated applicant review queue — only shows pending vendor signups.
     * The /admin/vendors page covers approved/active vendors instead.
     */
    public function applicants()
    {
        $applicants = Brand::with(['vendorSetting.location', 'user'])
            ->whereHas('vendorSetting', function ($q) {
                $q->where('approval_status', 'pending');
            })
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($brand) {
                $settings = $brand->vendorSetting;
                $hasApiKeys = \App\Models\ScrapingConfig::where('vendor_id', $brand->id)
                    ->where('type', 'woo_api')
                    ->exists();

                return [
                    'id' => $brand->id,
                    'name' => $brand->name,
                    'slug' => $brand->slug,
                    'contact_name' => $brand->user?->name,
                    'contact_email' => $brand->user?->email ?? $settings?->contact_email,
                    // The email they sign in with, which staff can change
                    // from the card (see updateLoginEmail).
                    'login_email' => $brand->user?->role === 'vendor' ? $brand->user->email : null,
                    'phone' => $settings?->phone_number,
                    'website' => $settings?->website ?? $settings?->shop_url,
                    'country' => $settings?->location?->name,
                    'description' => $settings?->description,
                    'shipping_info' => $settings?->shipping_info,
                    'manufacturing_notes' => $settings?->manufacturing_notes,
                    'independent_testing_notes' => $settings?->independent_testing_notes,
                    'return_policy' => $settings?->return_policy,
                    'business_hours' => $settings?->business_hours,
                    'payment_methods' => $settings?->payment_methods ?? [],
                    'usps' => $settings?->usps ?? [],
                    'founded_year' => $settings?->founded_year,
                    'logo_url' => $settings?->logo ? asset('storage/' . $settings->logo) : null,
                    'has_api_keys' => $hasApiKeys,
                    // Ticked "refuse API access" at signup (private column;
                    // the note used to sit in the public description).
                    'api_access_refused_at' => $settings?->api_access_refused_at?->toIso8601String(),
                    'submitted_at' => $brand->created_at->diffForHumans(),
                    'submitted_at_iso' => $brand->created_at->toIso8601String(),
                ];
            });

        return Inertia::render('Admin/Applicants', [
            'applicants' => $applicants,
        ]);
    }

    public function index()
    {
        // Only show onboarded vendors (active or manually added).
        // Pending applications live on /admin/applicants — exclude them here
        // so this list stays focused on managing live vendors.
        $vendors = Brand::with(['vendorSetting.location'])->withCount('products')
            ->where(function ($q) {
                $q->where('is_active', true)
                  ->orWhereHas('vendorSetting', function ($sq) {
                      $sq->where('approval_status', 'approved');
                  })
                  ->orHas('products');
            })
            ->whereDoesntHave('vendorSetting', function ($q) {
                $q->where('approval_status', 'pending');
            })
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($brand) {
                return [
                    'id' => $brand->id,
                    'brand_id' => $brand->id,
                    'name' => $brand->name,
                    'slug' => $brand->slug,
                    'user_id' => $brand->user_id,
                    'products_count' => $brand->products_count,
                    'email' => $brand->vendorSetting?->contact_email ?? null,
                    'location' => $brand->vendorSetting && $brand->vendorSetting->location ? $brand->vendorSetting->location->name : null,
                    'created_at' => $brand->created_at->format('n/j/Y'), // Format: 12/3/2025
                    'is_active' => $brand->is_active,
                    'is_demo' => (bool) $brand->is_demo,
                    'rating_average' => $brand->rating_average ?? 0,
                    'rating_count' => $brand->rating_count ?? 0,
                    'approval_status' => $brand->vendorSetting?->approval_status ?? 'approved', // Default to approved for backwards compatibility
                    'settings' => $brand->vendorSetting ? [
                        'status' => $brand->vendorSetting->status,
                        'approval_status' => $brand->vendorSetting->approval_status ?? 'approved',
                        'logo' => $brand->vendorSetting->logo ? asset('storage/' . $brand->vendorSetting->logo) : null,
                        'logo_url' => $brand->vendorSetting->logo ? asset('storage/' . $brand->vendorSetting->logo) : null,
                        'banner_url' => $brand->vendorSetting->banner ? asset('storage/' . $brand->vendorSetting->banner) : null,
                        'shop_url' => $brand->vendorSetting->shop_url ?? null, // shop_url is the website
                        'feed_url' => $brand->vendorSetting->feed_url ?? null,
                        'feed_last_synced_at' => $brand->vendorSetting->feed_last_synced_at?->toIso8601String(),
                        'referral_url' => $brand->vendorSetting->referral_url ?? null,
                        'location_id' => $brand->vendorSetting->location_id ?? null,
                        'description' => $brand->vendorSetting->description ?? null,
                        'contact_email' => $brand->vendorSetting->contact_email ?? null,
                        'phone_number' => $brand->vendorSetting->phone_number ?? null,
                        'founded_year' => $brand->vendorSetting->founded_year ?? null,
                        'coupon_code' => $brand->vendorSetting->coupon_code ?? null,
                        'coupon_discount_percent' => $brand->vendorSetting->coupon_discount_percent !== null
                            ? (float) $brand->vendorSetting->coupon_discount_percent
                            : null,
                        'shipping_info' => $brand->vendorSetting->shipping_info ?? null,
                        'manufacturing_notes' => $brand->vendorSetting->manufacturing_notes ?? null,
                        'independent_testing_notes' => $brand->vendorSetting->independent_testing_notes ?? null,
                        'return_policy' => $brand->vendorSetting->return_policy ?? null,
                        'business_hours' => $brand->vendorSetting->business_hours ?? null,
                        'banner_image_url' => $brand->vendorSetting->banner_image_url ?? null,
                        'top_vendor' => $brand->vendorSetting->top_vendor ?? false,
                        'featured' => $brand->vendorSetting->featured ?? false,
                        'is_partner' => $brand->vendorSetting->is_partner ?? false,
                        'payment_methods' => $brand->vendorSetting->payment_methods ?? [],
                        'usps' => $brand->vendorSetting->usps ?? [],
                        'seo_page_title' => $brand->vendorSetting->seo_page_title ?? null,
                        'seo_description' => $brand->vendorSetting->seo_description ?? null,
                        'seo_og_title' => $brand->vendorSetting->seo_og_title ?? null,
                        'seo_og_description' => $brand->vendorSetting->seo_og_description ?? null,
                        'seo_og_image' => $brand->vendorSetting->seo_og_image ?? null,
                    ] : null
                ];
            });

        $locations = Location::orderBy('name')->get();

        // Count pending vendors for notification
        $pendingVendorsCount = Brand::whereHas('vendorSetting', function ($query) {
            $query->where('approval_status', 'pending');
        })->count();

        return Inertia::render('Admin/Vendors', [
            'vendors' => $vendors,
            'locations' => $locations,
            'pendingVendorsCount' => $pendingVendorsCount
        ]);
    }

    public function toggleStatus(Request $request, $id)
    {
        $brand = Brand::findOrFail($id);

        // Toggle brand is_active status
        $brand->is_active = !$brand->is_active;
        $brand->save();

        // Also update vendor setting status if it exists
        if ($brand->vendorSetting) {
            $brand->vendorSetting->status = $brand->is_active ? 1 : 0;
            $brand->vendorSetting->save();
        }

        $statusText = $brand->is_active ? 'activated' : 'deactivated';

        return redirect()->back()->with('success', "Vendor has been {$statusText} successfully.");
    }

    /**
     * Flip a brand between real and demo. Cascades to all of its products
     * so the public demo subdomain stays in sync with the brand setting.
     */
    public function toggleDemo($id)
    {
        $brand = Brand::findOrFail($id);
        $brand->is_demo = !$brand->is_demo;
        $brand->save();

        // Cascade to products so they show on the matching subdomain
        \App\Models\Product::withoutGlobalScope(\App\Models\Scopes\DemoScope::class)
            ->where('brand_id', $brand->id)
            ->update(['is_demo' => $brand->is_demo]);

        $state = $brand->is_demo ? 'demo' : 'real';
        return redirect()->back()->with('success', "{$brand->name} is now marked as {$state}.");
    }

    public function create()
    {
        $locations = Location::orderBy('name')->get();

        return Inertia::render('Admin/VendorEdit', [
            'vendor' => null,
            'products' => [],
            'locations' => $locations,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) {
                    if (Brand::where('name', $value)->exists()) {
                        $fail('The vendor name has already been taken.');
                    }
                },
            ],
            'shop_url' => 'required|url|max:255',
            'feed_url' => 'nullable|url|max:512',
            'referral_url' => 'nullable|url|max:2000',
            'email' => 'nullable|email|max:255',
            'description' => 'nullable|string|max:2000',
            'contact_email' => 'nullable|email|max:255',
            'phone_number' => 'nullable|string|max:50',
            'location' => 'required|string|max:255',
            'founded_year' => 'nullable|integer|min:1800|max:' . date('Y'),
            'coupon_code' => 'nullable|string|max:50',
            'coupon_discount_percent' => 'nullable|numeric|min:0|max:99',
            'shipping_info' => 'nullable|string|max:5000',
            'manufacturing_notes' => 'nullable|string|max:5000',
            'independent_testing_notes' => 'nullable|string|max:5000',
            'return_policy' => 'nullable|string|max:5000',
            'business_hours' => 'nullable|string|max:255',
            'banner_image_url' => 'nullable|url|max:500',
            // Review platform URLs — used only to import external reviews;
            // no outbound links to these platforms show on the public site.
            'trustpilot_url' => 'nullable|url|max:512',
            'google_reviews_url' => 'nullable|url|max:512',
            'reviews_io_url' => 'nullable|url|max:512',
            'pepreviewpro_url' => 'nullable|url|max:512',
            // Multi-country ships-to list. Syncs the pivot on save.
            'ships_to_ids' => 'nullable|array',
            'ships_to_ids.*' => 'integer|exists:locations,id',
            'top_vendor' => 'nullable|boolean',
            'featured' => 'nullable|boolean',
            'is_partner' => 'nullable|boolean',
            'payment_methods' => 'nullable|array',
            'payment_methods.*' => VendorSetting::paymentMethodRule(),
            'usps' => 'nullable|array',
            'usps.*' => 'nullable|string|max:64',
            'seo_page_title' => 'nullable|string|max:255',
            'seo_description' => 'nullable|string|max:500',
            'seo_og_title' => 'nullable|string|max:255',
            'seo_og_description' => 'nullable|string|max:500',
            'seo_og_image' => 'nullable|url|max:500',
            'banner' => 'nullable|image|max:2048',
            'logo' => 'nullable|mimes:jpeg,jpg,png,gif,webp,svg|max:1024',
        ]);

        // Create Brand (vendor) - no user account
        $brand = Brand::create([
            'name' => $validated['name'],
            'is_active' => true, // Active by default
        ]);

        // Create VendorSetting
        $settings = new VendorSetting(['brand_id' => $brand->id]);
        
        // Handle banner upload and convert to WebP
        if ($request->hasFile('banner')) {
            $bannerFilename = ImageHelper::convertToWebP($request->file('banner'), 'vendor_banners');
            $settings->banner = 'vendor_banners/' . $bannerFilename;
        }
        
        // Handle logo upload - convert to WebP if not SVG, otherwise save as-is
        if ($request->hasFile('logo')) {
            $logoFile = $request->file('logo');
            $extension = strtolower($logoFile->getClientOriginalExtension());
            $mimeType = $logoFile->getMimeType();
            
            // Check if it's SVG by extension or MIME type
            if ($extension === 'svg' || $mimeType === 'image/svg+xml') {
                // Save SVG as-is
                $logoFilename = Str::random(40) . '.svg';
                $logoFile->storeAs('vendor_logos', $logoFilename, 'public');
                $settings->logo = 'vendor_logos/' . $logoFilename;
            } else {
                // Convert other formats to WebP
                $logoFilename = ImageHelper::convertToWebP($logoFile, 'vendor_logos');
                $settings->logo = 'vendor_logos/' . $logoFilename;
            }
        }
        
        $settings->description = $validated['description'] ?? null;
        $settings->shop_url = $validated['shop_url'] ?? null; // shop_url is the website
        if (array_key_exists('feed_url', $validated)) {
            $settings->feed_url = $validated['feed_url'] ?: null;
        }
        $settings->referral_url = $validated['referral_url'] ?? null;
        // Save email to contact_email field
        $settings->contact_email = $validated['email'] ?? $validated['contact_email'] ?? null;
        $settings->phone_number = $validated['phone_number'] ?? null;
        
        // Find or create location by name
        $locationName = trim($validated['location']);
        $location = Location::firstOrCreate(
            ['name' => $locationName],
            ['name' => $locationName]
        );
        $settings->location_id = $location->id;
        
        $settings->founded_year = $validated['founded_year'] ?? null;
        $settings->coupon_code = $validated['coupon_code'] ?? null;
        $settings->coupon_discount_percent = $validated['coupon_discount_percent'] ?? null;
        $settings->shipping_info = $validated['shipping_info'] ?? null;
        $settings->manufacturing_notes = $validated['manufacturing_notes'] ?? null;
        $settings->independent_testing_notes = $validated['independent_testing_notes'] ?? null;
        $settings->return_policy = $validated['return_policy'] ?? null;
        $settings->business_hours = $validated['business_hours'] ?? null;
        $settings->banner_image_url = $validated['banner_image_url'] ?? null;
        $settings->top_vendor = $validated['top_vendor'] ?? false;
        $settings->featured = $validated['featured'] ?? false;
        $settings->is_partner = $validated['is_partner'] ?? false;
        $settings->payment_methods = $validated['payment_methods'] ?? null;
        $settings->usps = $validated['usps'] ?? [];
        $settings->status = 1; // Active by default
        $settings->save();

        return redirect()->route('admin.vendors')->with('success', 'Vendor created successfully.');
    }

    public function edit($id)
    {
        $brand = Brand::with(['vendorSetting', 'user'])->findOrFail($id);

        // Public serialization hides these. The edit form is allowed to
        // show the affiliate template, tag, and feed URL. The plugin
        // token, API key, and affiliate credentials stay hidden — the
        // form treats them as write-only (has_api_key / blank input).
        $brand->makeVisible(['affiliate_url_template', 'affiliate_tag']);
        $brand->vendorSetting?->makeVisible(['feed_url']);

        // Fetch products for this vendor (via brand)
        $products = $brand->products()
            ->latest()
            ->get(['id', 'name', 'price', 'image_url', 'product_url', 'discount_price', 'second_price']);

        // Prepare vendor data
        $vendorData = [
            'id' => $brand->id,
            'brand_id' => $brand->id,
            'name' => $brand->name,
            'slug' => $brand->slug,
            'email' => $brand->vendorSetting->contact_email ?? null,
            // The email they sign in with (Contact tab; see updateLoginEmail).
            'login_email' => $brand->user?->role === 'vendor' ? $brand->user->email : null,
            'is_active' => $brand->is_active,
            'affiliate_url_template' => $brand->affiliate_url_template,
            'affiliate_tag' => $brand->affiliate_tag,
            'settings' => $brand->vendorSetting ? [
                'description' => $brand->vendorSetting->description,
                'shop_url' => $brand->vendorSetting->shop_url, // shop_url is the website
                'feed_url' => $brand->vendorSetting->feed_url,
                'feed_last_synced_at' => $brand->vendorSetting->feed_last_synced_at?->toIso8601String(),
                'referral_url' => $brand->vendorSetting->referral_url,
                'contact_email' => $brand->vendorSetting->contact_email,
                'phone_number' => $brand->vendorSetting->phone_number,
                'location_id' => $brand->vendorSetting->location_id,
                // Shown on the coupon page (Dec 2026). Vendors ask for
                // changes from /vendor/coupon-page; admins edit here.
                'city' => $brand->vendorSetting->city,
                'region' => $brand->vendorSetting->region,
                'founded_year' => $brand->vendorSetting->founded_year,
                'coupon_code' => $brand->vendorSetting->coupon_code,
                'coupon_discount_percent' => $brand->vendorSetting->coupon_discount_percent !== null
                    ? (float) $brand->vendorSetting->coupon_discount_percent
                    : null,
                // Coupon boost — active promo state exposed to the admin
                // form so Julia can see the current boost + cancel it early.
                'coupon_boost_active' => $brand->vendorSetting->couponBoostActive(),
                'coupon_boost_scheduled' => $brand->vendorSetting->couponBoostScheduled(),
                'coupon_boost_percent' => $brand->vendorSetting->coupon_boost_percent,
                'coupon_boost_code' => $brand->vendorSetting->coupon_boost_code,
                'coupon_code_previous' => $brand->vendorSetting->coupon_code_previous,
                'coupon_boost_starts_at' => $brand->vendorSetting->coupon_boost_starts_at?->toIso8601String(),
                'coupon_boost_expires_at' => $brand->vendorSetting->coupon_boost_expires_at?->toIso8601String(),
                'coupon_discount_previous_percent' => $brand->vendorSetting->coupon_discount_previous_percent !== null
                    ? (float) $brand->vendorSetting->coupon_discount_previous_percent
                    : null,
                'trustpilot_url' => $brand->vendorSetting->trustpilot_url,
                'google_reviews_url' => $brand->vendorSetting->google_reviews_url,
                'reviews_io_url' => $brand->vendorSetting->reviews_io_url,
                'pepreviewpro_url' => $brand->vendorSetting->pepreviewpro_url,
                'ships_to_ids' => $brand->vendorSetting
                    ? $brand->vendorSetting->shipsToLocations()->pluck('locations.id')->values()->all()
                    : [],
                'shipping_info' => $brand->vendorSetting->shipping_info,
                'manufacturing_notes' => $brand->vendorSetting->manufacturing_notes,
                'independent_testing_notes' => $brand->vendorSetting->independent_testing_notes,
                'return_policy' => $brand->vendorSetting->return_policy,
                'business_hours' => $brand->vendorSetting->business_hours,
                'banner_image_url' => $brand->vendorSetting->banner_image_url,
                'top_vendor' => $brand->vendorSetting->top_vendor ?? false,
                'featured' => $brand->vendorSetting->featured ?? false,
                'is_partner' => $brand->vendorSetting->is_partner ?? false,
                'payment_methods' => $brand->vendorSetting->payment_methods ?? [],
                'usps' => $brand->vendorSetting->usps ?? [],
                'seo_page_title' => $brand->vendorSetting->seo_page_title ?? null,
                'seo_description' => $brand->vendorSetting->seo_description ?? null,
                'seo_og_title' => $brand->vendorSetting->seo_og_title ?? null,
                'seo_og_description' => $brand->vendorSetting->seo_og_description ?? null,
                'seo_og_image' => $brand->vendorSetting->seo_og_image ?? null,
                'banner' => $brand->vendorSetting->banner,
                'logo' => $brand->vendorSetting->logo,
                'banner_url' => $brand->vendorSetting->banner ? asset('storage/' . $brand->vendorSetting->banner) : null,
                'logo_url' => $brand->vendorSetting->logo ? asset('storage/' . $brand->vendorSetting->logo) : null,
                'api_platform' => $brand->vendorSetting->api_platform,
                'has_api_key' => !empty($brand->vendorSetting->api_key),
                'api_access_refused_at' => $brand->vendorSetting->api_access_refused_at?->toIso8601String(),
            ] : null,
        ];

        $locations = Location::orderBy('name')->get();

        // Scraping status
        $scrapingConfig = ScrapingConfig::where('vendor_id', $brand->id)->orderBy('id')->first();
        $scrapingStatus = $scrapingConfig ? [
            'id' => $scrapingConfig->id,
            'type' => $scrapingConfig->type,
            // Never holds a key: private lists keep theirs encrypted apart.
            'products_url' => $scrapingConfig->products_url,
            'next_run_at' => $scrapingConfig->next_run_at?->toIso8601String(),
            'enabled' => $scrapingConfig->enabled,
            'last_run_at' => $scrapingConfig->last_run_at?->toIso8601String(),
            'last_error' => $scrapingConfig->last_error,
            'success_count' => $scrapingConfig->success_count,
            'error_count' => $scrapingConfig->error_count,
            'staged_count' => \App\Models\ScrapedProduct::where('scraping_config_id', $scrapingConfig->id)->count(),
        ] : null;

        // Approved trust-badge claims — used by the admin-force UI
        // on VendorEdit so Julia can see current status and toggle.
        $activeBadges = \App\Models\VendorCertificationClaim::where('brand_id', $brand->id)
            ->where('status', 'approved')
            ->pluck('type')
            ->toArray();

        // Stackable promos (PMAP #3). Julia manages sitewide sales,
        // coupon codes, BOGOs, and category discounts from this page.
        $promotions = $brand->promotions()
            ->orderByDesc('is_active')
            ->orderBy('ends_at')
            ->orderBy('id')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'promo_type' => $p->promo_type,
                'title' => $p->title,
                'description' => $p->description,
                'percent' => $p->percent,
                'code' => $p->code,
                'product_category_id' => $p->product_category_id,
                'terms' => $p->terms,
                'stacks_with_affiliate' => (bool) $p->stacks_with_affiliate,
                'starts_at' => $p->starts_at?->toIso8601String(),
                'ends_at' => $p->ends_at?->toIso8601String(),
                'is_active' => (bool) $p->is_active,
                'is_live' => $p->isLive(),
                'is_scheduled' => $p->isScheduled(),
                // Vendor-submitted sales wait in /admin/vendor-submissions.
                'review_status' => $p->status ?: 'approved',
                'from_vendor' => $p->submitted_by_user_id !== null,
            ]);

        // Category dropdown for the 'category' promo type.
        $categoryChoices = \App\Models\ProductCategory::orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name]);

        return Inertia::render('Admin/VendorEdit', [
            'vendor' => $vendorData,
            'products' => $products,
            'locations' => $locations,
            'scrapingStatus' => $scrapingStatus,
            'promotions' => $promotions,
            'promotionTypes' => \App\Models\VendorPromotion::TYPES,
            'categoryChoices' => $categoryChoices,
            'activeBadges' => $activeBadges,
            // COAs for /coupon/{slug} (Policies tab), with what vendors
            // sent that still waits in /admin/vendor-submissions.
            'coas' => \App\Models\VendorCoa::adminCardsFor($brand),
            'coaMaxKb' => \App\Support\CoaUpload::MAX_KB,
            // The vendor's listings, for the COA form's product picker.
            'coaProducts' => \App\Support\CoaUpload::productChoices($brand),
            // City and region (Dec 2026) need the vendor-submissions migration.
            'submissionsReady' => \App\Support\VendorSubmissions::ready(),
            // "Prices checked" on the coupon page and where it comes from
            // (Integration tab).
            'priceCheck' => \App\Support\PriceCheck::stateFor($brand->id),
        ]);
    }

    public function update(Request $request, $id)
    {
        $brand = Brand::findOrFail($id);

        // Diagnostic: Julia reported (Aug 2026) that affiliate URL / coupon
        // code edits weren't sticking. Log the payload keys + a few tell-tale
        // values so we can trace whether the field is missing from the
        // request, dropped by validation, or overwritten with an empty
        // string. Remove once root-caused.
        \Log::info('admin.vendor.update payload', [
            'brand_id' => $brand->id,
            'brand_slug' => $brand->slug,
            'keys' => array_keys($request->all()),
            'affiliate_url_template' => $request->input('affiliate_url_template'),
            'affiliate_tag' => $request->input('affiliate_tag'),
            'coupon_code' => $request->input('coupon_code'),
            'coupon_discount_percent' => $request->input('coupon_discount_percent'),
            'user' => auth()->user()?->email,
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'shop_url' => 'nullable|url|max:255', // shop_url is the website
            'feed_url' => 'nullable|url|max:512',
            // referral_url wasn't in the rules — that meant array_key_exists()
            // check below never fired and Julia's edits were silently dropped.
            // Reported Aug 2026 via video attachment.
            'referral_url' => 'nullable|url|max:2048',
            'email' => 'nullable|email|max:255',
            'description' => 'nullable|string|max:2000',
            'contact_email' => 'nullable|email|max:255',
            'phone_number' => 'nullable|string|max:50',
            'location' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:80',
            'region' => 'nullable|string|max:80',
            'founded_year' => 'nullable|integer|min:1800|max:' . date('Y'),
            'coupon_code' => 'nullable|string|max:50',
            'coupon_discount_percent' => 'nullable|numeric|min:0|max:99',
            'shipping_info' => 'nullable|string|max:5000',
            'manufacturing_notes' => 'nullable|string|max:5000',
            'independent_testing_notes' => 'nullable|string|max:5000',
            'return_policy' => 'nullable|string|max:5000',
            'business_hours' => 'nullable|string|max:255',
            'banner_image_url' => 'nullable|url|max:500',
            // Review platform URLs — used only to import external reviews;
            // no outbound links to these platforms show on the public site.
            'trustpilot_url' => 'nullable|url|max:512',
            'google_reviews_url' => 'nullable|url|max:512',
            'reviews_io_url' => 'nullable|url|max:512',
            'pepreviewpro_url' => 'nullable|url|max:512',
            // Multi-country ships-to list. Syncs the pivot on save.
            'ships_to_ids' => 'nullable|array',
            'ships_to_ids.*' => 'integer|exists:locations,id',
            'top_vendor' => 'nullable|boolean',
            'featured' => 'nullable|boolean',
            'is_partner' => 'nullable|boolean',
            'payment_methods' => 'nullable|array',
            'payment_methods.*' => VendorSetting::paymentMethodRule(),
            'usps' => 'nullable|array',
            'usps.*' => 'nullable|string|max:64',
            'seo_page_title' => 'nullable|string|max:255',
            'seo_description' => 'nullable|string|max:500',
            'seo_og_title' => 'nullable|string|max:255',
            'seo_og_description' => 'nullable|string|max:500',
            'seo_og_image' => 'nullable|url|max:500',
            'banner' => 'nullable|image|max:2048',
            'logo' => 'nullable|mimes:jpeg,jpg,png,gif,webp,svg|max:1024',
            'is_active' => 'nullable|boolean',
            'affiliate_url_template' => 'nullable|string|max:2048',
            'affiliate_tag' => 'nullable|string|max:100',
            'api_platform' => 'nullable|string|in:woocommerce,medusa,shopify,custom,page_scrape',
            'api_key' => 'nullable|string|max:1000',
            // The WooCommerce secret that goes with the key. Write-only:
            // it is kept on the importer's encrypted credentials and never
            // sent back to the page.
            'api_secret' => 'nullable|string|max:1000',
        ]);

        // Update brand name, is_active, and affiliate fields
        $brand->update([
            'name' => $validated['name'],
            'is_active' => $validated['is_active'] ?? $brand->is_active,
            'affiliate_url_template' => array_key_exists('affiliate_url_template', $validated)
                ? $validated['affiliate_url_template']
                : $brand->affiliate_url_template,
            'affiliate_tag' => array_key_exists('affiliate_tag', $validated)
                ? $validated['affiliate_tag']
                : $brand->affiliate_tag,
        ]);

        $settings = $brand->vendorSetting ?: new VendorSetting(['brand_id' => $brand->id]);

        // Handle banner upload and convert to WebP
        if ($request->hasFile('banner')) {
            // Delete old banner if exists
            if ($settings->banner) {
                ImageHelper::deleteImage(basename($settings->banner), 'vendor_banners');
            }
            $bannerFilename = ImageHelper::convertToWebP($request->file('banner'), 'vendor_banners');
            $settings->banner = 'vendor_banners/' . $bannerFilename;
        }

        // Handle logo upload - convert to WebP if not SVG, otherwise save as-is
        if ($request->hasFile('logo')) {
            // Delete old logo if exists
            if ($settings->logo) {
                ImageHelper::deleteImage(basename($settings->logo), 'vendor_logos');
            }
            $logoFile = $request->file('logo');
            $extension = strtolower($logoFile->getClientOriginalExtension());
            $mimeType = $logoFile->getMimeType();
            
            // Check if it's SVG by extension or MIME type
            if ($extension === 'svg' || $mimeType === 'image/svg+xml') {
                // Save SVG as-is
                $logoFilename = Str::random(40) . '.svg';
                $logoFile->storeAs('vendor_logos', $logoFilename, 'public');
                $settings->logo = 'vendor_logos/' . $logoFilename;
            } else {
                // Convert other formats to WebP
                $logoFilename = ImageHelper::convertToWebP($logoFile, 'vendor_logos');
                $settings->logo = 'vendor_logos/' . $logoFilename;
            }
        }

        $settings->description = $validated['description'] ?? $settings->description;
        $settings->shop_url = $validated['shop_url'] ?? $settings->shop_url; // shop_url is the website
        if (array_key_exists('feed_url', $validated)) {
            $settings->feed_url = $validated['feed_url'] ?: null;
        }
        if (array_key_exists('referral_url', $validated)) {
            $settings->referral_url = $validated['referral_url'];
        }
        // contact_email is the source of truth for the vendor's public
        // contact address — it's the input Julia edits. The form ALSO carries
        // a stale `email` value bound once at form init from the User row's
        // login email, never updated afterward. Before this fix, `email`
        // silently overrode contact_email on every save, wiping Julia's
        // edits. Reported Aug 28 2026 by Julia w/ Peptiva vendor.
        if (array_key_exists('contact_email', $validated)) {
            $settings->contact_email = $validated['contact_email'];
        }
        // Colin Sep 21 — phone_number couldn't be cleared. `??` returns
        // the existing value when Laravel's ConvertEmptyStringsToNull
        // middleware normalizes the incoming blank to null, so the
        // save silently restored the old number. Use array_key_exists
        // so an explicit null / blank clears the field.
        if (array_key_exists('phone_number', $validated)) {
            $settings->phone_number = $validated['phone_number'];
        }
        
        // Find or create location by name if provided
        if (!empty($validated['location'])) {
            $locationName = trim($validated['location']);
            $location = Location::firstOrCreate(
                ['name' => $locationName],
                ['name' => $locationName]
            );
            $settings->location_id = $location->id;
        }
        
        // City and region show on the coupon page. A blank clears them.
        if (\App\Support\VendorSubmissions::ready()) {
            foreach (['city', 'region'] as $placeField) {
                if (array_key_exists($placeField, $validated)) {
                    $value = trim((string) $validated[$placeField]);
                    $settings->{$placeField} = $value !== '' ? $value : null;
                }
            }
        }

        $settings->founded_year = $validated['founded_year'] ?? $settings->founded_year;
        // array_key_exists so a blanked field clears the code. With ?? a
        // blank kept the old code, so a stuck promo code (Certified Pep's
        // WEEKEND35, Nov 2026) could not be removed by hand.
        if (array_key_exists('coupon_code', $validated)) {
            $code = trim((string) $validated['coupon_code']);
            $settings->coupon_code = $code !== '' ? $code : null;
        }
        // Use array_key_exists so an explicit null/blank clears the discount
        // (?? would only assign when the key was absent from the payload).
        if (array_key_exists('coupon_discount_percent', $validated)) {
            $settings->coupon_discount_percent = $validated['coupon_discount_percent'];
        }
        $settings->shipping_info = $validated['shipping_info'] ?? $settings->shipping_info;
        $settings->manufacturing_notes = $validated['manufacturing_notes'] ?? $settings->manufacturing_notes;
        $settings->independent_testing_notes = $validated['independent_testing_notes'] ?? $settings->independent_testing_notes;
        $settings->return_policy = $validated['return_policy'] ?? $settings->return_policy;
        $settings->business_hours = $validated['business_hours'] ?? $settings->business_hours;
        $settings->banner_image_url = $validated['banner_image_url'] ?? $settings->banner_image_url;
        // Review URLs — array_key_exists so blanking the field clears the DB value.
        foreach (['trustpilot_url', 'google_reviews_url', 'reviews_io_url', 'pepreviewpro_url'] as $rf) {
            if (array_key_exists($rf, $validated)) {
                $settings->$rf = $validated[$rf];
            }
        }

        // Sync ships-to pivot when the form submitted the field. Empty
        // array is a valid state (vendor ships nowhere — hidden from
        // location filters until they set one).
        if (array_key_exists('ships_to_ids', $validated)) {
            // Save the settings row first so it has an id if new
            if (!$settings->exists) $settings->save();
            $settings->shipsToLocations()->sync($validated['ships_to_ids'] ?? []);
        }
        $settings->top_vendor = $validated['top_vendor'] ?? $settings->top_vendor ?? false;
        $settings->featured = $validated['featured'] ?? $settings->featured ?? false;
        $settings->is_partner = $validated['is_partner'] ?? $settings->is_partner ?? false;
        if (isset($validated['payment_methods'])) {
            $settings->payment_methods = $validated['payment_methods'];
        }
        if (isset($validated['usps'])) {
            $settings->usps = $validated['usps'];
        }
        if (isset($validated['seo_page_title'])) {
            $settings->seo_page_title = $validated['seo_page_title'];
        }
        if (isset($validated['seo_description'])) {
            $settings->seo_description = $validated['seo_description'];
        }
        if (isset($validated['seo_og_title'])) {
            $settings->seo_og_title = $validated['seo_og_title'];
        }
        if (isset($validated['seo_og_description'])) {
            $settings->seo_og_description = $validated['seo_og_description'];
        }
        if (isset($validated['seo_og_image'])) {
            $settings->seo_og_image = $validated['seo_og_image'];
        }

        // Integration fields
        if (array_key_exists('api_platform', $validated)) {
            $settings->api_platform = $validated['api_platform'];
        }
        // Only update api_key if a non-empty value was sent (blank = don't change)
        $keyEntered = !empty($validated['api_key']);
        if ($keyEntered) {
            $settings->api_key = $validated['api_key'];
        }
        // Only a WooCommerce key has a secret. Blank keeps the saved one.
        $secretEntered = !empty($validated['api_secret']) && $settings->api_platform === 'woocommerce';
        // Read before save(): did this save change how we import?
        $integrationChanged = $keyEntered || $secretEntered || $settings->isDirty(['api_platform', 'shop_url']);

        $settings->save();

        // Diagnostic mate to the logging at the top of this method — dumps
        // the persisted values so we can confirm the DB actually took the
        // update. Compares to the "keys" list above.
        \Log::info('admin.vendor.update saved', [
            'brand_id' => $brand->id,
            'brand.affiliate_url_template' => $brand->fresh()->affiliate_url_template,
            'brand.affiliate_tag' => $brand->fresh()->affiliate_tag,
            'settings.coupon_code' => $settings->fresh()->coupon_code,
            'settings.coupon_discount_percent' => $settings->fresh()->coupon_discount_percent,
            'settings.referral_url' => $settings->fresh()->referral_url,
        ]);

        // Auto-create/update ScrapingConfig when platform is set, but only
        // when this save changed the platform, the store URL or the key, or
        // the vendor has no config yet. Every save used to rewrite the
        // config: a coupon edit re-enabled a scraper switched off on
        // purpose (Amino Club, Mr Peps, Aug 31), reset it to daily, and
        // copied the stored api_key over a key the vendor had since
        // reconnected with.
        if ($settings->api_platform
            && ($integrationChanged || !ScrapingConfig::where('vendor_id', $brand->id)->exists())) {
            $this->syncScrapingConfig($brand, $settings, $keyEntered, $secretEntered ? $validated['api_secret'] : null);
        }

        // A feed that takes this key in its URL (Peptix USA, Dec 2026) runs
        // within a minute of the key being saved, not at its next daily run.
        if ($keyEntered) {
            ScrapingConfig::where('vendor_id', $brand->id)
                ->where('type', ScrapingConfig::TYPE_JSON_FEED)
                ->where('enabled', true)
                ->get()
                ->filter(fn (ScrapingConfig $config) => !empty($config->selectors['key_param']))
                ->each(fn (ScrapingConfig $config) => $config->forceFill(['next_run_at' => now()])->save());
        }

        // New WooCommerce keys are tried within a minute, not after the
        // day a refused key waits (Southern Aminos reissued theirs, Dec
        // 2026). One run, the same requests as the daily one.
        if ($keyEntered || $secretEntered) {
            ScrapingConfig::where('vendor_id', $brand->id)
                ->where('type', ScrapingConfig::TYPE_WOO_API)
                ->where('enabled', true)
                ->get()
                ->each(fn (ScrapingConfig $config) => $config->forceFill(['next_run_at' => now()])->save());
        }

        return redirect()->route('admin.vendors')->with('success', 'Vendor updated successfully.');
    }

    public function destroy($id)
    {
        $brand = Brand::findOrFail($id);
        $userId = $brand->user_id;

        \DB::transaction(function () use ($brand) {
            // Vendor settings + uploaded files
            if ($brand->vendorSetting) {
                $settings = $brand->vendorSetting;
                if ($settings->banner) {
                    \Storage::disk('public')->delete($settings->banner);
                }
                if ($settings->logo) {
                    \Storage::disk('public')->delete($settings->logo);
                }
                $settings->delete();
            }

            // Cascade-delete every brand-scoped record so nothing dangles
            // and the email is fully freed for a future signup.
            \DB::table('products')->where('brand_id', $brand->id)->delete();
            \DB::table('scraped_products')->where('brand_id', $brand->id)->delete();
            \DB::table('scraping_configs')->where('vendor_id', $brand->id)->delete();
            \DB::table('vendor_reviews')->where('brand_id', $brand->id)->delete();
            \DB::table('product_clicks')->where('brand_id', $brand->id)->delete();
            \DB::table('deals')->where('brand_id', $brand->id)->delete();
            \DB::table('banners')->where('brand_id', $brand->id)->delete();

            $brand->delete();
        });

        // Delete the owning user last so the email is freed up for re-signup.
        if ($userId) {
            $user = User::find($userId);
            if ($user) {
                $user->delete();
            }
        }

        return redirect()->route('admin.vendors')->with('success', 'Vendor deleted — all products, reviews, scraping configs, and the user account were removed.');
    }

    /**
     * Approve a pending vendor.
     * Activates the brand, marks the user's email verified, and sends them
     * a "you're in" email with a link to their dashboard.
     */
    public function approve($id)
    {
        $brand = Brand::findOrFail($id);

        if (!$brand->vendorSetting) {
            return redirect()->route('admin.vendors')->with('error', 'Vendor settings not found.');
        }

        // Update approval status and activate vendor
        $brand->vendorSetting->approval_status = 'approved';
        $brand->vendorSetting->status = 1; // Active
        $brand->vendorSetting->save();

        $brand->is_active = true;
        $brand->save();

        // Mark user's email as verified so they can sign in
        $user = $brand->user_id ? User::find($brand->user_id) : null;
        if ($user && !$user->email_verified_at) {
            $user->email_verified_at = now();
            $user->save();
        }

        // Send "you're in" email
        if ($user) {
            try {
                \Mail::to($user->email)->send(new \App\Mail\VendorAcceptedEmail(
                    companyName: $brand->name,
                    email: $user->email,
                    loginUrl: url('/login'),
                ));
            } catch (\Throwable $e) {
                \Log::warning('Failed to send vendor accepted email', [
                    'brand_id' => $brand->id,
                    'email' => $user->email,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return redirect()->back()->with('success', "{$brand->name} has been approved. Welcome email sent.");
    }

    /**
     * Reject a pending vendor (deletes from database)
     */
    public function reject($id)
    {
        $brand = Brand::findOrFail($id);
        
        // Delete vendor settings and files
        if ($brand->vendorSetting) {
            $settings = $brand->vendorSetting;
            // Delete banner file
            if ($settings->banner) {
                \Storage::disk('public')->delete($settings->banner);
            }
            // Delete logo file
            if ($settings->logo) {
                \Storage::disk('public')->delete($settings->logo);
            }
            $settings->delete();
        }
        
        // Delete all products for this brand
        $brand->products()->delete();
        
        // Delete user account if exists
        if ($brand->user_id) {
            $user = User::find($brand->user_id);
            if ($user) {
                $user->delete();
            }
        }
        
        // Delete the brand
        $brand->delete();
        
        return redirect()->route('admin.vendors')->with('success', 'Vendor rejected and removed from database.');
    }

    /**
     * Change the email a vendor signs in with (Dec 2026). Our emails to a
     * vendor go to this address: the "you're in" email on approval and
     * password resets. Vendors can't change it themselves, and one who
     * signed up with the wrong address asked us to (OxygenLab). The public
     * contact email is a separate field on the Contact tab.
     *
     * Only a vendor's own account: a brand tied to any other account is
     * refused, so this never changes a staff sign-in. A verified address
     * stays verified, since staff make the change at the vendor's request.
     */
    public function updateLoginEmail(Request $request, $id)
    {
        $brand = Brand::findOrFail($id);
        $user = $brand->user_id ? User::find($brand->user_id) : null;

        if (! $user || $user->role !== 'vendor') {
            throw ValidationException::withMessages([
                'login_email' => 'This vendor has no sign-in account of its own.',
            ]);
        }

        $validated = $request->validate([
            'login_email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ], [
            'login_email.unique' => 'Another account already uses this email.',
        ]);

        $email = trim($validated['login_email']);
        $changed = strcasecmp($email, (string) $user->email) !== 0;

        if ($changed) {
            $user->email = $email;
            $user->save();

            \Log::info('admin.vendor.login_email_changed', [
                'brand_id' => $brand->id,
                'user_id' => $user->id,
                'by' => auth()->id(),
            ]);
        }

        $message = $changed
            ? "{$brand->name} now signs in with {$email}, and our emails to them go there."
            : "{$brand->name} already signs in with {$user->email}.";

        if ($request->wantsJson()) {
            return response()->json(['email' => $user->email, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function products($id)
    {
        $brand = Brand::findOrFail($id);
        $products = $brand->products()->latest()->get();
        return Inertia::render('Admin/VendorProducts', [
            'vendor' => $brand,
            'products' => $products
        ]);
    }

    public function importProductsFromFile(Request $request, $id)
    {
        $request->validate([
            'file' => 'required|file|mimes:xml|max:10240',
        ]);
        $brand = Brand::findOrFail($id);
        $file = $request->file('file');
        try {
            $xmlContent = file_get_contents($file->getPathname());
            $xml = new \SimpleXMLElement($xmlContent);
            $importedCount = 0;
            $skippedCount = 0;
            if (isset($xml->product)) {
                foreach ($xml->product as $productData) {
                    $productUrl = (string) $productData->url;
                    if ($productUrl && $brand->products()->where('product_url', $productUrl)->exists()) {
                        $skippedCount++;
                        continue;
                    }
                    $brand->products()->create([
                        'name' => (string) $productData->name,
                        'price' => preg_replace('/[^0-9.]/', '', (string) $productData->price) ?: '0.00',
                        'image_url' => (string) $productData->image,
                        'product_url' => $productUrl,
                        'brand_id' => $brand->id,
                        // Price from the vendor's feed, read just now.
                        'last_scraped_at' => now(),
                    ]);
                    $importedCount++;
                }
            }
            $message = "Successfully imported {$importedCount} products.";
            if ($skippedCount > 0) {
                $message .= " Skipped {$skippedCount} duplicate products.";
            }
            return redirect()->back()->with('success', $message);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error parsing XML file: ' . $e->getMessage());
        }
    }

    public function importProductsFromUrl(Request $request, $id)
    {
        $request->validate([
            'url' => 'required|url',
        ]);
        
        $brand = Brand::findOrFail($id);
        
        try {
            $xmlContent = file_get_contents($request->input('url'));
            if ($xmlContent === false) {
                return redirect()->back()->with('error', 'Could not fetch XML from the provided URL.');
            }
            
            $xml = new \SimpleXMLElement($xmlContent);
            $importedCount = 0;
            $skippedCount = 0;
            
            if (isset($xml->product)) {
                foreach ($xml->product as $productData) {
                    $productUrl = (string) $productData->url;
                    if ($productUrl && $brand->products()->where('product_url', $productUrl)->exists()) {
                        $skippedCount++;
                        continue;
                    }
                    $brand->products()->create([
                        'name' => (string) $productData->name,
                        'price' => preg_replace('/[^0-9.]/', '', (string) $productData->price) ?: '0.00',
                        'image_url' => (string) $productData->image,
                        'product_url' => $productUrl,
                        'brand_id' => $brand->id,
                        // Price from the vendor's feed, read just now.
                        'last_scraped_at' => now(),
                    ]);
                    $importedCount++;
                }
            }
            
            $message = "Successfully imported {$importedCount} products from URL.";
            if ($skippedCount > 0) {
                $message .= " Skipped {$skippedCount} duplicate products.";
            }
            return redirect()->back()->with('success', $message);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error parsing XML from URL: ' . $e->getMessage());
        }
    }

    public function deleteProduct($vendorId, $productId)
    {
        $brand = Brand::findOrFail($vendorId);
        $product = $brand->products()->findOrFail($productId);
        $product->delete();
        return redirect()->back()->with('success', 'Product deleted successfully.');
    }

    public function adminProducts(Request $request)
    {
        $query = \App\Models\Product::with(['brand', 'category']);

        // Tab filter: live products (default) vs hidden bucket.
        // Hidden products are kept around (not deleted) but separated so they
        // don't clutter the main triage view. ?tab=hidden flips the view.
        $tab = $request->get('tab', 'live');
        if ($tab === 'hidden') {
            $query->where('hidden', true);
        } else {
            $query->where(function ($q) {
                $q->where('hidden', false)->orWhereNull('hidden');
            });
        }

        // Counts for the tab badges — computed before brand/category/missing
        // filters so the badges always show the total in each bucket.
        $liveCount = \App\Models\Product::where(function ($q) {
            $q->where('hidden', false)->orWhereNull('hidden');
        })->count();
        $hiddenCount = \App\Models\Product::where('hidden', true)->count();

        // Filter by brand
        if ($request->has('brand') && $request->brand && $request->brand !== 'all') {
            $query->where('brand_id', $request->brand);
        }
        
        // Filter by category
        if ($request->has('category') && $request->category && $request->category !== 'all') {
            if ($request->category === 'uncategorized') {
                // Products with no category assigned at all (NULL FK) — these
                // are the ones a VA needs to triage.
                $query->whereNull('product_category_id');
            } else {
                $query->where('product_category_id', $request->category);
            }
        }

        // Filter by product_type (VA cleanup helper — e.g. show all "Other"
        // rows so they can be retyped). Special "__none__" surfaces rows with
        // no type set at all.
        if ($request->has('type') && $request->type && $request->type !== 'all') {
            if ($request->type === '__none__') {
                $query->where(function ($q) {
                    $q->whereNull('product_type')->orWhere('product_type', '');
                });
            } else {
                $query->where('product_type', $request->type);
            }
        }

        // Filter by size_mg (exact match). "__none__" = rows without a size.
        if ($request->has('size') && $request->size && $request->size !== 'all') {
            if ($request->size === '__none__') {
                $query->where(function ($q) {
                    $q->whereNull('size_mg')->orWhere('size_mg', '');
                });
            } else {
                $query->where('size_mg', $request->size);
            }
        }

        // Filter by completeness (VA triage helper)
        $missing = $request->get('missing', 'all');
        if ($missing === 'category') {
            $query->whereNull('product_category_id');
        } elseif ($missing === 'type') {
            $query->where(function ($q) {
                $q->whereNull('product_type')->orWhere('product_type', '');
            });
        } elseif ($missing === 'size') {
            $query->where(function ($q) {
                $q->whereNull('size_mg')->orWhere('size_mg', '');
            });
        } elseif ($missing === 'both') {
            $query->whereNull('product_category_id')
                  ->where(function ($q) {
                      $q->whereNull('size_mg')->orWhere('size_mg', '');
                  });
        }
        
        // Search functionality
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")                  
                  ->orWhereHas('brand', function ($brandQuery) use ($search) {
                      $brandQuery->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('category', function ($categoryQuery) use ($search) {
                      $categoryQuery->where('name', 'like', "%{$search}%");
                  });
            });
        }
        
        // Sorting
        $sortBy = $request->get('sort_by', '');
        $sortType = $request->get('sort_type', 'desc');
        
        // Validate sortType
        $sortType = strtolower($sortType) === 'asc' ? 'asc' : 'desc';
        
        // Handle vendor_name sorting (requires join)
        if ($sortBy === 'vendor_name') {
            $query->join('brands', 'products.brand_id', '=', 'brands.id')
                  ->orderBy('brands.name', $sortType)
                  ->select('products.*')
                  ->distinct(); // Prevent duplicate counting
        } else {
            // Validate sortBy - if empty or invalid, default to 'id'
            $allowedSortColumns = ['id', 'name', 'price', 'created_at', 'updated_at'];
            if (empty($sortBy) || !in_array($sortBy, $allowedSortColumns)) {
                $sortBy = 'id';
            }
            $query->orderBy($sortBy, $sortType);
        }
        
        // Pagination
        $perPage = (int) $request->get('per_page', 100);
        // Cap so a bad ?per_page=99999 can't accidentally load the whole catalog
        if ($perPage < 1 || $perPage > 500) {
            $perPage = 100;
        }
        $products = $query->paginate($perPage)
            ->through(function ($product) {
                // If discount_price exists, price is original and discount_price is sale price
                // Frontend expects: price = sale price, original_price = original price
                $salePrice = $product->discount_price ? $product->discount_price : $product->price;
                $originalPrice = $product->discount_price ? $product->price : null;
                
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'display_name' => $product->display_name,
                    'slug' => \Str::slug($product->name),
                    'price' => $salePrice,
                    'original_price' => $originalPrice,
                    'image_url' => $product->image_url,
                    'hidden' => (bool) ($product->hidden ?? false),
                    'product_type' => $product->product_type,
                    'is_encyclopedia_thumb' => (bool) ($product->is_encyclopedia_thumb ?? false),
                    'is_peptide_thumb' => (bool) ($product->is_peptide_thumb ?? false),
                    'featured' => (bool) ($product->featured ?? false),
                    'lab_tested' => (bool) ($product->lab_tested ?? false),
                    'first_timer_deals' => (bool) ($product->first_timer_deals ?? false),
                    'auto_update' => (bool) ($product->auto_update ?? false),
                    'purity' => $product->purity,
                    'brand_id' => $product->brand_id,
                    'vendor_id' => $product->brand_id,
                    'vendor_name' => $product->brand ? $product->brand->name : '-',
                    'brand_name' => $product->brand ? $product->brand->name : '-',
                    'product_category_id' => $product->product_category_id,
                    'category_id' => $product->product_category_id,
                    'category_name' => $product->category ? $product->category->name : '-',
                    'rating' => round($product->rating_average ?? 0, 1),
                    'review_count' => $product->rating_count ?? 0,
                    'size_mg' => $product->size_mg,
                    'dosage' => $product->size_mg,
                    'seo_page_title' => $product->seo_page_title,
                    'seo_description' => $product->seo_description,
                    'seo_og_title' => $product->seo_og_title,
                    'seo_og_description' => $product->seo_og_description,
                    'seo_og_image' => $product->seo_og_image,
                ];
            });
        // Get brands and categories for filters
        $brands = Brand::orderBy('name')
            ->get()
            ->map(function ($brand) {
                return [
                    'id' => $brand->id,
                    'name' => $brand->name,
                ];
            });

        $categories = \App\Models\ProductCategory::where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function ($category) {
                return [
                    'id' => $category->id,
                    'name' => $category->name,
                ];
            });

        // Distinct sizes currently in use, sorted with the "size feels" order
        // (number first) — powers the Size filter dropdown so admins only see
        // sizes that actually exist in the DB rather than every option.
        $sizes = \App\Models\Product::whereNotNull('size_mg')
            ->where('size_mg', '!=', '')
            ->distinct()
            ->orderByRaw('CAST(size_mg AS DECIMAL(10,3)) ASC, size_mg ASC')
            ->pluck('size_mg')
            ->values();

        return \Inertia\Inertia::render('Admin/Products', [
            'products' => $products,
            'brands' => $brands,
            'categories' => $categories,
            'sizes' => $sizes,
            'tab' => $tab,
            'live_count' => $liveCount,
            'hidden_count' => $hiddenCount,
            'filters' => [
                'brand' => $request->get('brand', 'all'),
                'category' => $request->get('category', 'all'),
                'type' => $request->get('type', 'all'),
                'size' => $request->get('size', 'all'),
                'missing' => $missing,
                'search' => $request->get('search', ''),
            ],
        ]);
    }

    /**
     * Import products from the vendor's shop_url (WooCommerce shop page scraping)
     */
    public function importFromShopUrl(Request $request, $id)
    {
        $brand = Brand::findOrFail($id);
        $settings = $brand->vendorSetting;
        $shopUrl = $settings ? $settings->shop_url : null;
        $settings_id = $settings ? $settings->id : null;
        if (!$shopUrl) {
            return redirect()->back()->with('error', 'Shop URL is not set for this vendor.');
        }
        try {
            if (strpos($shopUrl, 'trueaminos.com/category/peptides') !== false) {
                $products = $this->runPythonScraper($shopUrl, 'script2.py');
                $api_route = 'python';
            } else {
                $data = $this->fetchProducts($shopUrl);
                $products = $data['products'];
                $api_route = $data['api_route'];
            }
            
            $importedCount = 0;
            $skippedCount = 0;
            $updatedCount = 0;

            DB::beginTransaction();

            // dd($products);
            // return;

            foreach ($products as $productData) {
                $existing = $brand->products()->where('product_url', $productData['product_url'])->first();                
                
                // Map stock availability
                $availability = 'in_stock';
                if (isset($productData['is_in_stock']) && !$productData['is_in_stock']) {
                    $availability = 'out_of_stock';
                } elseif (isset($productData['is_on_backorder']) && $productData['is_on_backorder']) {
                    $availability = 'pre_order';
                }
               
                $productFields = [
                    'name' => $productData['name'],
                    'description' => $productData['description'] ?? null,
                    'price' => $productData['price'],
                    'discount_price' => $productData['discount_price'],
                    'second_price' => $productData['second_price'],
                    'size_mg' => $productData['size_mg'] ?? null,
                    'availability' => $availability,
                    'status' => 'active',
                    'product_url' => $productData['product_url'],
                    'brand_id' => $brand->id,
                    // Read from the vendor's store just now; /coupon/{slug}
                    // dates prices from this column.
                    'last_scraped_at' => now(),
                ];

                // Use original image URL
                if (!empty($productData['image_url'])) {
                    $productFields['image_url'] = $productData['image_url'];
                }
                
                if ($existing) {
                    // Only update if auto_update is enabled
                    if ($existing->auto_update) {
                    // Don't update the name for existing products
                    unset($productFields['name']);
                    $existing->update($productFields);
                    $updatedCount++;
                    } else {
                        // Skip updating this product because auto_update is false
                        $skippedCount++;
                        continue;
                    }
                } else {
                    // Find similar category or create new one
                    $category = null;
                    if (!empty($productData['category_name'])) {
                        // First, try to find a similar category
                        $categoryName = $productData['category_name'];
                        $categoryNameLower = strtolower($categoryName);
                        
                        // First, check if a category with this exact slug already exists (check ALL categories, not just active)
                        $baseSlug = Str::slug($categoryName);
                        $existingCategory = ProductCategory::where('slug', $baseSlug)->first();
                        
                        if ($existingCategory) {
                            // Use the existing category
                            $category = $existingCategory;
                        } else {
                            // Search for similar categories by name (case-insensitive, partial match)
                            $similarCategory = ProductCategory::where(function ($query) use ($categoryNameLower) {
                                // Exact match (case-insensitive)
                                $query->whereRaw('LOWER(name) = ?', [$categoryNameLower])
                                    // Contains the category name
                                    ->orWhereRaw('LOWER(name) LIKE ?', ['%' . $categoryNameLower . '%'])
                                    // Category name contains the other name
                                    ->orWhereRaw('? LIKE CONCAT("%", LOWER(name), "%")', [$categoryNameLower]);
                            })
                            ->orderBy('name')
                            ->first();
                            
                            if ($similarCategory) {
                                // Use the similar category found
                                $category = $similarCategory;
                            } else {
                                // No similar category found, create a new one
                                // Let the model's boot method handle unique slug generation
                                $category = ProductCategory::create([
                                    'name' => $categoryName,
                                    'is_active' => true,
                                ]);
                            }
                        }
                    }                   

                    if ($category) {
                        $productFields['product_category_id'] = $category->id;
                    }

                    $product = $brand->products()->create($productFields);
                    $importedCount++;
                    
                    // Log activity for first product imported (to avoid spam)
                    if ($importedCount === 1) {
                        ActivityLogger::productAdded($product->name, $brand->name, $product->id);
                    }
                }
            }
            $message = "Imported {$importedCount} new products from shop URL.";
            if ($updatedCount > 0) {
                $message .= " Updated {$updatedCount} products.";
            }
            if ($skippedCount > 0) {
                $message .= " Skipped {$skippedCount} unchanged products.";
            }
            VendorSetting::where('id', $settings_id)->update(['api_route' => $api_route]);
            DB::commit();
            return redirect()->back()->with('success', $message);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Product import error: ' . $e->getMessage());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
            return redirect()->back()->with('error', 'Error importing products: ' . $e->getMessage());
        }
    }

    private function fetchProducts($shopUrl)
    {
        $client = new \GuzzleHttp\Client(['timeout' => 60, 'headers' => [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36'
        ]]);
        $products = [];
        $page = 1;
        $perPage = 100;
        $data = [];
        do {
            $shopUrl = rtrim($shopUrl, '/');
            $api_route = 'normal';
            $apiUrl = "$shopUrl/wp-json/wc/store/v1/products?per_page=$perPage&page=$page";
            $response = null;
            \Log::info('Fetching products from API', ['url' => $apiUrl, 'route' => 'normal']);
            try {
                $response = $client->get($apiUrl);
            } catch (\Exception $e) {
                \Log::info('API Request Failed', ['message' => $e->getMessage(), 'url' => $apiUrl]);
                $statusCode = $e->getCode();
                \Log::info('API Request Status Code', ['status_code' => $statusCode]);

                if ($statusCode == 403) {
                    \Log::info('403 Forbidden - Using proxy', ['url' => $apiUrl]);
                    $proxytoken = 'e3980c24459441efbc4ca2d232d91e7663bfa3d6897';
                    $encodedUrl = urlencode($apiUrl);
                    $url = "https://api.scrape.do/?token=$proxytoken&url=$encodedUrl";
                    \Log::info('Using proxy URL', ['proxy_url' => $url]);
                    try {
                        $response = $client->get($url);
                        $api_route = 'proxy';
                    } catch (\Exception $e) {
                        $statusCode = $e->getCode();
                        \Log::info('Proxy request failed', ['status_code' => $statusCode, 'message' => $e->getMessage()]);
                    }
                }
            }

            if(!$response) {
                return [
                    'products' => [],
                    'api_route' => 'nothing',
                ];
            }
          
            $data = json_decode((string)$response->getBody(), true);
            if (!is_array($data) || empty($data)) {
                break;
            }
            
            foreach ($data as $item) {
                // Check categories - if product has "peptide" category, always include it
                // Otherwise, skip if it has disallowed categories
                $categories = $item['categories'] ?? [];
                if (!empty($categories) && is_array($categories)) {
                    // First, check if product has a peptide category - if yes, always include it
                    $hasPeptideCategory = false;
                    foreach ($categories as $cat) {
                        $catName = strtolower($cat['name'] ?? '');
                        $catSlug = strtolower($cat['slug'] ?? '');
                        if (strpos($catName, 'peptide') !== false || strpos($catSlug, 'peptide') !== false) {
                            $hasPeptideCategory = true;
                            break;
                        }
                    }
                    
                    // If it has a peptide category, include it (don't check disallowed)
                    if (!$hasPeptideCategory) {
                        // If no peptide category, check for disallowed categories
                        $hasDisallowedCategory = false;
                        $disallowCategorieNames = [
                            'ebook',
                            'e-book',
                            'book',
                            'guide',
                            'manual',
                            'document',
                            'powder', // for pureawz
                            'capsules', // for pureawz
                            'research-caps', //for pureawz
                            'research-powders',
                            'stack-tablets',
                            'discounted',
                            'merchandise',
                            'supplementary',
                            'injectables',
                            'additions',
                        ];

                        foreach ($categories as $cat) {
                            $catName = strtolower($cat['name'] ?? '');
                            $catSlug = strtolower($cat['slug'] ?? '');
                            
                            // Check if category name or slug contains any disallowed name
                            foreach ($disallowCategorieNames as $disallowCategoryName) {
                                if (strpos($catName, $disallowCategoryName) !== false || strpos($catSlug, $disallowCategoryName) !== false) {
                                    $hasDisallowedCategory = true;
                                    break 2; // Break out of both loops
                                }
                            }
                        }
                        // Skip this product if it has a disallowed category (and no peptide category)
                        if ($hasDisallowedCategory) {
                            continue;
                        }
                    }
                }
                
                // Extract category name from product name
                // Example: "P21 Peptide 10MG (P021)" -> "P21 Peptide"
                $categoryName = $this->extractCategoryFromProductName($item['name'] ?? '');
                
                // Extract size from name or attributes
                $sizeMg = $this->extractSizeFromProduct($item);
                
                // Price conversion (cents to dollars)
                $price = isset($item['prices']['regular_price']) ? ((float)$item['prices']['regular_price'] / 100) : null;
                $discount_price = (isset($item['on_sale']) && $item['on_sale'] && isset($item['prices']['sale_price']))
                    ? ((float)$item['prices']['sale_price'] / 100)
                    : null;
                
                // Get first image URL
                $imageUrl = null;
                if (!empty($item['images']) && is_array($item['images'])) {
                    $imageUrl = $item['images'][0]['src'] ?? null;
                }
                
                // Get description (prefer short_description, fallback to description)
                $description = !empty($item['short_description']) ? $item['short_description'] : ($item['description'] ?? null);
                
                $products[] = [
                    'name' => $item['name'] ?? null,
                    'category_name' => $categoryName,
                    'description' => $description,
                    'price' => $price,
                    'discount_price' => $discount_price,
                    'second_price' => null,
                    'size_mg' => $sizeMg,
                    'image_url' => $imageUrl,
                    'product_url' => $item['permalink'] ?? null,
                    'is_in_stock' => $item['is_in_stock'] ?? false,
                    'is_on_backorder' => $item['is_on_backorder'] ?? false,
                    'stock_availability' => $item['stock_availability'] ?? null,
                ];
            }
            $page++;
        } while (count($data) === $perPage && $page <= 10); // safety limit
        \Log::info('Products fetched', ['count' => count($products)]);
        return [
            'products' => $products,
            'api_route' => $api_route,
        ];
    }


    public function runPythonScraper($shopUrl, $file_name)
    {        

        $pythonBin = dirname(base_path()) . '/venv/bin/python3.12';
        // $pythonScript = dirname(base_path()) . '/pyscripts/test.py';

        $pythonScript = base_path() . '/pyscripts/' . $file_name;

        $escapedUrl = escapeshellarg($shopUrl);

        $command = 'sudo -u devuser ' . $pythonBin . ' ' . escapeshellarg($pythonScript) . ' ' . $escapedUrl . ' 2>&1';

        \Log::info('Running Python scraper', ['command' => $command, 'url' => $shopUrl]);

        $output = shell_exec($command);
        // \Log::info($output);
        $data = json_decode($output, true);
        if (isset($data['error'])) {
            return [];
        }
        return $data['products'];
    }

    /**
     * Extract category name from product name
     * Examples:
     * "Blend: BPC-157 TB-500 Peptide (20MG)" -> "bpc-157 tb-500"
     * "Blend KPV GHK-Cu BPC-157 TB-500" -> "kpv ghk-cu bpc-157 tb-500"
     * "P21 Peptide 10MG (P021)" -> "p21"
     * "BPC-157 Peptide (10MG) (Copy)" -> "bpc-157"
     * "Pack: Epitalon + Thymalin" -> "epitalon + thymalin"
     * "FOXO4-DRI Peptide (10MG)" -> "foxo4-dri"
     * "FOXO4-DRI Peptide 10MG" -> "foxo4-dri"
     * 
     * @param string $productName
     * @return string
     */
    private function extractCategoryFromProductName($productName)
    {
        if (empty($productName)) {
            return 'uncategorized';
        }
        
        $name = $productName;
        
        // Remove prefixes like "Blend:", "Blend ", "Pack:", "Pack ", "Powder:", "Powder " (with or without colon)
        $name = preg_replace('/^(Blend|Pack|Powder)[:\s]+/i', '', $name);
        
        // Remove size patterns (e.g., "10MG", "20MG", "30MG", "400MG/ML", "250mcg", "10ml", "10 ml") - can be in parentheses or standalone
        $name = preg_replace('/\s*\(?\s*\d+(?:\.\d+)?\s*(?:MG|mcg|ML|ml)(?:\/ML)?\s*\)?\s*/i', ' ', $name);
        
        // Handle parenthetical content
        // Remove codes like "(P021)" and indicators like "(Copy)"
        $name = preg_replace('/\s*\(P\d+\)\s*/i', ' ', $name); // Remove codes like (P021)
        $name = preg_replace('/\s*\(Copy\)\s*/i', ' ', $name); // Remove (Copy)
        $name = preg_replace('/\s*\(\d+(?:\.\d+)?\s*(?:MG|mcg|ML|ml)\)\s*/i', ' ', $name); // Remove size in parentheses like (10MG) or (10ml)
        $name = preg_replace('/\s*\(\d+\s*ct\)\s*/i', ' ', $name); // Remove count patterns like (100 ct)
        
        // Remove standalone count patterns like "100 ct" (not in parentheses)
        $name = preg_replace('/\s*\d+\s*ct\s*/i', ' ', $name);
        
        // Extract descriptive content from parentheses (e.g., "(No DAC)" -> "No DAC")
        $name = preg_replace_callback('/\s*\(([^)]+)\)\s*/', function($matches) {
            $content = trim($matches[1]);
            // Only keep if it looks like descriptive text (not just numbers or codes)
            if (preg_match('/[a-zA-Z]/', $content) && !preg_match('/^\d+(?:MG|ML|ml)$/i', $content)) {
                return ' ' . $content . ' ';
            }
            return ' ';
        }, $name);
        
        // Remove "Peptide" word (case insensitive)
        $name = preg_replace('/\s+Peptide\s*/i', ' ', $name);
        $name = preg_replace('/\s+Peptide\s*$/i', '', $name);
        
        // Remove "Capsules" and similar words (case insensitive)
        $name = preg_replace('/\s+Capsules?\s*/i', ' ', $name);
        $name = preg_replace('/\s+Capsules?\s*$/i', '', $name);
        
        // Remove "Water" word (case insensitive) - e.g., "bacteriostatic water 10 ml" -> "bacteriostatic"
        $name = preg_replace('/\s+Water\s*/i', ' ', $name);
        $name = preg_replace('/\s+Water\s*$/i', '', $name);
        
        // Remove "Blend" word (case insensitive) - e.g., "sermorelin ghrp-6 blend" -> "sermorelin ghrp-6"
        // Note: We already removed "Blend:" prefix, but need to remove standalone "blend" anywhere
        $name = preg_replace('/\s+Blend\s*/i', ' ', $name);
        $name = preg_replace('/\s+Blend\s*$/i', '', $name);

        $name = preg_replace('/\s+Tablets\s*/i', ' ', $name);
        $name = preg_replace('/\s+Tablets\s*$/i', '', $name);

        // Replace "+" with space (e.g., "BAM-15 + SLU-PP-332" -> "BAM-15 SLU-PP-332")
        $name = preg_replace('/\s*\+\s*/', ' ', $name);
        
        // Clean up whitespace
        $name = trim($name);
        
        // If empty after cleaning, return uncategorized
        if (empty($name)) {
            return 'uncategorized';
        }
        
        // Convert to lowercase as requested
        $name = strtolower($name);
        
        return $name;
    }

    /**
     * Extract size in MG from product data
     * 
     * @param array $item Product data from API
     * @return float|null
     */
    private function extractSizeFromProduct($item)
    {
        // First, try to get from attributes (Weight attribute)
        if (isset($item['attributes']) && is_array($item['attributes'])) {
            foreach ($item['attributes'] as $attribute) {
                if (isset($attribute['name']) && 
                    (stripos($attribute['name'], 'weight') !== false || 
                     stripos($attribute['name'], 'size') !== false)) {
                    if (isset($attribute['terms']) && is_array($attribute['terms']) && !empty($attribute['terms'])) {
                        $term = $attribute['terms'][0]['name'] ?? null;
                        if ($term) {
                            // Extract number from "20MG" or "20 MG"
                            if (preg_match('/(\d+(?:\.\d+)?)\s*MG/i', $term, $matches)) {
                                return (float) $matches[1];
                            }
                        }
                    }
                }
            }
        }
        
        // Second, try to extract from product name
        // Example: "P21 Peptide 10MG (P021)" -> 10
        if (isset($item['name'])) {
            if (preg_match('/(\d+(?:\.\d+)?)\s*MG/i', $item['name'], $matches)) {
                return (float) $matches[1];
            }
        }
        
        // Third, check short_description for weight info
        if (isset($item['short_description'])) {
            if (preg_match('/WEIGHT[^>]*>([^<]+)/i', $item['short_description'], $matches)) {
                $weightText = trim(strip_tags($matches[1]));
                if (preg_match('/(\d+(?:\.\d+)?)\s*MG/i', $weightText, $sizeMatches)) {
                    return (float) $sizeMatches[1];
                }
            }
        }
        
        return null;
    }

    /**
     * Auto-create or update a ScrapingConfig when vendor integration settings change.
     */
    public function discoverProducts($id)
    {
        $brand = Brand::with('vendorSetting')->findOrFail($id);
        $storeUrl = $brand->vendorSetting->shop_url ?? null;

        if (!$storeUrl) {
            return back()->with('error', 'Store URL required. Set it in the Integration tab.');
        }

        \App\Jobs\DiscoverProductsJob::dispatch($brand, $storeUrl);
        return back()->with('success', 'Product discovery started! Products will appear in the Products tab shortly.');
    }

    public function triggerScrape($id)
    {
        $brand = Brand::with('vendorSetting')->findOrFail($id);
        $config = ScrapingConfig::where('vendor_id', $brand->id)->orderBy('id')->first();

        if (!$config) {
            // Auto-create config
            $vs = $brand->vendorSetting;
            $config = ScrapingConfig::create([
                'vendor_id' => $brand->id,
                'vendor_name' => $brand->name,
                'type' => $vs && $vs->api_platform === 'woocommerce' ? 'woo_api' : 'page_scrape',
                'store_url' => $vs->shop_url ?? '',
                'products_url' => $vs->shop_url ?? '',
                'enabled' => true,
                'frequency' => 'daily',
                'auto_promote' => true,
            ]);
        }

        if ($config->type === 'woo_api') {
            $creds = $config->auth_credentials ?? [];
            if (empty($creds['consumer_key']) || empty($creds['consumer_secret'])) {
                return back()->with('error', 'WooCommerce API keys required. Add consumer key and secret in Integration tab.');
            }
        }

        // Once a day per vendor (VendorSyncLimit): say so rather than queue
        // a run that would send nothing.
        $wait = \App\Support\VendorSyncLimit::waitMessage(\App\Support\VendorSyncLimit::keyForConfig($config), $brand->name);
        if ($wait !== null) {
            return back()->with('error', $wait);
        }

        // A config with its own importer (WooCommerce, JSON-LD, JSON feed,
        // Medusa, BigCommerce) runs it; anything else refreshes the pages
        // of the products we already list.
        dispatch($config->dedicatedIngestJob() ?? new \App\Jobs\RunPageScraperJob($config));

        return back()->with('success', 'Scrape triggered! Check back in a minute for results.');
    }

    protected function syncScrapingConfig(Brand $brand, VendorSetting $settings, bool $keyEntered = false, ?string $secret = null): void
    {
        $typeMap = [
            'woocommerce' => 'woo_api',
            'page_scrape' => 'page_scrape',
            'medusa' => 'page_scrape', // until we build a dedicated Medusa adapter
            'shopify' => 'page_scrape', // until we build a dedicated Shopify adapter
            'custom' => 'page_scrape',
        ];

        $type = $typeMap[$settings->api_platform] ?? 'page_scrape';

        // Keep a dedicated importer. The platform dropdown has no entry for
        // JSON-LD, JSON feeds or BigCommerce and maps Medusa to the page
        // scraper, so every save of the vendor form turned those configs
        // back into a page scrape of the homepage (Capital Precision Labs,
        // 24 Nov 2026). Choosing WooCommerce switches to its REST API only
        // when a key or secret is typed in this save: a key saved long ago
        // turned a feed or store connected since back into the REST API,
        // which then failed with the old key (Forge Performance, Dec 2026).
        $dedicated = [
            ScrapingConfig::TYPE_JSON_LD,
            ScrapingConfig::TYPE_WOO_STORE,
            ScrapingConfig::TYPE_JSON_FEED,
            ScrapingConfig::TYPE_MEDUSA_STORE,
            ScrapingConfig::TYPE_BIGCOMMERCE,
        ];
        $switchesToWooApi = $type === 'woo_api' && !empty($settings->api_key) && ($keyEntered || $secret !== null);
        if (!$switchesToWooApi
            && ScrapingConfig::where('vendor_id', $brand->id)->whereIn('type', $dedicated)->exists()) {
            return;
        }

        $config = ScrapingConfig::updateOrCreate(
            ['vendor_id' => $brand->id],
            [
                'vendor_name' => $brand->name,
                'type' => $type,
                'store_url' => $settings->shop_url,
                'products_url' => $settings->shop_url,
                'enabled' => true,
                'frequency' => 'daily',
                'auto_promote' => true,
            ]
        );

        // For WooCommerce, store API key as consumer_key in auth_credentials:
        // a key typed in this save, or the stored key on a config created
        // just now. The stored key can be older than the pair the vendor
        // reconnected with (plugin, vendor dashboard), and copying it back
        // over that pair breaks the integration with a 401. A secret typed
        // in this save goes with it as consumer_secret; the form had no box
        // for it, so a key a vendor sent us ran with the old secret.
        if ($settings->api_platform === 'woocommerce' && $settings->api_key
            && ($keyEntered || $secret !== null || $config->wasRecentlyCreated)) {
            $creds = $config->auth_credentials ?? [];
            if ($keyEntered || $config->wasRecentlyCreated) {
                $creds['consumer_key'] = $settings->api_key;
            }
            if ($secret !== null) {
                $creds['consumer_secret'] = $secret;
            }
            $config->auth_credentials = $creds;
            $config->save();
        }
    }

    /**
     * Apply a temporary coupon boost to a vendor. Julia uses this to
     * launch limited-time promos (e.g. "END OF SUMMER SALE 35% OFF")
     * without having to remember to change the % back afterward — the
     * RevertExpiredCouponBoosts scheduler auto-restores when the
     * expiry passes. Backend logic lives in VendorSetting::applyCouponBoost.
     */
    public function applyCouponBoost(Request $request, int $id)
    {
        $brand = Brand::findOrFail($id);
        $validated = $request->validate([
            'boost_percent' => 'required|numeric|min:1|max:90',
            'starts_at' => 'nullable|date',
            // "In the future" is checked below, once the time is read as
            // ET. after:now read it as UTC and refused ends a few hours out.
            'expires_at' => 'required|date',
            // Optional code swap — Hydro Research's affiliate-only
            // Monday code, per Julia Sep 18. Blank = keep the standard.
            'boost_code' => 'nullable|string|max:64',
        ]);
        $settings = $brand->vendorSetting;
        if (!$settings) {
            return back()->with('error', 'This vendor has no settings row.');
        }

        // Colin/Julia Sep 22 — admin datetime-local inputs are parsed
        // as America/New_York (EST/EDT auto-handled) so what Julia
        // types matches what runs. Was: parsed as UTC because
        // app.timezone = UTC, so a boost set to "11:59 PM" actually
        // expired at 7:59 PM ET — 4 hours early.
        $adminTz = new \DateTimeZone('America/New_York');
        $startsAt = !empty($validated['starts_at'])
            ? new \DateTimeImmutable($validated['starts_at'], $adminTz)
            : null;
        $expiresAt = new \DateTimeImmutable($validated['expires_at'], $adminTz);

        if ($expiresAt <= now()) {
            return back()->withErrors(['expires_at' => 'End must be in the future.']);
        }
        if ($startsAt && $startsAt >= $expiresAt) {
            return back()->withErrors(['starts_at' => 'Start must be before end.']);
        }

        $settings->applyCouponBoost(
            (float) $validated['boost_percent'],
            $startsAt,
            $expiresAt,
            !empty($validated['boost_code']) ? strtoupper(trim($validated['boost_code'])) : null
        );

        $msg = $startsAt && $startsAt > now()
            ? 'Coupon boost scheduled — activates at ' . $validated['starts_at']
            : 'Coupon boost active — auto-reverts at ' . $validated['expires_at'];
        return back()->with('success', $msg);
    }

    /**
     * Colin PMAP Sep 16 — Julia needs to force-grant cGMP / 7x-Tested
     * badges directly from the vendor edit page when she has proof
     * out-of-band (email from vendor, phone verification, previous
     * doc she already reviewed). Bypasses the vendor-upload flow —
     * creates or approves a VendorCertificationClaim without a
     * document.
     */
    public function setCertificationBadge(Request $request, int $id)
    {
        $brand = Brand::findOrFail($id);
        $validated = $request->validate([
            'type' => 'required|string|in:' . implode(',', \App\Models\VendorCertificationClaim::TYPES),
            'granted' => 'required|boolean',
        ]);

        $claim = \App\Models\VendorCertificationClaim::firstOrNew([
            'brand_id' => $brand->id,
            'type' => $validated['type'],
        ]);

        if ($validated['granted']) {
            $claim->status = \App\Models\VendorCertificationClaim::STATUS_APPROVED;
            $claim->admin_notes = trim(($claim->admin_notes ? $claim->admin_notes . "\n" : '') . 'Admin-granted (no doc) at ' . now()->toIso8601String());
            $claim->verified_at = now();
            $claim->verified_by_user_id = $request->user()?->id;
            $claim->save();
            return back()->with('success', "Granted {$claim->label()} for {$brand->name}.");
        }

        // Revoking. Delete the claim outright — vendor can re-submit
        // via the upload flow if they still have it.
        if ($claim->exists) {
            $claim->delete();
        }
        return back()->with('success', "Revoked {$validated['type']} for {$brand->name}.");
    }

    /**
     * Cancel a boost early: a running one puts the vendor's own coupon
     * back at once, a scheduled one is dropped. Used to accept running
     * boosts only, so "Cancel schedule" left the schedule in place.
     */
    public function cancelCouponBoost(int $id)
    {
        $brand = Brand::findOrFail($id);
        $settings = $brand->vendorSetting;
        if (!$settings || !$settings->couponBoostInFlight()) {
            return back()->with('error', 'No boost to cancel.');
        }
        $wasScheduled = $settings->couponBoostScheduled();
        $settings->endCouponBoost();
        $settings->save();

        return back()->with('success', $wasScheduled
            ? 'Scheduled boost cancelled.'
            : 'Coupon boost cancelled. The vendor\'s own coupon is back.');
    }
}