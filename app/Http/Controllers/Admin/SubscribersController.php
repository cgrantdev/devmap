<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\NewsletterConfirmMail;
use App\Mail\WeeklyDealsMail;
use App\Models\NewsletterSubscriber;
use App\Models\PriceAlert;
use App\Models\Setting;
use App\Support\Newsletter\Newsletter;
use App\Support\Newsletter\WeeklyDigest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /admin/subscribers: the email list (Dec 8 2026). Counts, the latest
 * signups, CSV export, a preview and test send of the weekly email, the
 * mailing address every marketing email prints, and confirmation emails
 * for addresses that signed up before double opt-in. Nothing here sends
 * anything unless an admin clicks it. Blocked for the SEO agency;
 * admin_viewer can look but not send or change.
 */
class SubscribersController extends Controller
{
    private const RECENT = 100;

    /** Confirmation emails sent per click for pre-Dec 8 signups. */
    private const LEGACY_BATCH = 50;

    public function index(Request $request)
    {
        $ready = NewsletterSubscriber::ready();

        $counts = [
            'total' => NewsletterSubscriber::query()->count(),
            'last_7_days' => NewsletterSubscriber::query()->where('created_at', '>=', now()->subDays(7))->count(),
        ];
        if ($ready) {
            $counts += [
                'confirmed' => NewsletterSubscriber::query()->reachable()->count(),
                'weekly' => NewsletterSubscriber::query()->reachable()->where('wants_weekly', true)->count(),
                'pending' => NewsletterSubscriber::query()
                    ->whereNull('confirmed_at')->whereNotNull('confirmation_sent_at')->whereNull('unsubscribed_at')->count(),
                'legacy' => $this->legacyQuery()->count(),
                'unsubscribed' => NewsletterSubscriber::query()->whereNotNull('unsubscribed_at')->count(),
                'alerts' => PriceAlert::query()
                    ->whereNotNull('baseline_at')
                    ->whereHas('subscriber', fn ($q) => $q->reachable())
                    ->count(),
            ];
        }

        $sources = NewsletterSubscriber::query()
            ->selectRaw('source, COUNT(*) AS total')
            ->groupBy('source')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['source' => (string) $row->source, 'total' => (int) $row->total])
            ->all();

        $topAlerts = $ready
            ? PriceAlert::query()
                ->selectRaw('kind, product_category_id, brand_id, COUNT(*) AS total')
                ->whereNotNull('baseline_at')
                ->groupBy('kind', 'product_category_id', 'brand_id')
                ->orderByDesc('total')
                ->limit(10)
                ->with(['category:id,name,slug', 'brand:id,name,slug'])
                ->get()
                ->map(fn (PriceAlert $alert) => [
                    'name' => $alert->targetName(),
                    'kind' => $alert->kind,
                    'url' => $alert->pagePath(),
                    'total' => (int) $alert->total,
                ])
                ->all()
            : [];

        $recent = NewsletterSubscriber::query()
            ->when($ready, fn ($q) => $q->withCount('alerts'))
            ->orderByDesc('id')
            ->limit(self::RECENT)
            ->get()
            ->map(fn (NewsletterSubscriber $subscriber) => [
                'id' => $subscriber->id,
                'email' => $subscriber->email,
                'source' => $subscriber->source,
                'status' => $this->status($subscriber, $ready),
                'weekly' => $ready ? (bool) $subscriber->wants_weekly : null,
                'alerts' => $ready ? (int) $subscriber->alerts_count : 0,
                'page' => $ready ? $subscriber->signup_path : null,
                'signed_up' => $subscriber->created_at?->format('M j, Y'),
            ])
            ->all();

        $savedAddress = (string) Setting::query()->where('key', Newsletter::ADDRESS_SETTING)->value('value');

