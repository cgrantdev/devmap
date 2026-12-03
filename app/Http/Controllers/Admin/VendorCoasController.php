<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\VendorCoa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * COA screenshots for a vendor's coupon page. Julia uploads what the
 * vendor sends from the vendor's admin page (Policies tab). Same shape
 * as VendorPromotionsController: nested under the vendor, redirects back.
 */
class VendorCoasController extends Controller
{
    public function store(Request $request, int $brandId)
    {
        $brand = Brand::findOrFail($brandId);
        $validated = $request->validate([
            'image' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:8192',
            'compound' => 'required|string|max:120',
            'lab' => 'nullable|string|max:120',
            'purity' => 'nullable|string|max:40',
            'tested_on' => 'nullable|date|before_or_equal:today',
        ]);

        $path = $request->file('image')->store('vendor-coas/'.$brand->id, 'public');

        VendorCoa::create([
            'brand_id' => $brand->id,
            'compound' => trim($validated['compound']),
            'lab' => isset($validated['lab']) ? trim($validated['lab']) : null,
            'purity' => isset($validated['purity']) ? trim($validated['purity']) : null,
            'tested_on' => $validated['tested_on'] ?? null,
            'image_path' => $path,
            'sort_order' => (int) VendorCoa::where('brand_id', $brand->id)->max('sort_order') + 1,
        ]);

        return back()->with('flash_success', 'COA added.');
    }

    public function destroy(int $brandId, int $id)
    {
        $brand = Brand::findOrFail($brandId);
        $coa = VendorCoa::where('brand_id', $brand->id)->findOrFail($id);

        Storage::disk('public')->delete($coa->image_path);
        $coa->delete();

        return back()->with('flash_success', 'COA removed.');
    }
}
