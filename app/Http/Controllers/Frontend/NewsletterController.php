<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Mail\NewsletterConfirmMail;
use App\Models\Brand;
use App\Models\NewsletterSubscriber;
use App\Models\PriceAlert;
use App\Models\ProductCategory;
use App\Support\CompareSlug;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use RalphJSmit\Laravel\SEO\Support\SEOData;
use Symfony\Component\HttpFoundation\Response;

/**
 * Email signups (Colin, Dec 8 2026): the footer form, the slide-in, the
 * coming-soon page, and the "email me when prices drop" boxes on compare
 * and coupon pages. Every address confirms by email before it gets
 * anything (double opt-in), and every email links to the unsubscribe
 * page. Mail goes out through the app mailer (SendLayer).
 */
class NewsletterController extends Controller
{
    /** Minutes before the same address can get another confirmation. */
    private const RESEND_MINUTES = 10;

    /** Confirmation emails per address per day, so nobody can flood an inbox. */
    private const CONFIRMS_PER_DAY = 3;

    /** Signup attempts per IP per hour. */
    private const ATTEMPTS_PER_IP = 20;

    /**
     * Confirmation emails per hour across the whole site. A backstop for
     * the per-IP limit (the IP comes from Cloudflare's header, which a
     * request sent straight to the server could fake), so nobody can use
     * the form to mail thousands of strangers from our sending account.
     */
    private const CONFIRMS_PER_HOUR_SITE = 100;

    private const SITE_KEY = 'newsletter-confirm-site';

