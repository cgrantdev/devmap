<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\VendorCoa;
use App\Models\VendorProfileChange;
use App\Models\VendorPromotion;
use App\Support\CoaUpload;
use App\Support\VendorPage\VendorPageFields;
use App\Support\VendorPage\VendorPageHtml;
use App\Support\VendorSubmissions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * What a vendor adds to its own Peptidemap pages, one menu page each
 * (Colin, Dec 9 2026: they used to share the coupon page):
 * - /vendor/coupon-page: sales;
 * - /vendor/coas: COAs;
 * - /vendor/location: city and region;
 * - /vendor/business-details: legal company name and a one-line returns
 *   summary, shown on the vendor page.
 * Each waits for Julia in /admin/vendor-submissions before it shows
 * (Colin, Dec 4 2026: "Vendors submit, Julia approves"). Vendors can
 * withdraw or end their own items at any time without review. The forms
 * post to the /vendor/coupon-page/* routes.
 */
class CouponPageController extends Controller
{
    /** Sale times are entered and shown in Eastern time, like the admin promo form. */
    private const TZ = 'America/New_York';

    /** Sales. */
    public function show(Request $request)
    {
        $brand = $this->brand($request);
        $ready = VendorSubmissions::ready();

        return Inertia::render('Vendor/CouponPage', [
            'ready' => $ready,
            'brand' => $this->brandProps($brand),
            'sales' => $ready ? $this->sales($brand) : [],
            'maxPending' => VendorSubmissions::MAX_PENDING,
        ]);
    }

    public function coasPage(Request $request)
    {
        $brand = $this->brand($request);
        $ready = VendorSubmissions::ready();

        return Inertia::render('Vendor/Coas', [
            'ready' => $ready,
            'brand' => $this->brandProps($brand),
            'coas' => $ready ? $this->coas($brand) : [],
            'maxPending' => VendorSubmissions::MAX_PENDING,
            'coaMaxKb' => CoaUpload::MAX_KB,
            // The vendor's own listings, for "Which product is this for?".
            'coaProducts' => $ready ? CoaUpload::productChoices($brand) : [],
        ]);
    }

    public function locationPage(Request $request)
    {
        $brand = $this->brand($request);
        $ready = VendorSubmissions::ready();

        return Inertia::render('Vendor/Location', [
            'ready' => $ready,
            'brand' => $this->brandProps($brand),
            'location' => $ready ? $this->location($brand) : null,
        ]);
    }

    public function detailsPage(Request $request)
    {
        $brand = $this->brand($request);
        $ready = VendorSubmissions::ready() && VendorPageFields::ready();

        return Inertia::render('Vendor/BusinessDetails', [
            'ready' => $ready,
            'brand' => $this->brandProps($brand),
            'details' => $ready ? $this->details($brand) : null,
        ]);
    }

