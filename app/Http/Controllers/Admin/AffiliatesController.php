<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncAffiliatesJob;
use App\Models\AffiliateConnection;
use App\Models\AffiliateOrder;
use App\Models\AffiliatePayout;
use App\Models\AffiliateStore;
use App\Models\AffiliateVisit;
use App\Models\Brand;
use App\Models\ProductClick;
use App\Services\Affiliates\GoAffProSync;
use App\Services\GoAffProClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * /admin/affiliates: what every affiliate program reports back to us, in
 * one place, next to the clicks we logged ourselves.
 *
 *   - Stores, orders, traffic and payouts come from the affiliate_*
 *     tables, filled by `affiliates:sync` (GoAffPro today).
 *   - "Our clicks" comes from product_clicks, so clicks we sent can be
 *     set against the sales a store credited to us.
 *
 * Every route here sits behind the affiliates.owner gate: one login.
 * See docs/affiliate-management.md.
 */
class AffiliatesController extends Controller
{
    private const WINDOWS = [7, 14, 30, 60, 90, 365];

    private const TABS = ['overview', 'orders', 'traffic', 'payouts'];

    private const PLATFORMS = ['none', 'goaffpro', 'refersion', 'impact', 'sharesale', 'manual'];

    private const PER_PAGE = 50;

    /** What each tab can be sorted by. The first is the default. */
    private const SORTS = [
        'overview' => ['commission', 'name', 'our_clicks', 'visits', 'orders', 'sales', 'owed'],
        'orders' => ['date', 'total', 'commission'],
        'traffic' => ['date'],
        'payouts' => ['date', 'amount'],
    ];

    public function index(Request $request, GoAffProSync $sync)
    {
        $days = in_array((int) $request->get('days'), self::WINDOWS, true) ? (int) $request->get('days') : 30;
        $tab = in_array($request->get('tab'), self::TABS, true) ? $request->get('tab') : 'overview';
        $storeId = $request->integer('store') ?: null;
        $since = now()->subDays($days);

        // Sorting comes from the address, checked against a fixed list.
        $sort = in_array($request->get('sort'), self::SORTS[$tab], true) ? $request->get('sort') : self::SORTS[$tab][0];
        $dir = in_array($request->get('dir'), ['asc', 'desc'], true) ? $request->get('dir') : ($sort === 'name' ? 'asc' : 'desc');

        $stores = AffiliateStore::query()->with('brand:id,name,slug')->orderBy('name')->get();

        return Inertia::render('Admin/Affiliates/Index', [
            'tab' => $tab,
            'window_days' => $days,
            'windows' => self::WINDOWS,
            'store_filter' => $storeId,
            'sort' => $sort,
            'dir' => $dir,
            'configured' => $sync->configured(),
            // Where the key comes from. Never the key itself.
            'key_source' => AffiliateConnection::has(GoAffProSync::PLATFORM)
                ? 'page'
                : (filled(config('affiliates.goaffpro.token')) ? 'server' : null),
            'last_synced' => $stores->max('synced_at')?->diffForHumans(),
            'platforms' => self::PLATFORMS,
            'store_options' => $stores->map(fn ($s) => [
                'id' => $s->id,
                'label' => $s->brand?->name ?? $s->name ?? "Store {$s->external_id}",
            ])->values(),
            'overview' => $tab === 'overview' ? $this->overview($stores, $since, $sort, $dir) : null,
            'orders' => $tab === 'orders' ? $this->orders($since, $storeId, $sort, $dir) : null,
            'traffic' => $tab === 'traffic' ? $this->traffic($since, $storeId, $dir) : null,
            'payouts' => $tab === 'payouts' ? $this->payouts($since, $storeId, $sort, $dir) : null,
        ]);
    }

    /**
     * Save the GoAffPro key. It is tried against GoAffPro first, so a
     * wrong key is never stored. Checked by hand, not with validate():
     * a validation failure would flash the key into the session.
     */
    public function saveKey(Request $request)
    {
        $key = trim((string) $request->input('api_key'));
        if ($key === '' || strlen($key) > 500) {
            return back()->with('error', 'Paste the API key from GoAffPro.');
        }

        try {
            (new GoAffProClient($key))->failFast()->stores();
        } catch (\Throwable $e) {
            return back()->with('error', 'Key not saved. '.$e->getMessage());
        }

        AffiliateConnection::updateOrCreate(
            ['platform' => GoAffProSync::PLATFORM],
            ['token' => $key, 'saved_by' => $request->user()->id]
        );

        // A fresh sync picks up the key just saved.
        try {
            $count = app(GoAffProSync::class)->failFast()->syncStores();
        } catch (\Throwable $e) {
            return back()->with('success', 'Key saved. Press Sync all to pull the data.');
        }

        SyncAffiliatesJob::dispatch();

        return back()->with('success', "Connected. {$count} stores found. Orders, traffic and payouts are syncing now.");
    }