        return Inertia::render('Admin/Subscribers/Index', [
            'ready' => $ready,
            'counts' => $counts,
            'sources' => $sources,
            'topAlerts' => $topAlerts,
            'recent' => $recent,
            'address' => $savedAddress,
            'addressInUse' => Newsletter::postalAddress(),
            'canWrite' => ($request->user()?->role ?? '') === 'admin',
            'legacyBatch' => self::LEGACY_BATCH,
        ]);
    }

    public function export(): StreamedResponse
    {
        $ready = NewsletterSubscriber::ready();

        return response()->streamDownload(function () use ($ready) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['email', 'status', 'weekly_email', 'price_alerts', 'source', 'signup_page', 'signed_up', 'confirmed', 'unsubscribed']);
            NewsletterSubscriber::query()
                ->when($ready, fn ($q) => $q->withCount('alerts'))
                ->chunkById(500, function ($subscribers) use ($out, $ready) {
                    foreach ($subscribers as $subscriber) {
                        fputcsv($out, array_map(fn ($cell) => $this->csvCell($cell), [
                            $subscriber->email,
                            $this->status($subscriber, $ready),
                            $ready ? ($subscriber->wants_weekly ? 'yes' : 'no') : '',
                            $ready ? (int) $subscriber->alerts_count : '',
                            $subscriber->source,
                            $ready ? $subscriber->signup_path : '',
                            $subscriber->created_at?->toDateTimeString(),
                            $ready ? $subscriber->confirmed_at?->toDateTimeString() : '',
                            $ready ? $subscriber->unsubscribed_at?->toDateTimeString() : '',
                        ]));
                    }
                });
            fclose($out);
        }, 'peptidemap-subscribers-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** This week's email as it would go out now, for viewing in a tab. */
    public function preview(Request $request): Response
    {
        $digest = WeeklyDigest::build();
        if (WeeklyDigest::isEmpty($digest)) {
            return response('<p style="font-family:sans-serif;padding:24px;">No price drops, sales or new vendors in the last 7 days, so this week\'s email would not go out.</p>');
        }
        $mail = new WeeklyDealsMail(
            $this->sampleSubscriber((string) $request->user()?->email),
            $digest,
            Newsletter::postalAddress() ?? Newsletter::ADDRESS_PLACEHOLDER,
        );

        return response($mail->render());
    }

    /** Send this week's email to the signed-in admin only. */
    public function sendTest(Request $request): RedirectResponse
    {
        $to = (string) $request->user()?->email;
        $digest = WeeklyDigest::build();
        try {
            Mail::to($to)->send(new WeeklyDealsMail(
                $this->sampleSubscriber($to),
                $digest,
                Newsletter::postalAddress() ?? Newsletter::ADDRESS_PLACEHOLDER,
            ));
        } catch (\Throwable $e) {
            Log::warning('Weekly email test send failed', ['error' => $e->getMessage()]);

            return back()->with('error', 'The test email did not send: '.Str::limit($e->getMessage(), 200));
        }

        $note = WeeklyDigest::isEmpty($digest) ? ' This week has nothing in it, so the real send would skip it.' : '';

        return back()->with('success', "Test weekly email sent to {$to}.{$note}");
    }

    public function saveAddress(Request $request): RedirectResponse
    {
        $data = $request->validate(['address' => ['nullable', 'string', 'max:300']]);
        $lines = preg_split('/\R/', (string) ($data['address'] ?? '')) ?: [];
        $address = implode(', ', array_filter(array_map(fn ($line) => trim(preg_replace('/\s+/', ' ', $line)), $lines)));

        Setting::query()->updateOrCreate(
            ['key' => Newsletter::ADDRESS_SETTING],
            ['value' => $address !== '' ? $address : null],
        );

        return back()->with('success', $address !== ''
            ? 'Mailing address saved. It prints at the bottom of the weekly email and price alerts.'
            : 'Mailing address cleared.');
    }

    /**
     * Ask people who signed up before double opt-in (Dec 8 2026) to
     * confirm, LEGACY_BATCH per click. Until they do, they get nothing.
     */
    public function confirmLegacy(): RedirectResponse
    {
        if (! NewsletterSubscriber::ready()) {
            return back()->with('error', 'The email list tables are not set up yet (migrations pending).');
        }
        @set_time_limit(300);

        $sent = 0;
        $failed = 0;
        foreach ($this->legacyQuery()->orderBy('id')->limit(self::LEGACY_BATCH)->get() as $subscriber) {
            $subscriber->ensureTokens();
            $subscriber->save();
            try {
                Mail::to($subscriber->email)->send(new NewsletterConfirmMail($subscriber));
                $subscriber->forceFill(['confirmation_sent_at' => now()])->save();
                $sent++;
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('Legacy confirmation email failed', ['subscriber_id' => $subscriber->id, 'error' => $e->getMessage()]);
            }
        }
        $left = $this->legacyQuery()->count();

        $message = "Sent {$sent} confirmation email".($sent === 1 ? '' : 's').'.'
            .($failed ? " {$failed} failed (see the log)." : '')
            .($left ? " {$left} left to send." : ' All sent.');

        return back()->with($failed && ! $sent ? 'error' : 'success', $message);
    }

    /** Delete an address and its alerts (a removal request). */
    public function destroy(NewsletterSubscriber $subscriber): RedirectResponse
    {
        $email = $subscriber->email;
        if (NewsletterSubscriber::ready()) {
            $subscriber->alerts()->delete();
        }
        $subscriber->delete();

        return back()->with('success', "Deleted {$email}.");
    }

    private function legacyQuery()
    {
        return NewsletterSubscriber::query()
            ->whereNull('confirmed_at')
            ->whereNull('confirmation_sent_at')
            ->whereNull('unsubscribed_at');
    }

    private function status(NewsletterSubscriber $subscriber, bool $ready): string
    {
        if (! $ready) {
            return 'signed up';
        }
        if ($subscriber->unsubscribed_at) {
            return 'unsubscribed';
        }
        if ($subscriber->confirmed_at) {
            return 'confirmed';
        }

        return $subscriber->confirmation_sent_at ? 'awaiting confirmation' : 'not asked yet';
    }

    /** An unsaved subscriber for previews: its links lead nowhere. */
    private function sampleSubscriber(string $email): NewsletterSubscriber
    {
        $subscriber = new NewsletterSubscriber(['email' => $email, 'source' => 'footer']);
        $subscriber->wants_weekly = true;
        $subscriber->confirm_token = Str::random(48);
        $subscriber->unsubscribe_token = Str::random(48);

        return $subscriber;
    }

    /** Spreadsheet apps run cells that start with = + - @ as formulas. */
    private function csvCell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
