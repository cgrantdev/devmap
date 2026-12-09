<?php

namespace Tests\Feature;

use App\Http\Middleware\QuietOldDiscordBot;
use App\Models\Blog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Colin, Dec 7 2026: "can we make the discord chill more it notifies people
 * everyday/multiple times a day". The bot's feeds were switched off in its
 * code on Nov 14, but the server kept running the old code, which only
 * changes when someone restarts it. The site now answers that old code's
 * scheduled feed calls with nothing, and leaves its commands alone.
 */
class QuietOldDiscordBotTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'peptidemap-bot/1.0';

    private const NEW = 'peptidemap-bot/1.1';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.bot_api.token' => 'test-bot-token']);
    }

    public function test_the_old_bot_gets_no_blog_to_post_but_a_newer_bot_does(): void
    {
        Blog::create([
            'title' => 'BPC-157 vs TB-500',
            'slug' => 'bpc-157-vs-tb-500',
            'status' => 'published',
            'published_at' => now()->subDay(),
            'content' => '<p>Body.</p>',
        ]);

        $this->bot(self::NEW)->getJson('/api/bot/blog-of-day')
            ->assertOk()
            ->assertJsonPath('found', true);

        $this->bot(self::OLD)->getJson('/api/bot/blog-of-day')
            ->assertOk()
            ->assertExactJson(['found' => false]);
    }

    public function test_the_old_bots_scheduled_feeds_get_nothing(): void
    {
        foreach ([
            '/api/bot/price-drops?since=2026-12-07T00:00:00Z&threshold=10&limit=50', // every 15 min
            '/api/bot/price-drops?since=2026-11-07T00:00:00Z&threshold=15&limit=5',  // deal of the day
            '/api/bot/new-products?since=2026-12-06T00:00:00Z&limit=30',            // daily
            '/api/bot/reviews?since=2026-12-07T00:00:00Z&limit=25',                 // every 10 min
            '/api/bot/vendors?q=BPC-157&limit=3',                                   // peptide of the day
            '/api/bot/blog-of-day',                                                 // daily
        ] as $url) {
            $this->assertTrue($this->quieted($url, self::OLD), $url);
        }
    }

    public function test_commands_the_weekly_recap_and_newer_bots_still_get_answers(): void
    {
        foreach ([
            ['/api/bot/price-drops?since=2026-11-07T00:00:00Z&threshold=10&limit=8', self::OLD],  // /deals
            ['/api/bot/vendors?q=BPC-157&limit=10', self::OLD],                                   // /vendors
            ['/api/bot/products/search?q=BPC-157&limit=5', self::OLD],                            // /price
            ['/api/bot/promo-codes?limit=15', self::OLD],                                         // /promo
            ['/api/bot/compare?a=BPC-157&b=TB-500', self::OLD],                                   // /compare
            ['/api/bot/price-drops?since=2026-11-30T00:00:00Z&threshold=5&limit=100', self::OLD], // weekly recap
            ['/api/bot/reviews?since=2026-11-30T00:00:00Z&limit=100', self::OLD],                 // weekly recap
            ['/api/bot/price-drops?since=2026-12-07T00:00:00Z&threshold=10&limit=50', self::NEW], // a feed switched back on
            ['/api/bot/blog-of-day', self::NEW],
        ] as [$url, $agent]) {
            $this->assertFalse($this->quieted($url, $agent), "{$agent} {$url}");
        }
    }

    public function test_the_old_bot_still_needs_the_token(): void
    {
        $this->withHeaders(['User-Agent' => self::OLD])
            ->getJson('/api/bot/blog-of-day')
            ->assertUnauthorized();
    }

    /** Runs the middleware alone: true when it answered the call itself. */
    private function quieted(string $url, string $agent): bool
    {
        $reached = false;
        $response = (new QuietOldDiscordBot())->handle(
            Request::create($url, 'GET', server: ['HTTP_USER_AGENT' => $agent]),
            function () use (&$reached) {
                $reached = true;

                return response()->json(['reached' => true]);
            },
        );

        if (! $reached) {
            $this->assertSame(200, $response->getStatusCode(), $url);
            $this->assertContains(
                json_decode($response->getContent(), true),
                [['results' => [], 'count' => 0], ['found' => false]],
                $url,
            );
        }

        return ! $reached;
    }

    private function bot(string $agent): static
    {
        return $this->withHeaders([
            'Authorization' => 'Bearer test-bot-token',
            'User-Agent' => $agent,
        ]);
    }
}
