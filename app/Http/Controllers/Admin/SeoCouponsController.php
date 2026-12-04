<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\PageContent;
use App\Models\Product;
use App\Models\VendorSetting;
use App\Support\AgencyFields;
use App\Support\CouponPageSeo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/**
 * SEO-agency editor for /coupon/{slug} pages (Jake, Nov 17 2026: "there's
 * no editor for these on our login at all"). Title, meta description, H1,
 * intro, body and FAQs per vendor, stored in page_contents. Blank fields
 * keep the page's templated defaults.
 *
 * Only vendors with a live coupon page are listed: active, with a coupon
 * code. The coupon code itself is not editable here.
 *
 * Also "Code last verified" (agency spec, Dec 2026): the agency or an
 * admin records the day they applied the code at checkout and saw the
 * discount. The page shows it for 30 days while the code is unchanged.
 */
class SeoCouponsController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $withCopy = array_flip(PageContent::keysWithCopy(PageContent::COUPON));
        $checks = VendorSetting::codeCheckReady();
        $settingColumns = ['id', 'brand_id', 'coupon_code', 'coupon_discount_percent', ...($checks ? VendorSetting::CODE_CHECK_COLUMNS : [])];

        $rows = Brand::query()
            ->where('is_active', true)
            ->whereHas('vendorSetting', fn ($vs) => $vs->whereNotNull('coupon_code')->where('coupon_code', '!=', ''))
            ->with(['vendorSetting' => fn ($vs) => $vs->select($settingColumns)])
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('slug', 'like', "%{$q}%")))
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Brand $b) => [
                'id' => $b->id,
                'name' => $b->name,
                'url' => "/coupon/{$b->slug}",
                'code' => strtoupper((string) $b->vendorSetting?->coupon_code),
                'percent_off' => CouponPageSeo::percentOff($b->vendorSetting?->coupon_discount_percent),
                'has_copy' => isset($withCopy[(string) $b->id]),
                // The page's "Code last verified" date, while it shows.
                'code_checked' => $checks ? $b->vendorSetting?->codeVerifiedOn()?->format('M j, Y') : null,
            ])
            ->values();

        return Inertia::render('Admin/SeoCoupons', [
            'rows' => $rows,
            'q' => $q,
            'ready' => PageContent::ready(),
        ]);
    }

    public function edit(Brand $brand)
    {
        $vs = $brand->vendorSetting;
        $code = strtoupper((string) $vs?->coupon_code);
        $percentOff = CouponPageSeo::percentOff($vs?->coupon_discount_percent);
        $productCount = Product::visible()->where('status', 'active')->where('brand_id', $brand->id)->count();
        $copy = PageContent::forPage(PageContent::COUPON, $brand->id);

        return Inertia::render('Admin/SeoCouponEdit', [
            'brand' => [
                'id' => $brand->id,
                'name' => $brand->name,
                'url' => "/coupon/{$brand->slug}",
                'code' => $code,
                // Without a code (or an inactive vendor) the page 404s;
                // copy saved now shows once it has one again.
                'live' => $brand->is_active && $code !== '',
            ],
            'defaults' => [
                'title' => CouponPageSeo::defaultTitle($brand->name, $code, $percentOff),
                'meta_description' => CouponPageSeo::defaultDescription($brand->name, $code, $percentOff, $productCount),
                'h1' => CouponPageSeo::defaultH1($brand->name),
            ],
            'content' => [
                'title' => $copy?->title ?? '',
                'meta_description' => $copy?->meta_description ?? '',
                'h1' => $copy?->h1 ?? '',
                'intro_html' => $copy?->intro_html ?? '',
                'body_html' => $copy?->body_html ?? '',
                'faqs' => $copy ? $copy->faqPairs() : [],
            ],
            'ready' => PageContent::ready(),
            'codeCheck' => $this->codeCheckState($vs, $code),
            // Read only here: which record dates "Prices checked".
            'priceCheck' => \App\Support\PriceCheck::stateFor($brand->id),
        ]);
    }

    public function update(Request $request, Brand $brand)
    {
        if (! PageContent::ready()) {
            return back()->with('error', 'Coupon page SEO turns on after the pending database update.');
        }

        $data = $request->validate(AgencyFields::rules(withSnippet: true), AgencyFields::messages());
        AgencyFields::save(PageContent::COUPON, (string) $brand->id, $data, withSnippet: true);

        return back()->with('success', 'Coupon page saved.');
    }

    /** Saves or clears the day the current code was checked at checkout. */
    public function codeCheck(Request $request, Brand $brand)
    {
        if (! VendorSetting::codeCheckReady()) {
            return back()->with('error', 'Code checks turn on after the pending database update.');
        }
        $vs = $brand->vendorSetting;
        $code = strtoupper(trim((string) $vs?->coupon_code));
        if (! $vs || $code === '') {
            return back()->with('error', $brand->name.' has no coupon code to check.');
        }

        // "tomorrow" because the server runs on UTC: for anyone east of
        // UTC, their today can already be tomorrow here. The date field
        // stops at the browser's today.
        $data = $request->validate([
            'verified_on' => 'nullable|date_format:Y-m-d|before_or_equal:tomorrow',
        ], [
            'verified_on.date_format' => 'Pick the day you checked the code.',
            'verified_on.before_or_equal' => 'The day you checked the code cannot be in the future.',
        ]);
        $day = $data['verified_on'] ?? null;

        $vs->code_verified_at = $day;
        $vs->code_verified_code = $day ? $code : null;
        $vs->save();

        return back()->with('success', $day ? "Code check saved for {$code}." : 'Code check cleared.');
    }

    /**
     * What the editor shows about the code check: the saved day and code,
     * whether the page shows it now and until when, or why not.
     *
     * @return array<string, mixed>
     */
    private function codeCheckState(?VendorSetting $vs, string $code): array
    {
        $state = [
            'ready' => VendorSetting::codeCheckReady(),
            'days' => VendorSetting::CODE_CHECK_DAYS,
            'date' => null,
            'date_label' => null,
            'code' => null,
            'showing' => false,
            'until' => null,
            'hidden_because' => null,
        ];
        if (! $state['ready'] || ! $vs || ! $vs->code_verified_at) {
            return $state;
        }

        $day = Carbon::instance($vs->code_verified_at)->startOfDay();
        $checked = strtoupper(trim((string) $vs->code_verified_code));
        $showing = $vs->codeVerifiedOn() !== null;

        return array_merge($state, [
            'date' => $day->toDateString(),
            'date_label' => $day->format('M j, Y'),
            'code' => $checked !== '' ? $checked : null,
            'showing' => $showing,
            'until' => $day->copy()->addDays(VendorSetting::CODE_CHECK_DAYS)->format('M j, Y'),
            'hidden_because' => $showing ? null : ($checked !== $code ? 'code_changed' : 'expired'),
        ]);
    }
}