    public function removeKey()
    {
        AffiliateConnection::query()->where('platform', GoAffProSync::PLATFORM)->delete();

        return back()->with('success', 'Key removed. Data already synced is kept.');
    }

    /** Vendor label and commission rate. Used for programs with no feed. */
    public function saveConfig(Request $request, int $brandId)
    {
        $validated = $request->validate([
            'affiliate_platform' => 'required|string|in:'.implode(',', self::PLATFORMS),
            'commission_rate_pct' => 'nullable|numeric|min:0|max:100',
        ]);

        $brand = Brand::findOrFail($brandId);
        $vs = $brand->vendorSetting;
        if (!$vs) {
            return back()->with('error', 'This vendor has no settings yet.');
        }

        $vs->affiliate_platform = $validated['affiliate_platform'];
        $vs->commission_rate_pct = $validated['commission_rate_pct'] ?? null;
        $vs->save();

        return back()->with('success', "Saved for {$brand->name}.");
    }

    /** Point a store at one of our vendors, or at none. */
    public function linkStore(Request $request, AffiliateStore $store)
    {
        $validated = $request->validate([
            'brand_id' => 'nullable|integer|exists:brands,id',
        ]);

        $store->brand_id = $validated['brand_id'] ?? null;
        $store->save();

        return back()->with('success', 'Store updated.');
    }

    public function syncStore(AffiliateStore $store, GoAffProSync $sync)
    {
        if (!$sync->configured()) {
            return back()->with('error', 'The GoAffPro key is not set.');
        }

        $result = $sync->failFast()->syncStore($store);
        $label = $store->name ?: 'Store';

        if ($result['errors']) {
            return back()->with('error', "{$label} did not sync fully. ".implode(' ', $result['errors']));
        }

        return back()->with('success', "{$label} synced: {$result['orders']} orders, {$result['visits']} visits, {$result['payouts']} payouts read.");
    }

    /**
     * Refresh the store list now, then queue the full pull. The list is
     * one call, so a bad key shows up straight away.
     */
    public function syncAll(GoAffProSync $sync)
    {
        if (!$sync->configured()) {
            return back()->with('error', 'The GoAffPro key is not set.');
        }

        try {
            $count = $sync->failFast()->syncStores();
        } catch (\Throwable $e) {
            return back()->with('error', 'GoAffPro did not answer. '.$e->getMessage());
        }

        SyncAffiliatesJob::dispatch();

        return back()->with('success', "{$count} stores found. Orders, traffic and payouts are syncing now.");
    }