    public function storeSale(Request $request)
    {
        $brand = $this->brand($request);
        $this->requireReady();

        $data = $request->validate([
            'title' => 'required|string|max:160',
            'description' => 'nullable|string|max:500',
            'percent' => 'nullable|numeric|min:1|max:100',
            'code' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'starts_at' => 'nullable|date',
            'ends_at' => 'required|date',
            'stacks_with_affiliate' => 'nullable|boolean',
        ], [
            'title.required' => 'Describe the sale in a few words.',
            'title.max' => 'Keep the sale line to 160 characters.',
            'code.regex' => 'Codes can use letters, numbers, dashes and underscores.',
            'ends_at.required' => 'Pick when the sale ends.',
        ]);

        // The form sends Eastern wall-clock times with no zone.
        $starts = ! empty($data['starts_at']) ? Carbon::parse($data['starts_at'], self::TZ)->utc() : null;
        $ends = Carbon::parse($data['ends_at'], self::TZ)->utc();
        if ($ends->isPast()) {
            throw ValidationException::withMessages(['ends_at' => 'The end has to be in the future.']);
        }
        if ($starts && $ends->lte($starts)) {
            throw ValidationException::withMessages(['ends_at' => 'The sale has to end after it starts.']);
        }
        $this->limitPending(
            VendorPromotion::where('brand_id', $brand->id)->where('status', VendorSubmissions::PENDING)->count(),
            'title'
        );

        $code = trim((string) ($data['code'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $promo = new VendorPromotion([
            'brand_id' => $brand->id,
            'promo_type' => $code !== '' ? VendorPromotion::TYPE_COUPON_SITEWIDE : VendorPromotion::TYPE_NOCODE_SITEWIDE,
            'title' => trim($data['title']),
            'description' => $description !== '' ? $description : null,
            'percent' => $data['percent'] ?? null,
            'code' => $code !== '' ? $code : null,
            // Only when the vendor says so: the banner tells shoppers.
            'stacks_with_affiliate' => $request->boolean('stacks_with_affiliate'),
            'starts_at' => $starts,
            'ends_at' => $ends,
            // Goes live when Julia approves it.
            'is_active' => false,
        ]);
        $promo->forceFill([
            'status' => VendorSubmissions::PENDING,
            'submitted_by_user_id' => $request->user()->id,
        ])->save();

        return back()->with('success', 'Sale sent for review. It shows on your coupon page once approved.');
    }

    /** Withdraws a sale waiting for review, or ends an approved one now. */
    public function destroySale(Request $request, int $id)
    {
        $brand = $this->brand($request);
        $this->requireReady();
        $promo = VendorPromotion::where('brand_id', $brand->id)->findOrFail($id);

        if ($promo->status !== VendorSubmissions::APPROVED) {
            $promo->delete();

            return back()->with('success', 'Sale withdrawn.');
        }

        $promo->is_active = false;
        if (! $promo->ends_at || $promo->ends_at->isFuture()) {
            $promo->ends_at = now();
        }
        $promo->save();

        return back()->with('success', 'Sale ended. It no longer shows on your coupon page.');
    }

    public function storeCoa(Request $request)
    {
        $brand = $this->brand($request);
        $this->requireReady();
        $this->limitPending(
            VendorCoa::where('brand_id', $brand->id)->where('status', VendorSubmissions::PENDING)->count(),
            'file'
        );

        CoaUpload::store($request, $brand, [
            'status' => VendorSubmissions::PENDING,
            'submitted_by_user_id' => $request->user()->id,
        ]);

        return back()->with('success', 'COA sent for review. It shows on your coupon page once approved.');
    }

    /** Removes one of the vendor's COAs, whatever its review state. */
    public function destroyCoa(Request $request, int $id)
    {
        $brand = $this->brand($request);
        $this->requireReady();
        $coa = VendorCoa::where('brand_id', $brand->id)->findOrFail($id);

        Storage::disk('public')->delete($coa->storedPaths());
        $coa->delete();

        return back()->with('success', 'COA removed.');
    }

    /**
     * Asks for a new city and region. Replaces the city and region of a
     * request still waiting, and keeps anything else it asks for.
     */
    public function submitLocation(Request $request)
    {
        $brand = $this->brand($request);
        $this->requireReady();
        $vs = $brand->vendorSetting;
        abort_unless($vs, 403);

        $data = $request->validate([
            'city' => 'nullable|string|max:80',
            'region' => 'nullable|string|max:80',
        ]);
        $changes = [];
        foreach (VendorProfileChange::LOCATION as $field) {
            $value = trim((string) ($data[$field] ?? ''));
            $changes[$field] = $value !== '' ? $value : null;
        }
        if ($changes === ['city' => $vs->city, 'region' => $vs->region]) {
            throw ValidationException::withMessages(['city' => 'That is already your city and region.']);
        }

        $this->requestChange($brand, VendorProfileChange::LOCATION, $changes, $request);

        return back()->with('success', 'Sent for review. Your coupon page shows the new location once approved.');
    }

    /**
     * Asks for a new legal company name and returns line (Advantage
     * Collective vendor page spec, Dec 7 2026). Only fields that differ
     * from what the page shows now are sent, so approving never undoes an
     * edit made meanwhile by the team. Replaces the details of a request
     * still waiting, and keeps its city and region.
     */
    public function submitDetails(Request $request)
    {
        $brand = $this->brand($request);
        $this->requireReady();
        if (! VendorPageFields::ready()) {
            throw ValidationException::withMessages(['legal_name' => 'This turns on after a pending update. Please try again later.']);
        }
        $vs = $brand->vendorSetting;
        abort_unless($vs, 403);

        $data = $request->validate([
            'legal_name' => 'nullable|string|max:160',
            'returns_summary' => 'nullable|string|max:120',
        ], [
            'legal_name.max' => 'Please keep the company name to 160 characters or fewer.',
            'returns_summary.max' => 'Please keep this to one line of 120 characters or fewer.',
        ]);
        $changes = [];
        foreach (VendorProfileChange::DETAILS as $field) {
            // Public page text: plain text only.
            $value = VendorPageHtml::text($data[$field] ?? null);
            if ($value !== VendorPageHtml::text($vs->{$field})) {
                $changes[$field] = $value;
            }
        }
        if ($changes === []) {
            throw ValidationException::withMessages(['legal_name' => 'Those are already your details.']);
        }

        $this->requestChange($brand, VendorProfileChange::DETAILS, $changes, $request);

        return back()->with('success', 'Sent for review. Your page shows the new details once approved.');
    }

    /**
     * Saves $changes into the vendor's one waiting request: what it asked
     * for $fields is replaced, anything else it asks for is kept, so the
     * location and details forms never undo each other.
     *
     * @param  list<string>  $fields
     * @param  array<string, string|null>  $changes
     */
    private function requestChange(Brand $brand, array $fields, array $changes, Request $request): void
    {
        $pending = VendorProfileChange::where('brand_id', $brand->id)
            ->where('status', VendorSubmissions::PENDING)
            ->first();
        $kept = array_diff_key(is_array($pending?->changes) ? $pending->changes : [], array_flip($fields));

        VendorProfileChange::updateOrCreate(
            ['brand_id' => $brand->id, 'status' => VendorSubmissions::PENDING],
            ['changes' => $kept + $changes, 'submitted_by_user_id' => $request->user()->id]
        );
    }

    /** @return list<array<string, mixed>> */
    private function sales(Brand $brand): array
    {
        return VendorPromotion::where('brand_id', $brand->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (VendorPromotion $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'description' => $p->description,
                'percent' => $p->percent !== null ? (float) $p->percent : null,
                'code' => $p->code,
                'stacks_with_affiliate' => (bool) $p->stacks_with_affiliate,
                'starts_label' => $p->starts_at ? $this->eastern($p->starts_at) : null,
                'ends_label' => $p->ends_at ? $this->eastern($p->ends_at) : null,
                'state' => match (true) {
                    $p->status === VendorSubmissions::PENDING => 'pending',
                    $p->status === VendorSubmissions::REJECTED => 'rejected',
                    $p->isLive() => 'live',
                    $p->isScheduled() => 'scheduled',
                    default => 'ended',
                },
                'review_note' => $p->review_note,
                'submitted_label' => $p->created_at?->format('M j, Y'),
            ])
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function coas(Brand $brand): array
    {
        return VendorCoa::where('brand_id', $brand->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (VendorCoa $c) => $c->toCard() + [
                'status' => $c->status ?: VendorSubmissions::APPROVED,
                'review_note' => $c->review_note,
            ])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function location(Brand $brand): array
    {
        $vs = $brand->vendorSetting;
        [$pending, $last] = $this->requests($brand, VendorProfileChange::LOCATION);

        return [
            'city' => $vs?->city,
            'region' => $vs?->region,
            'country' => $vs?->location?->name,
            'pending' => $pending ? [
                'city' => $pending->changes['city'] ?? null,
                'region' => $pending->changes['region'] ?? null,
                'submitted_label' => $pending->updated_at?->format('M j, Y'),
            ] : null,
            // The newest decision, so a rejection reason stays visible.
            'last' => $last ? [
                'status' => $last->status,
                'city' => $last->changes['city'] ?? null,
                'region' => $last->changes['region'] ?? null,
                'review_note' => $last->review_note,
                'reviewed_label' => $last->reviewed_at?->format('M j, Y'),
            ] : null,
        ];
    }

    /**
     * The legal company name and returns line now, what a waiting request
     * asks for (only the fields it asks about), and the newest decision.
     *
     * @return array<string, mixed>
     */
    private function details(Brand $brand): array
    {
        $vs = $brand->vendorSetting;
        [$pending, $last] = $this->requests($brand, VendorProfileChange::DETAILS);
        $now = [];
        foreach (VendorProfileChange::DETAILS as $field) {
            $now[$field] = VendorPageHtml::text($vs?->{$field});
        }

        return $now + [
            'pending' => $pending ? [
                'changes' => $pending->requested(VendorProfileChange::DETAILS),
                'submitted_label' => $pending->updated_at?->format('M j, Y'),
            ] : null,
            'last' => $last ? [
                'status' => $last->status,
                'changes' => $last->requested(VendorProfileChange::DETAILS),
                'review_note' => $last->review_note,
                'reviewed_label' => $last->reviewed_at?->format('M j, Y'),
            ] : null,
        ];
    }

    /**
     * The waiting request and the newest decided one, among the vendor's
     * recent requests that ask about any of $fields.
     *
     * @param  list<string>  $fields
     * @return array{0: VendorProfileChange|null, 1: VendorProfileChange|null}
     */
    private function requests(Brand $brand, array $fields): array
    {
        $requests = VendorProfileChange::where('brand_id', $brand->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->filter(fn (VendorProfileChange $c) => $c->requested($fields) !== []);

        return [
            $requests->firstWhere('status', VendorSubmissions::PENDING),
            $requests->first(fn (VendorProfileChange $c) => $c->status !== VendorSubmissions::PENDING),
        ];
    }

    /** @return array{name: string, code: string|null, page_url: string|null} */
    private function brandProps(Brand $brand): array
    {
        $code = strtoupper(trim((string) $brand->vendorSetting?->coupon_code));

        return [
            'name' => $brand->name,
            'code' => $code !== '' ? $code : null,
            // The page only exists while the vendor is active with a code.
            'page_url' => ($brand->is_active && $code !== '') ? "/coupon/{$brand->slug}" : null,
        ];
    }

    private function brand(Request $request): Brand
    {
        $brand = Brand::with('vendorSetting.location:id,name')
            ->where('user_id', $request->user()->id)
            ->first();
        abort_unless($brand, 403);

        return $brand;
    }

    private function requireReady(): void
    {
        if (! VendorSubmissions::ready()) {
            throw ValidationException::withMessages(['form' => 'This turns on after a pending update. Please try again later.']);
        }
    }

    private function limitPending(int $waiting, string $field): void
    {
        if ($waiting >= VendorSubmissions::MAX_PENDING) {
            throw ValidationException::withMessages([
                $field => 'You already have '.VendorSubmissions::MAX_PENDING.' waiting for review. Please wait until those are reviewed.',
            ]);
        }
    }

    private function eastern(\DateTimeInterface $at): string
    {
        return Carbon::instance($at)->setTimezone(self::TZ)->format('M j, Y g:i A').' ET';
    }
}
