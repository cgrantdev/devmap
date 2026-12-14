<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Services\Catalog\CatalogCheck;
use App\Services\Catalog\CatalogConnect;
use App\Support\VendorSyncLimit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Admin, vendor page, Integration tab: "Find products automatically".
 * Checks a store address or product list link (CatalogCheck) and, when
 * it found products, points the vendor's daily import at them
 * (CatalogConnect). No more custom setup per vendor (Colin, Dec 2026).
 */
class VendorCatalogController extends Controller
{
    public function check(Request $request, int $id): JsonResponse
    {
        $brand = Brand::findOrFail($id);
        $validated = $request->validate([
            'url' => 'required|string|max:1000',
            'key' => 'nullable|string|max:500',
        ]);

        $limit = 'catalog-check:admin:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($limit, 60)) {
            return response()->json(['message' => 'Too many checks in the last hour. Try again in a few minutes.'], 429);
        }
        RateLimiter::hit($limit, 3600);

        $result = (new CatalogCheck())->run($validated['url'], $validated['key'] ?? null);
        $token = CatalogCheck::remember($result, self::scope($brand));

        return response()->json(CatalogCheck::forBrowser($result, $token));
    }

    public function connect(Request $request, int $id): JsonResponse
    {
        $brand = Brand::findOrFail($id);
        $validated = $request->validate(['token' => 'required|string|max:64']);

        $kept = CatalogCheck::recall($validated['token'], self::scope($brand));
        if ($kept === null) {
            return response()->json(['message' => 'That check has expired. Check the store again, then connect.'], 422);
        }

        $config = CatalogConnect::apply($brand, $kept);

        return response()->json([
            'message' => self::connectedMessage($config->next_run_at, $brand->name),
            'config_id' => $config->id,
        ]);
    }

    /** Checks are kept for the vendor they were made for. */
    public static function scope(Brand $brand): string
    {
        return 'brand:'.$brand->id;
    }

    public static function connectedMessage($nextRunAt, string $name, bool $forVendor = false): string
    {
        $later = $nextRunAt !== null && $nextRunAt->isFuture();
        if ($forVendor) {
            return $later
                ? 'Connected. Your catalog was already synced in the last 24 hours, so the first import runs after '.VendorSyncLimit::when($nextRunAt).'.'
                : 'Connected. Your products import within a few minutes, then once a day.';
        }

        return $later
            ? 'Connected. '.$name.' was synced in the last 24 hours, so the first import runs after '.VendorSyncLimit::when($nextRunAt).'.'
            : 'Connected. The first import runs within a minute, then once a day.';
    }
}
