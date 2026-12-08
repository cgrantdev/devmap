<?php

namespace App\Console\Commands;

use App\Mail\PriceAlertMail;
use App\Models\NewsletterSubscriber;
use App\Models\PriceAlert;
use App\Support\Newsletter\CompoundPrice;
use App\Support\Newsletter\Newsletter;
use App\Support\Newsletter\PriceDrops;
use App\Support\Newsletter\VendorSales;
use App\Support\Newsletter\WeeklyDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The "email me when prices drop" boxes (Colin, Dec 8 2026), once a day:
 *
 * - compound (compare page): the lowest price per mg is at least
 *   --compound-drop % below where the alert started or last fired.
 * - vendor (coupon page): listings at least --vendor-drop % cheaper since
 *   then, or a sale or boosted code that went live since then.
 *
 * One email per person with everything that fired. An alert that fires
 * starts again from the new prices, and waits --cooldown days before it
 * can fire again. Nothing sends until the mailing address is set at
 * /admin/subscribers. Separate from alerts:send-price-drops, which is the
 * logged-in wishlist digest.
 */
class SendEmailPriceAlerts extends Command
{
    protected $signature = 'alerts:send-email-alerts
        {--dry-run : List what would be sent; send nothing and change nothing}
        {--compound-drop=5 : Minimum % fall in a compound\'s lowest price per mg}
        {--vendor-drop=10 : Minimum % fall for a vendor\'s listing}
        {--cooldown=3 : Days before the same alert can fire again}';

    protected $description = 'Email price drop alerts set on compare and coupon pages.';

    /** Most alerts in one email; the rest wait for the next run. */
    private const MAX_ITEMS = 10;

    /** Most listings shown for one vendor. */
    private const MAX_VENDOR_DROPS = 6;

    /** The src tag on /go/ links in alert emails. */
    private const SRC = 'email-alert';

    /** @var array<int, array<string, mixed>|null> lowest price per mg by compound, per run */
    private array $lowestByCategory = [];

    public function handle(): int
    {
        if (! NewsletterSubscriber::ready()) {
            $this->error('The email list migrations have not run. Nothing sent.');

            return self::FAILURE;
        }

        $this->lowestByCategory = [];
        $dryRun = (bool) $this->option('dry-run');
        $address = Newsletter::postalAddress();
        if ($address === null && ! $dryRun) {
            $this->warn('No mailing address is set (/admin/subscribers). No alerts sent.');

            return self::SUCCESS;
        }

        $compoundPct = (float) $this->option('compound-drop');
        $vendorPct = (float) $this->option('vendor-drop');
        $cooldown = max(0, (int) $this->option('cooldown'));

        /** @var array<int, list<array{alert: PriceAlert, item: array<string, mixed>}>> $bySubscriber */
        $bySubscriber = [];
        PriceAlert::query()
            ->whereNotNull('baseline_at')
            ->whereHas('subscriber', fn ($q) => $q->reachable())
            ->where(fn ($q) => $q->whereNull('last_alerted_at')
                ->orWhere('last_alerted_at', '<=', now()->subDays($cooldown)))
            ->with([
                'subscriber',
                'category',
                'brand' => fn ($q) => $q->forPublic(),
                'brand.vendorSetting' => fn ($q) => $q->forPublic(true),
            ])
            ->chunkById(200, function ($alerts) use (&$bySubscriber, $compoundPct, $vendorPct, $dryRun) {
                foreach ($alerts as $alert) {
                    $item = $alert->kind === PriceAlert::KIND_COMPOUND
                        ? $this->compoundItem($alert, $compoundPct, $dryRun)
                        : $this->vendorItem($alert, $vendorPct);
                    if ($item !== null && count($bySubscriber[$alert->newsletter_subscriber_id] ?? []) < self::MAX_ITEMS) {
                        $bySubscriber[$alert->newsletter_subscriber_id][] = ['alert' => $alert, 'item' => $item];
                    }
                }
            });

        $sent = 0;
        $failed = 0;
        foreach ($bySubscriber as $entries) {
            $subscriber = $entries[0]['alert']->subscriber;
            $items = array_map(fn (array $entry) => $entry['item'], $entries);

            if ($dryRun) {
                $this->line(sprintf('[DRY-RUN] subscriber #%d: %s', $subscriber->id, implode(' | ', array_column($items, 'subject'))));
                $sent++;

                continue;
            }

            try {
                Mail::to($subscriber->email)->send(new PriceAlertMail($subscriber, $items, $address));
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('Price alert email failed', ['subscriber_id' => $subscriber->id, 'error' => $e->getMessage()]);

                continue;
            }
            $sent++;

            // Start again from today's prices.
            foreach ($entries as $entry) {
                $entry['alert']->forceFill($entry['item']['next'] + [
                    'baseline_at' => now(),
                    'last_alerted_at' => now(),
                ])->save();
            }
        }

        $mode = $dryRun ? ' [DRY-RUN]' : '';
        $this->info("Price alerts done{$mode}. emails={$sent} failed={$failed}");

        return self::SUCCESS;
    }

    /** @return array<string, mixed>|null */
    private function compoundItem(PriceAlert $alert, float $minPct, bool $dryRun): ?array
    {
        $category = $alert->category;
        if (! $category) {
            return null;
        }
        if (! array_key_exists($category->id, $this->lowestByCategory)) {
            $this->lowestByCategory[$category->id] = CompoundPrice::lowest($category);
        }
        $lowest = $this->lowestByCategory[$category->id];
        if ($lowest === null) {
            return null;
        }

        $new = (float) $lowest['usd_per_mg'];
        $baseline = (float) $alert->baseline_usd_per_mg;
        if ($baseline <= 0) {
            // It started when no price per mg could be worked out. Start
            // from today's instead of calling that a drop.
            if (! $dryRun) {
                $alert->forceFill(['baseline_usd_per_mg' => $new])->save();
            }

            return null;
        }

        $pct = ($baseline - $new) / $baseline * 100;
        if ($pct < $minPct) {
            return null;
        }

        $name = $alert->targetName();

        return [
            'kind' => PriceAlert::KIND_COMPOUND,
            'alert_id' => $alert->id,
            'name' => $name,
            'subject' => sprintf('%s price drop: $%s/mg at %s', $name, number_format($new, 2), $lowest['vendor']),
            'old_per_mg' => $baseline,
            'new_per_mg' => $new,
            'drop_label' => WeeklyDigest::pct($pct),
            'since_label' => $this->sinceLabel($alert),
            'vendor' => (string) $lowest['vendor'],
            'listing' => (string) $lowest['listing'],
            'size_mg' => $lowest['size_mg'],
            'listed_usd' => (float) $lowest['listed_usd'],
            'product_url' => url((string) $lowest['url']),
            'page_url' => url($alert->pagePath()),
            'stop_url' => $alert->subscriber->unsubscribeUrl(null, $alert->id),
            'next' => ['baseline_usd_per_mg' => $new],
        ];
    }

    /** @return array<string, mixed>|null */
    private function vendorItem(PriceAlert $alert, float $minPct): ?array
    {
        $brand = $alert->brand;
        if (! $brand || ! $brand->is_active) {
            return null;
        }
        $since = Carbon::instance($alert->baseline_at);

        $drops = array_map(
            fn (array $drop) => WeeklyDigest::presentDrop($drop, self::SRC),
            array_slice(PriceDrops::since($since, $minPct, (int) $brand->id), 0, self::MAX_VENDOR_DROPS)
        );

        $sales = [];
        $boost = $brand->vendorSetting ? VendorSales::boost($brand->vendorSetting) : null;
        $seen = $alert->seen_boost_expires_at;
        if ($boost && (! $seen || $boost['expires_at']->getTimestamp() !== $seen->getTimestamp())) {
            $sales[] = ['title' => $boost['title'], 'code' => null, 'ends' => $boost['ends'], 'detail' => null];
        }
        foreach (VendorSales::livePromotions((int) $brand->id) as $promotion) {
            if (VendorSales::wentLiveAt($promotion)->gt($since)) {
                $sales[] = VendorSales::presentPromotion($promotion);
            }
        }

        if ($drops === [] && $sales === []) {
            return null;
        }

        $name = (string) $brand->name;
        $dropCount = count($drops);
        $dropText = $dropCount.' listing'.($dropCount === 1 ? '' : 's').' cheaper';
        if ($sales !== [] && $drops !== []) {
            $headline = "{$name}: a new sale and {$dropText}";
        } elseif ($sales !== []) {
            $headline = count($sales) === 1 ? "{$name}: {$sales[0]['title']}" : "{$name}: new sales";
        } else {
            $headline = "{$name}: {$dropText}";
        }

        return [
            'kind' => PriceAlert::KIND_VENDOR,
            'alert_id' => $alert->id,
            'name' => $name,
            'subject' => $headline,
            'headline' => $headline,
            'since_label' => $this->sinceLabel($alert),
            'drops' => $drops,
            'sales' => $sales,
            'page_url' => VendorSales::vendorUrl($brand->slug, $brand->vendorSetting?->coupon_code),
            'stop_url' => $alert->subscriber->unsubscribeUrl(null, $alert->id),
            'next' => ['seen_boost_expires_at' => $boost['expires_at'] ?? $seen],
        ];
    }

    /** "started on Dec 8" or "last went out on Dec 8". */
    private function sinceLabel(PriceAlert $alert): string
    {
        $day = Carbon::instance($alert->baseline_at)->setTimezone('America/New_York')->format('M j');

        return $alert->last_alerted_at ? "last went out on {$day}" : "started on {$day}";
    }
}