    private function overview($stores, $since, string $sort, string $dir): array
    {
        // Clicks we logged ourselves, per vendor.
        $ourClicks = ProductClick::query()
            ->where('created_at', '>=', $since)
            ->where('is_bot', false)
            ->select(
                'brand_id',
                DB::raw('COUNT(*) as clicks'),
                DB::raw('COALESCE(SUM(estimated_commission_usd), 0) as est_commission')
            )
            ->groupBy('brand_id')
            ->get()
            ->keyBy('brand_id');

        $orders = AffiliateOrder::query()
            ->where('ordered_at', '>=', $since)
            ->select(
                'affiliate_store_id',
                DB::raw('COUNT(*) as orders'),
                DB::raw('COALESCE(SUM(total), 0) as sales'),
                DB::raw('COALESCE(SUM(commission), 0) as commission')
            )
            ->groupBy('affiliate_store_id')
            ->get()
            ->keyBy('affiliate_store_id');

        // Every order we hold, to set against GoAffPro's own all-time count.
        $ordersEver = AffiliateOrder::query()
            ->select('affiliate_store_id', DB::raw('COUNT(*) as orders'))
            ->groupBy('affiliate_store_id')
            ->pluck('orders', 'affiliate_store_id');

        $visits = AffiliateVisit::query()
            ->where('visited_at', '>=', $since)
            ->select('affiliate_store_id', DB::raw('COUNT(*) as visits'))
            ->groupBy('affiliate_store_id')
            ->pluck('visits', 'affiliate_store_id');

        $paid = AffiliatePayout::query()
            ->where('paid_at', '>=', $since)
            ->select('affiliate_store_id', DB::raw('COALESCE(SUM(amount), 0) as paid'))
            ->groupBy('affiliate_store_id')
            ->pluck('paid', 'affiliate_store_id');

        $brands = Brand::query()
            ->where('is_active', true)
            ->with('vendorSetting')
            ->orderBy('name')
            ->get();

        $storeRows = $stores->map(function (AffiliateStore $s) use ($ourClicks, $orders, $ordersEver, $visits, $paid) {
            $own = $s->brand_id ? $ourClicks->get($s->brand_id) : null;
            $o = $orders->get($s->id);
            $stats = $s->stats ?? [];
            // GoAffPro sends totals only for a store with sales, and
            // leaves commission_paid out until it has paid something.
            $earned = isset($stats['sale_commission_earned']) || isset($stats['other_commission_earned'])
                ? (float) ($stats['sale_commission_earned'] ?? 0) + (float) ($stats['other_commission_earned'] ?? 0)
                : null;
            $paidAllTime = $earned !== null ? (float) ($stats['commission_paid'] ?? 0) : null;

            return [
                'key' => "store-{$s->id}",
                'store_id' => $s->id,
                'brand_id' => $s->brand_id,
                'slug' => $s->brand?->slug,
                'name' => $s->brand?->name ?? $s->name ?? "Store {$s->external_id}",
                'store_name' => $s->name,
                'website' => $s->website,
                'linked' => $s->brand_id !== null,
                'platform' => $s->platform,
                'status' => $s->status,
                'currency' => $s->currency ?: ($stats['currency'] ?? 'USD'),
                'commission_rate_pct' => null,
                'our_clicks' => (int) ($own->clicks ?? 0),
                'our_est_commission' => (float) ($own->est_commission ?? 0),
                'visits' => (int) ($visits[$s->id] ?? 0),
                'orders' => (int) ($o->orders ?? 0),
                'sales' => (float) ($o->sales ?? 0),
                'commission' => (float) ($o->commission ?? 0),
                'paid' => (float) ($paid[$s->id] ?? 0),
                'earned_all_time' => $earned,
                'paid_all_time' => $paidAllTime,
                'owed' => $earned !== null ? round($earned - $paidAllTime, 2) : null,
                // GoAffPro's totals can count fewer orders than its own
                // order list (seen 24 Dec 2026). "Owed" comes from the
                // totals, so the row says when the two disagree.
                'orders_ever' => (int) ($ordersEver[$s->id] ?? 0),
                'orders_in_totals' => $s->synced_at ? (int) ($stats['total_sales'] ?? 0) : null,
                'synced' => $s->synced_at?->diffForHumans(),
                'stale' => !$s->synced_at || $s->synced_at->lt(now()->subDays(2)),
                'sync_error' => $s->sync_error,
            ];
        });

        // Vendors with no store on a feed: our clicks only.
        $withStore = $stores->pluck('brand_id')->filter()->flip();
        $brandRows = $brands->reject(fn ($b) => $withStore->has($b->id))->map(function ($b) use ($ourClicks) {
            $vs = $b->vendorSetting;
            $own = $ourClicks->get($b->id);

            return [
                'key' => "brand-{$b->id}",
                'store_id' => null,
                'brand_id' => $b->id,
                'slug' => $b->slug,
                'name' => $b->name,
                'linked' => true,
                'platform' => $vs?->affiliate_platform ?: 'none',
                'commission_rate_pct' => $vs?->commission_rate_pct ? (float) $vs->commission_rate_pct : null,
                'has_settings' => $vs !== null,
                'our_clicks' => (int) ($own->clicks ?? 0),
                'our_est_commission' => (float) ($own->est_commission ?? 0),
            ];
        });

        // A row with no figure for the chosen column counts as zero.
        // Ties fall back to commission, then our clicks, then name.
        $rows = $storeRows->concat($brandRows)
            ->sort(function (array $a, array $b) use ($sort, $dir) {
                $order = $sort === 'name'
                    ? strcasecmp($a['name'], $b['name'])
                    : ($a[$sort] ?? 0) <=> ($b[$sort] ?? 0);
                if ($order !== 0) {
                    return $dir === 'asc' ? $order : -$order;
                }

                return [$b['commission'] ?? 0, $b['our_clicks'], $a['name']]
                    <=> [$a['commission'] ?? 0, $a['our_clicks'], $b['name']];
            })
            ->values();

        // Money is never added across currencies.
        $money = $storeRows->groupBy('currency')->map(fn ($group, $currency) => [
            'currency' => $currency,
            'sales' => round($group->sum('sales'), 2),
            'commission' => round($group->sum('commission'), 2),
            'paid' => round($group->sum('paid'), 2),
            'owed' => round($group->sum(fn ($r) => $r['owed'] ?? 0), 2),
        ])->sortByDesc('commission')->values();

        return [
            'rows' => $rows,
            'money' => $money,
            'totals' => [
                'our_clicks' => (int) $ourClicks->sum('clicks'),
                'our_est_commission' => (float) $ourClicks->sum('est_commission'),
                'visits' => $storeRows->sum('visits'),
                'orders' => $storeRows->sum('orders'),
                'stores' => $stores->count(),
                'stores_unlinked' => $stores->whereNull('brand_id')->count(),
            ],
            'brand_options' => $brands->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values(),
        ];
    }

