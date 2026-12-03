<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\VendorCoa;
use App\Support\CoaUpload;
use App\Support\VendorSubmissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * COAs for a vendor's coupon page. Julia uploads what the vendor sends
 * from the vendor's admin page (Policies tab); hers go live at once.
 * Vendors can also upload their own from the vendor dashboard, and those
 * wait for her in /admin/vendor-submissions. Same shape as
 * VendorPromotionsController: nested under the vendor, redirects back.
 */
class VendorCoasController extends Controller
{
    public function store(Request $request, int $brandId)
    {
        $brand = Brand::findOrFail($brandId);

        CoaUpload::store($request, $brand, [
            'status' => VendorSubmissions::APPROVED,
            'reviewed_by_user_id' => $request->user()?->id,
            'reviewed_at' => now(),
        ]);

        return back()->with('flash_success', 'COA added.');
    }

    public function destroy(int $brandId, int $id)
    {
        $brand = Brand::findOrFail($brandId);
        $coa = VendorCoa::where('brand_id', $brand->id)->findOrFail($id);

        Storage::disk('public')->delete($coa->storedPaths());
        $coa->delete();

        return back()->with('flash_success', 'COA removed.');
    }
}
