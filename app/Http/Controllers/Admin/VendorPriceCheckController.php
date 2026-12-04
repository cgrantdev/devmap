<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Support\PriceCheck;

/**
 * "Prices checked" by hand (agency spec, Dec 3 2026). After checking every
 * listed price against the vendor's site, an admin clicks "Prices checked
 * today" on the vendor's admin page (Integration tab), and the coupon page
 * shows that date until a newer import, sync or check. Same shape as
 * VendorCoasController: nested under the vendor, redirects back.
 */
class VendorPriceCheckController extends Controller
{
    public function store(int $brandId)
    {
        $brand = Brand::findOrFail($brandId);
        if (! PriceCheck::ready()) {
            return back()->with('error', 'Price checks turn on after the pending database update.');
        }
        if (! PriceCheck::confirm($brand->id)) {
            return back()->with('error', $brand->name.' has no vendor settings to record the check on.');
        }

        return back()->with('success', 'Prices marked as checked today.');
    }

    public function destroy(int $brandId)
    {
        $brand = Brand::findOrFail($brandId);
        PriceCheck::clear($brand->id);

        return back()->with('success', 'Check by hand removed.');
    }
}