    private function orders($since, ?int $storeId, string $sort, string $dir)
    {
        $column = ['date' => 'ordered_at', 'total' => 'total', 'commission' => 'commission'][$sort];

        return AffiliateOrder::query()
            ->with('store.brand:id,name')
            ->where('ordered_at', '>=', $since)
            ->when($storeId, fn ($q) => $q->where('affiliate_store_id', $storeId))
            ->orderBy($column, $dir)
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (AffiliateOrder $o) => [
                'id' => $o->id,
                'vendor' => $this->storeLabel($o->store),
                'number' => $o->number ?? $o->external_id,
                'total' => $o->total !== null ? (float) $o->total : null,
                'commission' => $o->commission !== null ? (float) $o->commission : null,
                'currency' => $o->currency ?: 'USD',
                'sub_id' => $o->sub_id,
                'at' => $o->ordered_at?->toIso8601String(),
            ]);
    }

    private function traffic($since, ?int $storeId, string $dir)
    {
        $page = AffiliateVisit::query()
            ->with('store.brand:id,name')
            ->where('visited_at', '>=', $since)
            ->when($storeId, fn ($q) => $q->where('affiliate_store_id', $storeId))
            ->orderBy('visited_at', $dir)
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // The order number for each visit on this page that ended in one.
        $ids = $page->getCollection()->pluck('order_external_id')->filter()->unique();
        $orders = $ids->isEmpty() ? collect() : AffiliateOrder::query()
            ->whereIn('external_id', $ids)
            ->get(['affiliate_store_id', 'external_id', 'number'])
            ->keyBy(fn ($o) => "{$o->affiliate_store_id}:{$o->external_id}");

        return $page->through(fn (AffiliateVisit $v) => [
            'id' => $v->id,
            'vendor' => $this->storeLabel($v->store),
            'landing_url' => $v->landing_url,
            'order' => $v->order_external_id
                ? ($orders->get("{$v->affiliate_store_id}:{$v->order_external_id}")?->number ?? $v->order_external_id)
                : null,
            'at' => $v->visited_at?->toIso8601String(),
        ]);
    }

    private function payouts($since, ?int $storeId, string $sort, string $dir)
    {
        $column = ['date' => 'paid_at', 'amount' => 'amount'][$sort];

        return AffiliatePayout::query()
            ->with('store.brand:id,name')
            ->where('paid_at', '>=', $since)
            ->when($storeId, fn ($q) => $q->where('affiliate_store_id', $storeId))
            ->orderBy($column, $dir)
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (AffiliatePayout $p) => [
                'id' => $p->id,
                'vendor' => $this->storeLabel($p->store),
                'amount' => $p->amount !== null ? (float) $p->amount : null,
                'currency' => $p->currency ?: 'USD',
                'payment_method' => $p->payment_method,
                'at' => $p->paid_at?->toIso8601String(),
            ]);
    }

    private function storeLabel(?AffiliateStore $store): string
    {
        return $store?->brand?->name ?? $store?->name ?? 'Unknown store';
    }
}
