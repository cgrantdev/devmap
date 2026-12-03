<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\VendorCertificationClaim;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/**
 * Vendor-facing certification submission. The vendor visits
 * /vendor/certifications, picks a badge type, uploads supporting
 * documentation, and hits submit. Julia reviews via admin queue.
 * See docs/vendor-certifications.md.
 */
class CertificationsController extends Controller
{
    /**
     * Production nginx refuses request bodies over 5 MB (client_max_body_size
     * in the Forge site config), and answers with its own 413 page before
     * Laravel runs, so a bigger file never gets a validation message. Keep
     * this under that limit, and raise both together. The page checks the
     * same number before uploading.
     */
    private const MAX_DOCUMENT_KB = 4608; // 4.5 MB

    public function index(Request $request)
    {
        $brand = $this->brandForUser($request);
        abort_unless($brand, 403);

        $claims = VendorCertificationClaim::where('brand_id', $brand->id)
            ->get()
            ->keyBy('type')
            ->map(fn($c) => [
                'type' => $c->type,
                'type_label' => $c->label(),
                'status' => $c->status,
                'notes' => $c->notes,
                'admin_notes' => $c->admin_notes,
                'document_original_name' => $c->document_original_name,
                'submitted_at' => $c->created_at?->toIso8601String(),
                'verified_at' => $c->verified_at?->toIso8601String(),
            ]);

        return Inertia::render('Vendor/Certifications', [
            'brand' => ['id' => $brand->id, 'name' => $brand->name, 'slug' => $brand->slug],
            'claims' => $claims,
            'availableTypes' => VendorCertificationClaim::TYPE_LABELS,
            'maxDocumentKb' => self::MAX_DOCUMENT_KB,
        ]);
    }

    public function store(Request $request)
    {
        $brand = $this->brandForUser($request);
        abort_unless($brand, 403);

        $maxMb = round(self::MAX_DOCUMENT_KB / 1024, 1);
        $validated = $request->validate([
            'type' => 'required|string|in:' . implode(',', VendorCertificationClaim::TYPES),
            'document' => 'required|file|mimes:pdf,png,jpg,jpeg,webp|max:' . self::MAX_DOCUMENT_KB,
            'notes' => 'nullable|string|max:2000',
        ], [
            'document.required' => 'Choose the document to upload.',
            'document.uploaded' => "The document didn't upload. Try again, or use a file under {$maxMb} MB.",
            'document.mimes' => 'The document must be a PDF, PNG, JPG or WebP file.',
            'document.max' => "The document can be up to {$maxMb} MB.",
            'notes.max' => 'Keep the notes to 2,000 characters.',
        ]);

        // Reuse existing row if there is one — vendor re-submitting after
        // rejection, or updating a pending doc.
        $claim = VendorCertificationClaim::firstOrNew([
            'brand_id' => $brand->id,
            'type' => $validated['type'],
        ]);

        // Store under a per-claim directory so replacements are trivial.
        // Use existing id if updating, else generate a temporary path.
        $claim->save(); // ensure id
        $dir = "certifications/{$claim->id}";
        // Clean any previous doc so we don't leak files.
        if ($claim->document_path && Storage::disk('local')->exists($claim->document_path)) {
            Storage::disk('local')->delete($claim->document_path);
        }
        $path = $request->file('document')->store($dir, 'local');

        $claim->document_path = $path;
        $claim->document_original_name = $request->file('document')->getClientOriginalName();
        $claim->notes = $validated['notes'] ?? null;
        $claim->submitted_by_user_id = $request->user()?->id;
        $claim->status = VendorCertificationClaim::STATUS_PENDING;
        $claim->admin_notes = null;
        $claim->verified_at = null;
        $claim->verified_by_user_id = null;
        $claim->save();

        // Colin Sep 30 — dropped the "submitted a claim" Discord ping.
        // Julia sees these in /admin/certifications anyway; the ping
        // was noisy without adding signal. Approvals still post
        // (real moment, worth marking) — see Admin\CertificationsController.

        return back()->with('success', 'Submitted for review — we\'ll email you once it\'s approved.');
    }

    private function brandForUser(Request $request): ?Brand
    {
        $user = $request->user();
        if (!$user) return null;
        return Brand::where('user_id', $user->id)->first();
    }
}
