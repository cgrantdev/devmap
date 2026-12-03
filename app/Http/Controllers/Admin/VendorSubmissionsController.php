<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VendorCoa;
use App\Models\VendorProfileChange;
use App\Models\VendorPromotion;
use App\Models\VendorSetting;
use App\Support\VendorSubmissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/**
 * Julia's queue for what vendors submit from /vendor/coupon-page: sales,
 * COAs, and city and region changes (Colin, Dec 4 2026: "Vendors submit,
 * Julia approves"). Nothing shows on a coupon page until it is approved
 * here. A rejection needs a note, which the vendor sees.
 */
class VendorSubmissionsController extends Controller
{
    private const KINDS = ['sale', 'coa', 'location'];

    /** Sale times are shown in Eastern time, like the promo forms. */
    private const TZ = 'America/New_York';

    public function index(Request $request)
    {
        $status = (string) $request->query('status', VendorSubmissions::PENDING);
        if (! in_array($status, VendorSubmissions::STATUSES, true)) {
            $status = VendorSubmissions::PENDING;
        }
        $ready = VendorSubmissions::ready();

        return Inertia::render('Admin/VendorSubmissions', [
            'ready' => $ready,
            'status' => $status,
            'sales' => $ready ? $this->sales($status) : [],
            'coas' => $ready ? $this->coas($status) : [],
            'locations' => $ready ? $this->locations($status) : [],
        ]);
    }

    public function approve(Request $request, string $kind, int $id)
    {
        abort_unless(VendorSubmissions::ready() && in_array($kind, self::KINDS, true), 404);
        $data = $request->validate(['note' => 'nullable|string|max:500']);
        $item = $this->find($kind, $id);

        if ($item instanceof VendorPromotion) {
            // Goes live now, or at its start time. A sale that ended while
            // it waited stays off.
            $item->is_active = ! $item->ends_at || $item->ends_at->isFuture();
        }
        if ($item instanceof VendorProfileChange) {
            $settings = VendorSetting::where('brand_id', $item->brand_id)->first();
            abort_unless($settings, 404);
            $item->applyTo($settings);
        }
        $this->review($item, VendorSubmissions::APPROVED, $data['note'] ?? null, $request);

        return back()->with('success', 'Approved: '.$this->label($item).'.');
    }

    public function reject(Request $request, string $kind, int $id)
    {
        abort_unless(VendorSubmissions::ready() && in_array($kind, self::KINDS, true), 404);
        $data = $request->validate(
            ['note' => 'required|string|max:500'],
            ['note.required' => 'Add a short reason. The vendor sees it.']
        );
        $item = $this->find($kind, $id);

        if ($item instanceof VendorPromotion) {
            $item->is_active = false;
        }
        $this->review($item, VendorSubmissions::REJECTED, $data['note'], $request);

        return back()->with('success', 'Rejected: '.$this->label($item).'.');
    }

    private function find(string $kind, int $id): VendorPromotion|VendorCoa|VendorProfileChange
    {
        // Only what a vendor submitted. Julia's own promotions and COAs
        // are managed on the vendor's admin page.
        return match ($kind) {
            'sale' => VendorPromotion::with('brand:id,name')->whereNotNull('submitted_by_user_id')->findOrFail($id),
            'coa' => VendorCoa::with('brand:id,name')->whereNotNull('submitted_by_user_id')->findOrFail($id),
            'location' => VendorProfileChange::with('brand:id,name')->findOrFail($id),
        };
    }

    private function review(Model $item, string $status, ?string $note, Request $request): void
    {
        $note = trim((string) $note);
        $item->forceFill([
            'status' => $status,
            'review_note' => $note !== '' ? $note : null,
            'reviewed_by_user_id' => $request->user()?->id,
            'reviewed_at' => now(),
        ])->save();
    }

    private function label(Model $item): string
    {
        $vendor = $item->brand?->name ?? 'vendor';

        return match (true) {
            $item instanceof VendorPromotion => "{$vendor} sale \"{$item->title}\"",
            $item instanceof VendorCoa => "{$vendor} COA for {$item->compound}",
            default => "{$vendor} location",
        };
    }

    /** @return list<array<string, mixed>> */
    private function sales(string $status): array
    {
        return VendorPromotion::with(['brand:id,name,slug', 'submittedBy:id,name,email', 'reviewedBy:id,name'])
            ->whereNotNull('submitted_by_user_id')
            ->where('status', $status)
            ->orderBy($status === VendorSubmissions::PENDING ? 'created_at' : 'reviewed_at', $status === VendorSubmissions::PENDING ? 'asc' : 'desc')
            ->limit(100)
            ->get()
            ->map(fn (VendorPromotion $p) => $this->common($p) + [
                'title' => $p->title,
                'description' => $p->description,
                'percent' => $p->percent !== null ? (float) $p->percent : null,
                'code' => $p->code,
                'stacks_with_affiliate' => (bool) $p->stacks_with_affiliate,
                'starts_label' => $p->starts_at ? $this->eastern($p->starts_at) : null,
                'ends_label' => $p->ends_at ? $this->eastern($p->ends_at) : null,
                'ended' => $p->ends_at !== null && $p->ends_at->isPast(),
            ])
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function coas(string $status): array
    {
        return VendorCoa::with(['brand:id,name,slug', 'submittedBy:id,name,email', 'reviewedBy:id,name'])
            ->whereNotNull('submitted_by_user_id')
            ->where('status', $status)
            ->orderBy($status === VendorSubmissions::PENDING ? 'created_at' : 'reviewed_at', $status === VendorSubmissions::PENDING ? 'asc' : 'desc')
            ->limit(100)
            ->get()
            ->map(fn (VendorCoa $c) => $this->common($c) + $c->toCard())
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function locations(string $status): array
    {
        $rows = VendorProfileChange::with(['brand:id,name,slug', 'submittedBy:id,name,email', 'reviewedBy:id,name'])
            ->where('status', $status)
            ->orderBy($status === VendorSubmissions::PENDING ? 'updated_at' : 'reviewed_at', $status === VendorSubmissions::PENDING ? 'asc' : 'desc')
            ->limit(100)
            ->get();
        $current = VendorSetting::with('location:id,name')
            ->whereIn('brand_id', $rows->pluck('brand_id')->unique()->values())
            ->get(['id', 'brand_id', 'location_id', 'city', 'region'])
            ->keyBy('brand_id');

        return $rows->map(function (VendorProfileChange $c) use ($current) {
            $vs = $current->get($c->brand_id);

            return $this->common($c) + [
                'city' => $c->changes['city'] ?? null,
                'region' => $c->changes['region'] ?? null,
                'current_city' => $vs?->city,
                'current_region' => $vs?->region,
                'country' => $vs?->location?->name,
            ];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    private function common(Model $item): array
    {
        return [
            'id' => $item->id,
            'brand' => ['id' => $item->brand_id, 'name' => $item->brand?->name, 'slug' => $item->brand?->slug],
            'submitted_by' => $item->submittedBy?->name ?: $item->submittedBy?->email,
            'submitted_label' => ($item instanceof VendorProfileChange ? $item->updated_at : $item->created_at)?->format('M j, Y g:i A'),
            'review_note' => $item->review_note,
            'reviewed_by' => $item->reviewedBy?->name,
            'reviewed_label' => $item->reviewed_at?->format('M j, Y'),
        ];
    }

    private function eastern(\DateTimeInterface $at): string
    {
        return Carbon::instance($at)->setTimezone(self::TZ)->format('M j, Y g:i A').' ET';
    }
}
