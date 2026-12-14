<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Brand;
use App\Models\User;
use App\Models\VendorSetting;
use App\Helpers\ImageHelper;
use App\Services\Catalog\CatalogCheck;
use App\Services\Catalog\CatalogConnect;
use App\Support\PublicUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Illuminate\Support\Facades\Mail;
use App\Mail\VendorWelcomeEmail;
use App\Mail\NewVendorNotification;
use RalphJSmit\Laravel\SEO\Support\SEOData;

class BecomeVendorController extends Controller
{
    /**
     * Show the become a vendor page
     */
    public function index(Request $request)
    {
        $step = $request->get('step', 1);
        $step = max(1, min(4, (int) $step)); // Ensure step is between 1 and 4

        $locations = Location::orderBy('name')->get(['id', 'name']);

        // Generate SEO data
        $seoData = new SEOData(
            title: 'Become a Vendor — Peptidemap',
            description: 'List your peptides on Peptidemap — free during beta. Auto-sync from WooCommerce, Medusa, BigCommerce. Vendor analytics + PMAP coupon integration.',
            url: url('/become-a-vendor'),
        );
        session(['page_seo_data' => $seoData]);

        return Inertia::render('Frontend/BecomeVendor', [
            'step' => $step,
            'locations' => $locations,
        ]);
    }

