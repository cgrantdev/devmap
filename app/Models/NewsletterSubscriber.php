<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * One email address on the Peptidemap list.
 *
 * Since Dec 8 2026 a signup confirms by email first (double opt-in), and
 * only confirmed rows that have not unsubscribed get email
 * (scopeReachable). Rows from before then have no confirmed_at, so they
 * get nothing until they confirm. Tokens, dates and wants_weekly are set
 * in code, never mass-assigned.
 */
class NewsletterSubscriber extends Model
{
    /** Where a signup came from. Anything else is stored as "other". */
    public const SOURCES = ['footer', 'slide_in', 'coming_soon', 'compare', 'coupon'];

    /** A confirmation link works this many days after it was sent. */
    public const CONFIRM_DAYS = 14;

    /** Unsubscribe choices besides "everything". */
    public const LISTS = ['weekly', 'alerts'];

    private const READY_KEY = 'newsletter_double_opt_in_ready';

    private static bool $ready = false;

    protected $fillable = ['email', 'source'];

    protected $hidden = ['confirm_token', 'unsubscribe_token', 'signup_ip'];

    protected $casts = [
        'wants_weekly' => 'boolean',
        'confirmation_sent_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'unsubscribed_at' => 'datetime',
        'last_weekly_sent_at' => 'datetime',
    ];

    public function alerts(): HasMany
    {
        return $this->hasMany(PriceAlert::class);
    }

    /**
     * Whether the Dec 8 2026 migrations ran. A failed migration is silent
     * on deploy; until they run, signups are stored the old way and no
     * email is sent. Only "yes" is kept, as in VendorPageFields::ready().
     */
    public static function ready(): bool
    {
        if (self::$ready || Cache::get(self::READY_KEY)) {
            return self::$ready = true;
        }
        $ready = Schema::hasColumn('newsletter_subscribers', 'confirmed_at')
            && Schema::hasColumn('newsletter_subscribers', 'unsubscribe_token')
            && Schema::hasColumn('newsletter_subscribers', 'signup_path')
            && Schema::hasTable('price_alerts');
        if ($ready) {
            Cache::forever(self::READY_KEY, true);
        }

        return self::$ready = $ready;
    }

    /** Recheck ready() next time (tests that roll the migrations back). */
    public static function resetReady(): void
    {
        self::$ready = false;
        Cache::forget(self::READY_KEY);
    }

    /** Confirmed and not unsubscribed: the only rows that get email. */
    public function scopeReachable(Builder $query): Builder
    {
        return $query->whereNotNull('confirmed_at')->whereNull('unsubscribed_at');
    }

    public function isReachable(): bool
    {
        return $this->confirmed_at !== null && $this->unsubscribed_at === null;
    }

    /** The last confirmation link sent is still inside CONFIRM_DAYS. */
    public function confirmLinkFresh(): bool
    {
        return $this->confirmation_sent_at !== null
            && $this->confirmation_sent_at->gt(now()->subDays(self::CONFIRM_DAYS));
    }

    /** Fill in any missing token. Does not save. */
    public function ensureTokens(): void
    {
        if (! $this->confirm_token) {
            $this->confirm_token = Str::random(48);
        }
        if (! $this->unsubscribe_token) {
            $this->unsubscribe_token = Str::random(48);
        }
    }

    public function confirmUrl(): string
    {
        return route('newsletter.confirm', ['token' => $this->confirm_token]);
    }

    /**
     * The unsubscribe page. $list narrows it to the weekly email or to
     * price alerts, $alertId to one alert; neither means every email.
     */
    public function unsubscribeUrl(?string $list = null, ?int $alertId = null): string
    {
        return route('newsletter.unsubscribe', $this->unsubscribeParams($list, $alertId));
    }

    /**
     * Where mail apps send the RFC 8058 one-click unsubscribe (a POST),
     * for the List-Unsubscribe header.
     */
    public function oneClickUnsubscribeUrl(?string $list = null, ?int $alertId = null): string
    {
        return route('newsletter.unsubscribe.post', $this->unsubscribeParams($list, $alertId));
    }

    /** "c•••@example.com": enough for someone to recognise their address. */
    public function maskedEmail(): string
    {
        [$local, $domain] = array_pad(explode('@', (string) $this->email, 2), 2, '');

        return mb_substr($local, 0, 1).'•••'.($domain !== '' ? '@'.$domain : '');
    }

    /** @return array<string, int|string> */
    private function unsubscribeParams(?string $list, ?int $alertId): array
    {
        $params = ['token' => $this->unsubscribe_token];
        if ($alertId) {
            $params['alert'] = $alertId;
        } elseif (in_array($list, self::LISTS, true)) {
            $params['list'] = $list;
        }

        return $params;
    }
}