    public function subscribe(Request $request): JsonResponse
    {
        // Bots fill in every field; people never see this one. Answer as
        // if it worked and store nothing.
        if (trim((string) $request->input('website', '')) !== '') {
            return $this->ok('confirm');
        }

        $ipKey = 'newsletter-ip:'.$this->clientIp($request);
        if (RateLimiter::tooManyAttempts($ipKey, self::ATTEMPTS_PER_IP)) {
            return response()->json([
                'ok' => false,
                'message' => 'Too many signups from this connection. Please try again later.',
            ], 429);
        }
        RateLimiter::hit($ipKey, 3600);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc,filter', 'max:255'],
            'source' => ['nullable', 'string', 'max:32'],
            'path' => ['nullable', 'string', 'max:500'],
            'weekly' => ['nullable', 'boolean'],
            'alert' => ['nullable', 'array'],
            'alert.kind' => ['required_with:alert', 'string', 'in:'.implode(',', PriceAlert::KINDS)],
            'alert.slug' => ['required_with:alert', 'string', 'max:191'],
        ]);

        $email = strtolower(trim($validated['email']));
        $source = $validated['source'] ?? 'coming_soon';
        if (! in_array($source, NewsletterSubscriber::SOURCES, true)) {
            $source = 'other';
        }

        // Old schema (the Dec 8 migrations did not run): store the address
        // the old way and send nothing.
        if (! NewsletterSubscriber::ready()) {
            NewsletterSubscriber::firstOrCreate(['email' => $email], ['source' => $source]);

            return $this->ok('subscribed', "You're on the list!");
        }

        // Checked before anything is stored, so a flood leaves no rows
        // behind for the "ask older signups to confirm" button to email.
        if (RateLimiter::tooManyAttempts(self::SITE_KEY, self::CONFIRMS_PER_HOUR_SITE)) {
            if (Cache::add(self::SITE_KEY.':logged', true, 3600)) {
                Log::warning('Newsletter signups paused for up to an hour: site-wide confirmation email cap reached', [
                    'cap_per_hour' => self::CONFIRMS_PER_HOUR_SITE,
                ]);
            }

            return response()->json([
                'ok' => false,
                'message' => 'Signups are busy right now. Please try again in an hour.',
            ], 429);
        }

        $target = null;
        if (! empty($validated['alert'])) {
            $target = $this->alertTarget($validated['alert']['kind'], $validated['alert']['slug']);
            if (! $target) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Alerts are not available for this page.',
                    'errors' => ['alert' => ['Alerts are not available for this page.']],
                ], 422);
            }
        }
        $wantsWeekly = $target === null || (bool) ($validated['weekly'] ?? false);

        $subscriber = $this->findOrCreate($email, $source, $wantsWeekly, $request, $validated['path'] ?? null);
        if ($wantsWeekly && ! $subscriber->wants_weekly) {
            $subscriber->wants_weekly = true;
        }
        $subscriber->ensureTokens();
        $subscriber->save();

        $alert = null;
        if ($target) {
            $alert = PriceAlert::firstOrCreate([
                'newsletter_subscriber_id' => $subscriber->id,
                'kind' => $target['kind'],
                'product_category_id' => $target['category']?->id,
                'brand_id' => $target['brand']?->id,
            ]);
            $alert->setRelation('category', $target['category']);
            $alert->setRelation('brand', $target['brand']);
        }

        // Already confirmed: nothing to confirm again.
        if ($subscriber->isReachable()) {
            if ($alert && ! $alert->isWatching()) {
                $alert->startWatching();
            }

            return $this->ok('subscribed', $alert
                ? "Done. We'll email you when {$alert->targetName()} prices drop."
                : "You're already on the list.");
        }

        // A confirmation went out moments ago, or the daily cap is reached:
        // point them at the email they have.
        $confirmKey = 'newsletter-confirm:'.sha1($email);
        $sentRecently = $subscriber->confirmation_sent_at
            && $subscriber->confirmation_sent_at->gt(now()->subMinutes(self::RESEND_MINUTES));
        if ($sentRecently || RateLimiter::tooManyAttempts($confirmKey, self::CONFIRMS_PER_DAY)) {
            return $this->ok('confirm');
        }

        try {
            Mail::to($subscriber->email)->send(new NewsletterConfirmMail($subscriber, $this->pendingAlertNames($subscriber)));
        } catch (\Throwable $e) {
            Log::warning('Newsletter confirmation email failed', [
                'subscriber_id' => $subscriber->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => "We couldn't send the confirmation email just now. Please try again in a few minutes.",
            ], 503);
        }
        RateLimiter::hit($confirmKey, 86400);
        RateLimiter::hit(self::SITE_KEY, 3600);
        $subscriber->forceFill(['confirmation_sent_at' => now()])->save();

        return $this->ok('confirm');
    }

    /** The link in the confirmation email. */
    public function confirm(string $token): Response
    {
        if (! NewsletterSubscriber::ready()) {
            abort(404);
        }

        $subscriber = NewsletterSubscriber::query()->where('confirm_token', $token)->first();
        if (! $subscriber) {
            return $this->page('invalid');
        }
        if ($subscriber->isReachable()) {
            return $this->page('confirmed', $subscriber);
        }
        // Expired, or sent before they unsubscribed: an old email must not
        // sign them back up.
        $sentBeforeUnsubscribe = $subscriber->unsubscribed_at
            && (! $subscriber->confirmation_sent_at || $subscriber->unsubscribed_at->gte($subscriber->confirmation_sent_at));
        if (! $subscriber->confirmLinkFresh() || $sentBeforeUnsubscribe) {
            return $this->page('expired', $subscriber);
        }

        $subscriber->forceFill([
            'confirmed_at' => now(),
            'unsubscribed_at' => null,
        ])->save();

        $subscriber->alerts()
            ->whereNull('baseline_at')
            ->with(['category', 'brand'])
            ->get()
            ->each(fn (PriceAlert $alert) => $alert->startWatching());

        return $this->page('confirmed', $subscriber);
    }

    /**
     * The unsubscribe link: a page with a button, so a mail scanner that
     * opens links cannot unsubscribe anyone. ?list=weekly|alerts or
     * ?alert={id} narrows the choice; neither means every email.
     */
    public function unsubscribePage(Request $request, string $token): Response
    {
        $subscriber = $this->subscriberForToken($token);
        if (! $subscriber) {
            return $this->page('invalid');
        }

        [$scope, $alert] = $this->scope($request, $subscriber);
        if ($scope === 'alert' && ! $alert) {
            // Already stopped.
            return $this->page('unsubscribed', $subscriber, ['scope' => 'alert']);
        }

        return $this->page('unsubscribe', $subscriber, [
            'scope' => $scope,
            'alert' => $alert ? ['id' => $alert->id, 'name' => $alert->targetName()] : null,
            'action' => route('newsletter.unsubscribe.post', ['token' => $token]),
        ]);
    }

    /**
     * Unsubscribe. Also the RFC 8058 one-click target: mail apps POST
     * "List-Unsubscribe=One-Click" to the header URL, scope in its query.
     */
    public function unsubscribe(Request $request, string $token): Response
    {
        $oneClick = $request->input('List-Unsubscribe') === 'One-Click';
        $subscriber = $this->subscriberForToken($token);
        if (! $subscriber) {
            return $oneClick ? response('Unknown link.', 404) : $this->page('invalid');
        }

        [$scope, $alert] = $this->scope($request, $subscriber);
        $name = $alert?->targetName();

        if ($scope === 'alert') {
            // A missing alert was already stopped: nothing else changes.
            $alert?->delete();
        } elseif ($scope === 'alerts') {
            $subscriber->alerts()->delete();
        } elseif ($scope === 'weekly') {
            $subscriber->forceFill(['wants_weekly' => false])->save();
        } else {
            $subscriber->alerts()->delete();
            $subscriber->forceFill([
                'wants_weekly' => false,
                'unsubscribed_at' => $subscriber->unsubscribed_at ?? now(),
            ])->save();
        }

        if ($oneClick) {
            return response('Unsubscribed.', 200);
        }

        return $this->page('unsubscribed', $subscriber->fresh(), [
            'scope' => $scope,
            'alert' => $name ? ['id' => null, 'name' => $name] : null,
        ]);
    }

    /**
     * What the link or button is for: all, weekly, alerts, or alert. An
     * alert that is already gone comes back as [alert, null] (nothing
     * left to stop), never as a wider scope.
     *
     * @return array{0: string, 1: PriceAlert|null}
     */
    private function scope(Request $request, NewsletterSubscriber $subscriber): array
    {
        $alertId = (int) $request->input('alert', 0);
        if ($alertId > 0) {
            return ['alert', $subscriber->alerts()->with(['category', 'brand'])->whereKey($alertId)->first()];
        }
        $list = (string) $request->input('list', '');

        return [in_array($list, NewsletterSubscriber::LISTS, true) ? $list : 'all', null];
    }

    /** The visitor's IP; Cloudflare's header first when the site is behind it. */
    private function clientIp(Request $request): string
    {
        $forwarded = trim((string) $request->header('CF-Connecting-IP', ''));

        return filter_var($forwarded, FILTER_VALIDATE_IP) ? $forwarded : (string) $request->ip();
    }

    private function subscriberForToken(string $token): ?NewsletterSubscriber
    {
        if (! NewsletterSubscriber::ready()) {
            return null;
        }

        return NewsletterSubscriber::query()->where('unsubscribe_token', $token)->first();
    }

    private function findOrCreate(string $email, string $source, bool $wantsWeekly, Request $request, ?string $path): NewsletterSubscriber
    {
        $existing = NewsletterSubscriber::query()->where('email', $email)->first();
        if ($existing) {
            return $existing;
        }

        $subscriber = new NewsletterSubscriber(['email' => $email, 'source' => $source]);
        $subscriber->wants_weekly = $wantsWeekly;
        $subscriber->signup_ip = $this->clientIp($request);
        $subscriber->signup_path = $path !== null ? mb_substr(strtok($path, '?#') ?: '/', 0, 191) : null;
        $subscriber->ensureTokens();
        try {
            $subscriber->save();
        } catch (UniqueConstraintViolationException) {
            // The same address sent twice at once; use the row that won.
            return NewsletterSubscriber::query()->where('email', $email)->firstOrFail();
        }

        return $subscriber;
    }

    /**
     * @return array{kind: string, category: ?ProductCategory, brand: ?Brand}|null
     */
    private function alertTarget(string $kind, string $slug): ?array
    {
        $slug = trim($slug);
        if ($kind === PriceAlert::KIND_COMPOUND) {
            $category = ProductCategory::query()->where('is_active', true)->where('slug', $slug)->first();
            if (! $category) {
                $canonical = CompareSlug::canonical($slug);
                $category = $canonical ? ProductCategory::findForCompareSlug($canonical) : null;
            }

            return $category ? ['kind' => $kind, 'category' => $category, 'brand' => null] : null;
        }

        $brand = Brand::query()->where('is_active', true)->where('slug', $slug)->first();

        return $brand ? ['kind' => $kind, 'category' => null, 'brand' => $brand] : null;
    }

    /** @return list<string> */
    private function pendingAlertNames(NewsletterSubscriber $subscriber): array
    {
        return $subscriber->alerts()
            ->whereNull('baseline_at')
            ->with(['category:id,name,slug', 'brand:id,name,slug'])
            ->orderBy('id')
            ->get()
            ->map(fn (PriceAlert $alert) => $alert->targetName())
            ->unique()
            ->values()
            ->all();
    }

    private function ok(string $status, ?string $message = null): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'status' => $status,
            'message' => $message ?? ($status === 'confirm'
                ? 'Almost done: check your inbox and click the link to confirm.'
                : "You're on the list."),
        ]);
    }

    /**
     * The email preferences page (Frontend/EmailSubscription), never
     * indexed. States: confirmed, expired, invalid, unsubscribe,
     * unsubscribed.
     *
     * @param  array<string, mixed>  $extra
     */
    private function page(string $state, ?NewsletterSubscriber $subscriber = null, array $extra = []): Response
    {
        $titles = [
            'confirmed' => 'Email confirmed',
            'expired' => 'Confirmation link expired',
            'invalid' => 'Link not found',
            'unsubscribe' => 'Unsubscribe',
            'unsubscribed' => 'Unsubscribed',
        ];
        session(['page_seo_data' => new SEOData(
            title: ($titles[$state] ?? 'Email preferences').' | Peptidemap',
            description: 'Manage the emails Peptidemap sends you.',
            url: url('/'),
            robots: 'noindex, nofollow',
        )]);

        $alerts = [];
        if ($subscriber) {
            $alerts = $subscriber->alerts()
                ->with(['category:id,name,slug', 'brand:id,name,slug'])
                ->orderBy('id')
                ->get()
                ->map(fn (PriceAlert $alert) => [
                    'id' => $alert->id,
                    'name' => $alert->targetName(),
                    'url' => $alert->pagePath(),
                ])
                ->values()
                ->all();
        }

        return Inertia::render('Frontend/EmailSubscription', array_merge([
            'state' => $state,
            'email' => $subscriber?->maskedEmail(),
            'weekly' => $subscriber ? ($subscriber->wants_weekly && $subscriber->unsubscribed_at === null) : false,
            'alerts' => $alerts,
            'scope' => null,
            'alert' => null,
            'action' => null,
        ], $extra))
            ->toResponse(request())
            ->setStatusCode($state === 'invalid' ? 404 : 200);
    }
}