    /**
     * Store vendor registration data
     */
    /**
     * Step 4: "Can we read your products?" Checks the store address or
     * product list link the applicant gives (CatalogCheck) and shows what
     * we found, or why not and what they can do. A found result is kept on
     * the server; the form sends its token with the signup.
     *
     * Public, so limited: 6 a minute (route), 20 an hour per visitor, and
     * 30 an hour per website checked.
     */
    public function checkStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'url' => 'required|string|max:1000',
            'key' => 'nullable|string|max:500',
        ]);

        $visitor = 'catalog-check:ip:'.$request->ip();
        $site = 'catalog-check:host:'.strtolower((string) parse_url((string) PublicUrl::normalize($validated['url']), PHP_URL_HOST));
        if (RateLimiter::tooManyAttempts($visitor, 20) || RateLimiter::tooManyAttempts($site, 30)) {
            return response()->json(['message' => 'Too many checks in the last hour. Try again later, or continue without the check.'], 429);
        }
        RateLimiter::hit($visitor, 3600);
        RateLimiter::hit($site, 3600);

        $result = (new CatalogCheck())->run($validated['url'], $validated['key'] ?? null);
        $token = CatalogCheck::remember($result, $this->checkScope($request));

        return response()->json(CatalogCheck::forBrowser($result, $token));
    }

    /** A check made on this signup is used by this signup only. */
    private function checkScope(Request $request): string
    {
        return 'signup:'.$request->session()->getId();
    }

    public function store(Request $request)
    {
        // Every Business Info section is required on the full signup form
        // (Colin, Nov 19 2026: vendors were onboarding with empty
        // profiles). The page sends signupForm=full; the shorter invitation
        // form at join.peptidemap.com posts here without it and keeps the
        // older optional rules. Minimums mirror BecomeVendor.vue STEP3_MIN.
        $full = $request->input('signupForm') === 'full';
        $text = fn (int $min, int $max) => $full
            ? ['required', 'string', "min:{$min}", "max:{$max}"]
            : ['nullable', 'string', "max:{$max}"];

        $validated = $request->validate([
            // Step 1: Company Information
            'companyName' => 'required|string|min:2|max:255',
            'website' => ['required', 'url:http,https', 'max:255'],
            'yearEstablished' => 'nullable|integer|min:1800|max:' . date('Y'),
            'country' => 'required|exists:locations,id',
            'shipsToIds' => 'nullable|array',
            'shipsToIds.*' => 'integer|exists:locations,id',

            // Step 2: Contact Details
            'fullName' => 'required|string|min:2|max:255',
            'email' => 'required|email:rfc,dns|max:255|unique:users,email',
            'phone' => 'nullable|string|max:50',
            // Colin PMAP Sep 22 — split the Contact step into private
            // (Julia's use: fullName/email/phone) and public customer
            // support (storefront-facing). Fall back to the login email
            // when the vendor leaves the support field blank.
            'supportEmail' => 'nullable|email|max:255',
            'supportPhone' => 'nullable|string|max:50',
            'supportUrl' => 'nullable|url:http,https|max:512',
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
                'regex:/[a-z]/',     // lowercase
                'regex:/[A-Z]/',     // uppercase
                'regex:/[0-9]/',     // number
            ],

            // Step 3 + 4: Business Info + REST API credentials.
            // API keys are required UNLESS the vendor explicitly opts out via
            // refuseApiAccess=true (in which case manual mode is used).
            'connectionMethod' => 'nullable|string|in:woocommerce,api_key,auto_scrape,manual',
            'refuseApiAccess' => 'nullable|boolean',
            // A store check that found the products (step 4, Dec 2026)
            // stands in for the keys.
            'apiConsumerKey' => ['nullable', 'required_without_all:refuseApiAccess,catalogCheckToken', 'string', 'min:10', 'max:255', 'starts_with:ck_'],
            'apiConsumerSecret' => ['nullable', 'required_without_all:refuseApiAccess,catalogCheckToken', 'string', 'min:10', 'max:255', 'starts_with:cs_'],
            'catalogCheckToken' => 'nullable|string|max:64',
            'productCount' => [$full ? 'required' : 'nullable', 'string', 'max:50'],
            'companyDescription' => $text(50, 2000),
            'paymentMethods' => $full ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'paymentMethods.*' => VendorSetting::paymentMethodRule(),
            // Character limits mirror the client-side counters in
            // BecomeVendor.vue (LIMITS constant). Kept slightly generous
            // server-side so trailing whitespace doesn't reject a valid
            // payload the UI accepted.
            'tagline' => $text(10, 160),
            'shippingInformation' => $text(20, 400),
            'returnPolicy' => $text(20, 400),
            // Colin PMAP Sep 30 (#7): manufacturing + testing prose
            // now collected in onboarding step 3 instead of only
            // post-approval.
            'manufacturingNotes' => $text(20, 2000),
            'independentTestingNotes' => $text(20, 2000),
            'businessHours' => 'nullable|string|max:200',
            'businessHoursJson' => $full
                ? ['required', 'array', function (string $attribute, mixed $value, \Closure $fail) {
                    foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $day) {
                        if (! empty($value[$day]['open']) && ! empty($value[$day]['close'])) {
                            return;
                        }
                    }
                    $fail('Set your business hours: at least one open day, or 24/7.');
                }]
                : ['nullable', 'array'],
            'usps' => $full ? ['required', 'array', 'min:1', 'max:12'] : ['nullable', 'array', 'max:12'],
            'usps.*' => 'string|max:32',
            'uniqueSellingPoints' => 'nullable|string|max:800',
            // Logo: accept PNG/JPG/JPEG/WebP/SVG up to 8 MB. Real vendor logos
            // are often 2-5 MB (transparent backgrounds, full-resolution) and
            // the older 2 MB PNG-only rule was bouncing legitimate signups.
            'logoFile' => [$full ? 'required' : 'nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:8192'],
            // External review platform URLs — optional. Fed into
            // ExternalReviewFetcher which populates the trust panel on the
            // vendor's storefront.
            'trustpilotUrl' => 'nullable|url:http,https|max:512',
            'googleReviewsUrl' => 'nullable|url:http,https|max:512',
            'reviewsIoUrl' => 'nullable|url:http,https|max:512',
            'pepreviewproUrl' => 'nullable|url:http,https|max:512',
        ], [
            'password.regex' => 'Password must include at least one uppercase, one lowercase, and one number.',
            'apiConsumerKey.starts_with' => 'Consumer Key must start with "ck_".',
            'apiConsumerSecret.starts_with' => 'Consumer Secret must start with "cs_".',
            'website.url' => 'Please enter a valid URL starting with http:// or https://.',
            'email.email' => 'Please enter a valid email address.',
            'logoFile.mimes' => 'Logo must be a PNG, JPG, WebP, or SVG file.',
            'logoFile.max' => 'Logo file is too large. Please use a file under 8 MB.',
            'companyDescription.max' => 'Company description is too long (2,000 character limit).',
            'shippingInformation.max' => 'Shipping information is too long (400 character limit).',
            'returnPolicy.max' => 'Return policy is too long (400 character limit).',
            'uniqueSellingPoints.max' => 'Unique selling points is too long (800 character limit).',
            // Business Info requirements; same wording as the signup page.
            'productCount.required' => 'Choose how many products you sell.',
            'tagline.required' => 'Tagline is required.',
            'tagline.min' => 'Tagline needs at least 10 characters.',
            'companyDescription.required' => 'Company description is required.',
            'companyDescription.min' => 'Company description needs at least 50 characters.',
            'paymentMethods.required' => 'Pick at least one payment method.',
            'paymentMethods.min' => 'Pick at least one payment method.',
            'shippingInformation.required' => 'Shipping information is required.',
            'shippingInformation.min' => 'Shipping information needs at least 20 characters.',
            'returnPolicy.required' => 'Return policy is required.',
            'returnPolicy.min' => 'Return policy needs at least 20 characters.',
            'manufacturingNotes.required' => 'Manufacturing is required.',
            'manufacturingNotes.min' => 'Manufacturing needs at least 20 characters.',
            'independentTestingNotes.required' => 'Independent testing is required.',
            'independentTestingNotes.min' => 'Independent testing needs at least 20 characters.',
            'businessHoursJson.required' => 'Set your business hours: at least one open day, or 24/7.',
            'usps.required' => 'Pick at least one selling point.',
            'usps.min' => 'Pick at least one selling point.',
            'logoFile.required' => 'Upload your logo.',
        ]);

        // What the store check on step 4 found, kept on the server under
        // its token. Keys typed on the step win over it.
        $foundCatalog = null;
        if (!empty($validated['catalogCheckToken']) && empty($validated['apiConsumerKey'])) {
            $foundCatalog = CatalogCheck::recall($validated['catalogCheckToken'], $this->checkScope($request));
            if ($foundCatalog === null) {
                return back()->withErrors(['catalogCheckToken' => 'Your store check has expired. Check your store again on this step, then submit.'])->withInput();
            }
        }

        try {
            DB::beginTransaction();

            // Check if brand name already exists
            if (Brand::where('name', $validated['companyName'])->exists()) {
                return back()->withErrors(['companyName' => 'This company name is already taken.'])->withInput();
            }

            // Create User account.
            // Vendor email verification is handled by the admin during the
            // approval flow — we don't make applicants verify themselves.
            // email_verified_at is set when admin clicks Approve.
            $user = User::create([
                'name' => $validated['fullName'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => 'vendor',
            ]);

            // Create Brand
            $brand = Brand::create([
                'name' => $validated['companyName'],
                'user_id' => $user->id,
                'is_active' => false, // Inactive until admin approves
            ]);

            // Build description with unique selling points appended
            $description = $validated['companyDescription'] ?? '';
            if (!empty($validated['uniqueSellingPoints'])) {
                if (!empty($description)) {
                    $description .= "\n\nUnique Selling Points:\n" . $validated['uniqueSellingPoints'];
                } else {
                    $description = "Unique Selling Points:\n" . $validated['uniqueSellingPoints'];
                }
            }

            // Create VendorSetting
            $settings = new VendorSetting([
                'brand_id' => $brand->id,
                'location_id' => $validated['country'],
                'description' => $description,
                // Public storefront contact defaults to the account
                // email when the vendor leaves the support-specific
                // field blank (existing behaviour). PMAP Sep 22 split.
                'contact_email' => !empty($validated['supportEmail']) ? $validated['supportEmail'] : $validated['email'],
                'phone_number' => !empty($validated['supportPhone']) ? $validated['supportPhone'] : ($validated['phone'] ?? null),
                'shop_url' => $validated['website'],
                'website' => $validated['website'],
                'founded_year' => !empty($validated['yearEstablished']) ? (int)$validated['yearEstablished'] : null,
                'shipping_info' => $validated['shippingInformation'] ?? null,
                'return_policy' => $validated['returnPolicy'] ?? null,
                'manufacturing_notes' => $validated['manufacturingNotes'] ?? null,
                'independent_testing_notes' => $validated['independentTestingNotes'] ?? null,
                'business_hours' => $validated['businessHours'] ?? null,
                'business_hours_json' => $validated['businessHoursJson'] ?? null,
                'usps' => $validated['usps'] ?? [],
                'payment_methods' => $validated['paymentMethods'] ?? null,
                'tagline' => $validated['tagline'] ?? null,
                'trustpilot_url' => $validated['trustpilotUrl'] ?? null,
                'google_reviews_url' => $validated['googleReviewsUrl'] ?? null,
                'reviews_io_url' => $validated['reviewsIoUrl'] ?? null,
                'pepreviewpro_url' => $validated['pepreviewproUrl'] ?? null,
                'status' => 0, // Inactive until approved
                'approval_status' => 'pending', // Pending approval
                'api_platform' => match ($validated['connectionMethod'] ?? null) {
                    'woocommerce', 'api_key' => 'woocommerce',
                    'auto_scrape' => 'page_scrape',
                    default => null,
                },
            ]);

            // The applicant declined API access. Staff follow up from
            // /admin/applicants, which reads this private column. It used to
            // be a note appended to description, which is public storefront
            // copy on /brand/{slug} and /coupon/{slug}. The column check
            // covers the deploy window before migrate runs.
            if (!empty($validated['refuseApiAccess']) && Schema::hasColumn('vendor_settings', 'api_access_refused_at')) {
                $settings->api_access_refused_at = now();
            }

            // Handle logo upload — accept PNG/JPG/WebP/SVG. PNG/JPG/WebP get
            // converted to WebP for storage savings; SVG is kept as-is since
            // it's already vector. Previously the controller silently dropped
            // anything that wasn't PNG, which is why some signups looked
            // logo-less after submitting.
            if ($request->hasFile('logoFile')) {
                $logoFile = $request->file('logoFile');
                $extension = strtolower($logoFile->getClientOriginalExtension());
                $mimeType = $logoFile->getMimeType();

                $isRaster = in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true)
                    || in_array($mimeType, ['image/png', 'image/jpeg', 'image/webp'], true);
                $isSvg = $extension === 'svg' || $mimeType === 'image/svg+xml';

                if ($isRaster) {
                    try {
                        $logoFilename = ImageHelper::convertToWebP($logoFile, 'vendor_logos');
                        $settings->logo = 'vendor_logos/' . $logoFilename;
                    } catch (\Exception $e) {
                        // WebP conversion failed (lib missing, malformed file).
                        // Fall back to storing the original under a random name
                        // so the vendor's logo still lands somewhere.
                        $safeExt = in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true) ? $extension : 'png';
                        $logoFilename = Str::random(40) . '.' . $safeExt;
                        $logoFile->storeAs('vendor_logos', $logoFilename, 'public');
                        $settings->logo = 'vendor_logos/' . $logoFilename;
                    }
                } elseif ($isSvg) {
                    $logoFilename = Str::random(40) . '.svg';
                    $logoFile->storeAs('vendor_logos', $logoFilename, 'public');
                    $settings->logo = 'vendor_logos/' . $logoFilename;
                }
            }

            $settings->save();

            // Sync ships-to pivot. Falls back to just the HQ country if
            // the vendor didn't multi-select — a US-based vendor who
            // ticked nothing still gets US in ships_to so /brands
            // location filters find them.
            $shipsToIds = $validated['shipsToIds'] ?? [];
            if (empty($shipsToIds) && !empty($validated['country'])) {
                $shipsToIds = [(int) $validated['country']];
            }
            $settings->shipsToLocations()->sync($shipsToIds);

            // Create ScrapingConfig if API keys provided
            if (!empty($validated['apiConsumerKey']) && !empty($validated['apiConsumerSecret'])) {
                \App\Models\ScrapingConfig::create([
                    'vendor_id' => $brand->id,
                    'vendor_name' => $brand->name,
                    'type' => 'woo_api',
                    'store_url' => $validated['website'],
                    'products_url' => $validated['website'],
                    'auth_credentials' => [
                        'consumer_key' => $validated['apiConsumerKey'],
                        'consumer_secret' => $validated['apiConsumerSecret'],
                    ],
                    'enabled' => true,
                    'frequency' => 'daily',
                    'auto_promote' => true,
                ]);
            } elseif ($foundCatalog !== null) {
                // Import from what the store check found.
                CatalogConnect::apply($brand, $foundCatalog);
            }

            DB::commit();

            // Bust the site-wide location dropdown cache so a new vendor's
            // country appears in the header CountrySelector immediately
            // instead of waiting up to 10 min. Keyed to match
            // HandleInertiaRequests::share().
            Cache::forget('site_locations_v2');

            // No email-verification flow for vendors — the admin verifies
            // them manually during the approval step instead.

            // Emails are QUEUED, not sent inline. Previously ->send() blocked
            // the request on Sendlayer's HTTP round-trip x2 which could take
            // 20-30s when their API was slow — long enough to time out nginx
            // and leave applicants stuck on a "Creating…" spinner (JP@Alpha
            // Peptides reported Aug 31 2026). Queue via database driver
            // (QUEUE_CONNECTION=database) — the worker handles the mail
            // seconds later without holding the response.
            $locationName = isset($validated['country']) ? Location::find($validated['country'])?->name : null;
            try {
                Mail::to($validated['email'])->queue(new VendorWelcomeEmail(
                    companyName: $validated['companyName'],
                    email: $validated['email'],
                ));
                Mail::to('info@peptidemap.com')->queue(new NewVendorNotification(
                    brand: $brand,
                    contactEmail: $validated['email'],
                    website: $validated['website'] ?? '',
                    phone: $validated['phoneNumber'] ?? null,
                    country: $locationName,
                    description: $validated['companyDescription'] ?? null,
                ));
            } catch (\Throwable $e) {
                \Log::warning('Failed to queue vendor signup emails', ['brand' => $brand->id, 'error' => $e->getMessage()]);
            }

            // Stash the brand details in session so the confirmation page
            // can show a personalized "thanks" without exposing IDs in URL.
            session([
                'registration_complete' => [
                    'company' => $validated['companyName'],
                    'email' => $validated['email'],
                    'connection_token' => $brand->connection_token,
                    'refused_api' => !empty($validated['refuseApiAccess']),
                    'submitted_at' => now()->toIso8601String(),
                ],
            ]);

            return redirect('/registration-complete');
        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();
            \Log::error('Vendor signup DB exception', [
                'sql_state' => $e->errorInfo[0] ?? null,
                'driver_code' => $e->errorInfo[1] ?? null,
                'message' => $e->getMessage(),
                'email' => $request->input('email'),
                'company' => $request->input('companyName'),
            ]);

            // Map common DB errors to friendly user-facing messages
            $message = 'There was a database error during registration. Please try again or contact support.';
            $errorCode = $e->errorInfo[1] ?? null;

            if ($errorCode === 1062) { // Duplicate entry
                if (str_contains($e->getMessage(), 'users_email_unique') || str_contains($e->getMessage(), 'email')) {
                    return back()->withErrors(['email' => 'This email is already registered.'])->withInput();
                }
                if (str_contains($e->getMessage(), 'brands_slug')) {
                    return back()->withErrors(['companyName' => 'This company name is already taken.'])->withInput();
                }
                $message = 'A duplicate record was detected. Please check your details and try again.';
            }

            return back()->withErrors(['error' => $message])->withInput();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Vendor signup unexpected exception', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'email' => $request->input('email'),
                'company' => $request->input('companyName'),
            ]);

            $userMessage = 'An unexpected error occurred during registration. Our team has been notified — please try again or contact support@peptidemap.com.';

            // Surface the actual message in non-production environments to help debugging
            if (app()->environment(['local', 'staging'])) {
                $userMessage = '[' . app()->environment() . '] ' . $e->getMessage();
            }

            return back()->withErrors(['error' => $userMessage])->withInput();
        }
    }

    /**
     * Confirmation page shown after a successful vendor signup.
     * Reads the company name from session (set by store() above).
     * Direct visits without a session payload bounce back to /become-a-vendor.
     */
    public function complete(Request $request)
    {
        $payload = session('registration_complete');

        if (!$payload || empty($payload['company'])) {
            return redirect('/become-a-vendor');
        }

        // Clear the session payload so a refresh doesn't keep it around
        session()->forget('registration_complete');

        return Inertia::render('Frontend/RegistrationComplete', [
            'company' => $payload['company'],
            'email' => $payload['email'] ?? null,
        ]);
    }
}
