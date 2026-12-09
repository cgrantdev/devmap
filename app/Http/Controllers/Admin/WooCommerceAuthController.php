<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunWooCommerceIngestJob;
use App\Models\Brand;
use App\Models\ScrapingConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Connects a vendor's WooCommerce store with WooCommerce's own key
 * approval screen. The callback is public (WooCommerce's server posts to
 * it), so the only proof a post is real is a one-time token we hand to
 * WooCommerce as user_id. Until Dec 2026 user_id was the raw vendor id,
 * and anyone could post keys for any vendor and start a sync of their
 * store on every post.
 */
class WooCommerceAuthController extends Controller
{
    private const TOKEN_LENGTH = 40;

    /** Time an admin has to approve on the store before the token expires. */
    private const TOKEN_TTL_HOURS = 2;

    private const KEY_PERMISSIONS = ['read', 'write', 'read_write'];

    /**
     * Send an admin to the vendor's store to approve read access.
     */
    public function generateAuthUrl(Request $request, $vendorId)
    {
        // View-only staff can open GET admin routes. A token lets its
        // holder set a vendor's keys, so only full admins get one.
        abort_unless($request->user()?->role === 'admin', 403);

        $brand = Brand::with('vendorSetting')->findOrFail($vendorId);
        $storeUrl = rtrim($brand->vendorSetting->shop_url ?? '', '/');

        if (!$storeUrl) {
            return back()->with('error', 'Store URL is required. Set it in the Integration tab first.');
        }

        // One token per click, good for one callback.
        $token = Str::random(self::TOKEN_LENGTH);
        Cache::put(self::tokenKey($token), (int) $brand->id, now()->addHours(self::TOKEN_TTL_HOURS));

        $callbackUrl = url('/api/woo-auth-callback');
        $returnUrl = url("/admin/vendors/{$brand->id}/edit");

        // WooCommerce's endpoint is /wc-auth/v1/authorize. The old
        // /woocommerce-auth/ path is a 404 on every store, so this button
        // never produced a key (checked on honestpeptide.com, Dec 2026).
        $authUrl = $storeUrl . '/wc-auth/v1/authorize?' . http_build_query([
            'app_name' => 'PeptideMaps',
            'scope' => 'read',
            'user_id' => $token,
            'return_url' => $returnUrl,
            'callback_url' => $callbackUrl,
        ]);

        return redirect()->away($authUrl);
    }

    /**
     * WooCommerce posts JSON here after the vendor approves: key_id,
     * user_id (our token), consumer_key, consumer_secret, key_permissions.
     * WooCommerce deletes the new key unless we answer 200.
     *
     * Never log the request: it carries the key and secret. Logs name the
     * vendor, the permissions and the outcome only.
     */
    public function handleCallback(Request $request)
    {
        $token = $request->input('user_id');
        $vendorId = is_string($token) && preg_match('/^[A-Za-z0-9]{'.self::TOKEN_LENGTH.'}$/', $token) === 1
            ? Cache::pull(self::tokenKey($token))
            : null;

        if ($vendorId === null) {
            Log::warning('WooCommerce auth callback rejected', ['outcome' => 'unknown, used or expired token']);

            return response()->json(['error' => 'Forbidden'], 403);
        }

        $permissions = $request->input('key_permissions');
        $permissions = in_array($permissions, self::KEY_PERMISSIONS, true) ? $permissions : 'unknown';
        $consumerKey = $request->input('consumer_key');
        $consumerSecret = $request->input('consumer_secret');

        if (!is_string($consumerKey) || $consumerKey === '' || !is_string($consumerSecret) || $consumerSecret === '') {
            Log::warning('WooCommerce auth callback rejected', [
                'vendor_id' => $vendorId,
                'key_permissions' => $permissions,
                'outcome' => 'missing key or secret',
            ]);

            return response()->json(['error' => 'Missing required fields'], 400);
        }

        $brand = Brand::with('vendorSetting')->find($vendorId);
        if (!$brand) {
            Log::warning('WooCommerce auth callback rejected', [
                'vendor_id' => $vendorId,
                'key_permissions' => $permissions,
                'outcome' => 'vendor not found',
            ]);

            return response()->json(['error' => 'Vendor not found'], 404);
        }

        if ($brand->vendorSetting) {
            $brand->vendorSetting->update([
                'api_platform' => 'woocommerce',
                'api_key' => $consumerKey,
            ]);
        }

        // Both keys, encrypted at rest by the model casts.
        $config = ScrapingConfig::updateOrCreate(
            ['vendor_id' => $brand->id],
            [
                'vendor_name' => $brand->name,
                'type' => ScrapingConfig::TYPE_WOO_API,
                'store_url' => $brand->vendorSetting->shop_url ?? '',
                'products_url' => $brand->vendorSetting->shop_url ?? '',
                'auth_credentials' => [
                    'consumer_key' => $consumerKey,
                    'consumer_secret' => $consumerSecret,
                ],
                'enabled' => true,
                'frequency' => 'daily',
                'auto_promote' => true,
            ]
        );

        // First sync, once. Claiming the run moves next_run_at a day out,
        // so the every-minute scheduler does not start a second run of a
        // new config right behind this one.
        $outcome = 'keys saved; the scheduler already claimed this run';
        if ($config->claimScheduledRun()) {
            try {
                RunWooCommerceIngestJob::dispatch($config);
                $outcome = 'keys saved, first sync queued';
            } catch (\Throwable $e) {
                $outcome = 'keys saved, first sync not queued ('.class_basename($e).')';
            }
        }

        Log::info('WooCommerce auth callback accepted', [
            'vendor_id' => $brand->id,
            'key_permissions' => $permissions,
            'outcome' => $outcome,
        ]);

        return response()->json(['success' => true]);
    }

    /** Cache key for a token. Only a hash of the token is stored. */
    private static function tokenKey(string $token): string
    {
        return 'woo-auth-callback:'.hash('sha256', $token);
    }
}
