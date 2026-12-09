<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a Discord bot that still runs its old code from posting feeds.
 *
 * Colin, Nov 14 2026: the server is a chatroom, not a notice board, so the
 * bot's scheduled feeds were switched off in its code (1a9fb77). The bot
 * only picks up new code when someone restarts it on the server, and on
 * Dec 7 members were still being notified every day. Until the restart,
 * the old code keeps asking for price drops every 15 minutes, reviews every
 * 10 minutes and a few daily posts. Those calls get an empty answer here,
 * so it has nothing to post.
 *
 * Only the old code sends "peptidemap-bot/1.0", and its calls never change,
 * so each feed is matched by the exact limit it asks for. Its slash commands
 * (/deals asks for 8 price drops, /vendors for 10) and its weekly recap (100)
 * still get real answers. Newer bot code sends a later version and is never
 * touched. This class can go once the server runs the new bot.
 */
class QuietOldDiscordBot
{
    private const OLD_BOT = 'peptidemap-bot/1.0';

    /** Path => the limits the old bot's scheduled feeds ask for. */
    private const FEED_CALLS = [
        'api/bot/price-drops' => [50, 5],  // every 15 min; deal of the day
        'api/bot/new-products' => [30],    // daily new products post
        'api/bot/reviews' => [25],         // every 10 min
        'api/bot/vendors' => [3],          // peptide of the day
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->userAgent() !== self::OLD_BOT) {
            return $next($request);
        }

        $path = $request->path();

        if ($path === 'api/bot/blog-of-day') {
            $this->noteOnce();

            return response()->json(['found' => false]);
        }

        $limits = self::FEED_CALLS[$path] ?? null;
        if ($limits !== null && in_array((int) $request->query('limit'), $limits, true)) {
            $this->noteOnce();

            return response()->json(['results' => [], 'count' => 0]);
        }

        return $next($request);
    }

    /** One log line a day at most, so the log says the old bot is still running. */
    private function noteOnce(): void
    {
        try {
            if (Cache::add('discord.old_bot_quieted', true, now()->addDay())) {
                Log::info('Discord bot is still running its pre-Nov 14 code; its feed calls are being answered with nothing. Restart it on the server: see discord-bot/SYSTEMD.md.');
            }
        } catch (\Throwable) {
            // A note in the log is never worth failing the answer.
        }
    }
}
