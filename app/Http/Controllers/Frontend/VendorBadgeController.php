<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\ExternalReview;
use App\Models\Product;
use App\Models\VendorReview;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;

/**
 * Vendor Badge Widget.
 *
 * Vendors embed an SVG badge on their own site linking back to their
 * Peptidemap brand page. Every embed = one backlink from a real peptide
 * vendor site, which is far more valuable for our domain authority than
 * generic directory links. Also gives their visitors social proof
 * ("Rated 4.7★ on Peptidemap") and a UX their customers actually use.
 *
 * Two routes:
 *   GET /badge/{slug}.svg           — the actual embeddable image (dynamic SVG)
 *   GET /for-vendors/badge/{slug?}  — the "grab your badge" instructions page
 */
class VendorBadgeController extends Controller
{
    /**
     * Serve the badge SVG. Cached 1 hour so we don't rebuild the same file
     * for every impression on a busy vendor's site.
     */
    public function svg(Request $request, string $slug): Response
    {
        // Strip .svg from the tail if the router hasn't already.
        $slug = preg_replace('/\.svg$/i', '', $slug);

        $brand = Brand::where('slug', $slug)
            ->with(['vendorSetting' => fn ($q) => $q->forPublic()])
            ->first();

        $theme = $request->query('theme') === 'dark' ? 'dark' : 'light';

        if (!$brand || !$brand->is_active) {
            // Return a "not listed" fallback so vendors' pages don't 404 —
            // still a valid SVG so their <img> renders something reasonable
            // if they mistype the slug or we delist them.
            return $this->svgResponse($this->buildFallbackSvg($theme));
        }

        // listed (default) | pill | horizontal | vertical | compact (rating)
        $variant = (string) $request->query('variant', 'listed');
        if (in_array($variant, ['listed', 'pill'], true)) {
            return $this->svgResponse($this->buildListedSvg($brand->name, $variant, $theme));
        }

        $stats = $this->ratingStats($brand);
        $svg = $this->buildBadgeSvg($brand, $stats, $variant, $theme);
        return $this->svgResponse($svg);
    }

    /**
     * "Listed on Peptidemap" badge with the real logo and our address, for
     * every vendor (Vistara asked for one, Dec 2026). The rating badges
     * read "No reviews yet" for most vendors, which nobody embeds.
     *
     *   listed  212 x 64 card: sphere, LISTED ON, wordmark, www.peptidemap.com
     *   pill    226 x 36: sphere, "Listed on www.peptidemap.com"
     *
     * The logo is embedded as small PNG data URIs: an SVG shown through an
     * <img> tag may not load anything from another URL.
     */
    private function buildListedSvg(string $brandName, string $variant, string $theme): string
    {
        $t = $this->listedTheme($theme);
        $name = htmlspecialchars($brandName, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $font = self::FONT;
        $sphere = $this->asset('sphere.png');

        if ($variant === 'pill') {
            return <<<SVG
<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 226 36" width="226" height="36" role="img" aria-label="{$name}: Listed on Peptidemap, www.peptidemap.com">
  <title>{$name}: Listed on Peptidemap</title>
  <rect x="0.5" y="0.5" width="225" height="35" rx="18" fill="{$t['bg']}" stroke="{$t['stroke']}"/>
  <image xlink:href="{$sphere}" x="9" y="7" width="22.5" height="22"/>
  <text x="39" y="22.5" font-family="{$font}" font-size="11.5"><tspan fill="{$t['muted']}" font-weight="500">Listed on </tspan><tspan fill="{$t['text']}" font-weight="700">www.peptidemap.com</tspan></text>
</svg>
SVG;
        }

        $wordmark = $this->asset($theme === 'dark' ? 'wordmark-white.png' : 'wordmark-ink.png');

        return <<<SVG
<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 212 64" width="212" height="64" role="img" aria-label="{$name}: Listed on Peptidemap, www.peptidemap.com">
  <title>{$name}: Listed on Peptidemap</title>
  <rect x="0.5" y="0.5" width="211" height="63" rx="12" fill="{$t['bg']}" stroke="{$t['stroke']}"/>
  <image xlink:href="{$sphere}" x="14" y="12" width="40.8" height="40"/>
  <text x="66" y="22" font-family="{$font}" font-size="8.5" font-weight="700" letter-spacing="1.4" fill="{$t['label']}">LISTED ON</text>
  <image xlink:href="{$wordmark}" x="65" y="27" width="107.3" height="17"/>
  <text x="66" y="55" font-family="{$font}" font-size="9.5" font-weight="600" fill="{$t['url']}">www.peptidemap.com</text>
  <path d="M192 26 l6 6 -6 6" stroke="{$t['arrow']}" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
</svg>
SVG;
    }

    /** Brand palette: sky accent on white, or on the logo's navy. */
    private function listedTheme(string $theme): array
    {
        return $theme === 'dark'
            ? ['bg' => '#0B1020', 'stroke' => '#1E293B', 'label' => '#94A3B8', 'url' => '#38BDF8', 'arrow' => '#64748B', 'text' => '#F8FAFC', 'muted' => '#CBD5E1']
            : ['bg' => '#FFFFFF', 'stroke' => '#E2E8F0', 'label' => '#64748B', 'url' => '#0284C7', 'arrow' => '#94A3B8', 'text' => '#101828', 'muted' => '#475569'];
    }

    private const FONT = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif";

    /** @var array<string, string> */
    private static array $assets = [];

    /** A logo piece from resources/badge as a PNG data URI. */
    private function asset(string $file): string
    {
        return self::$assets[$file] ??= 'data:image/png;base64,'
            . base64_encode((string) file_get_contents(resource_path('badge/' . $file)));
    }

    /**
     * "Get your badge" page. Vendors visit /for-vendors/badge/{slug} and
     * copy the embed HTML.
     */
    public function show(Request $request, ?string $slug = null)
    {
        // Landing without a slug — searchable list of vendors so anyone can
        // find their brand.
        if (!$slug) {
            $vendors = Brand::where('is_active', true)
                ->with(['vendorSetting' => fn ($q) => $q->forPublic()])
                ->orderBy('name')
                ->get()
                ->map(fn ($b) => [
                    'slug' => $b->slug,
                    'name' => $b->name,
                    'rating_average' => (float) ($b->rating_average ?? 0),
                    'rating_count' => (int) ($b->rating_count ?? 0),
                ])
                ->values();

            return Inertia::render('Frontend/VendorBadge', [
                'brand' => null,
                'vendors' => $vendors,
            ]);
        }

        $brand = Brand::where('slug', $slug)
            ->with(['vendorSetting' => fn ($q) => $q->forPublic()])
            ->firstOrFail();

        $stats = $this->ratingStats($brand);
        $base = rtrim((string) config('app.url', 'https://peptidemap.com'), '/');
        $brandUrl = $base . '/brand/' . $brand->slug;
        $name = htmlspecialchars($brand->name, ENT_QUOTES, 'UTF-8');

        // "Listed on" styles for every vendor; rating styles only once the
        // vendor has reviews (otherwise they read "No reviews yet").
        $variants = [
            ['id' => 'listed-light', 'query' => 'variant=listed', 'label' => 'Card', 'width' => 212, 'height' => 64, 'dark' => false],
            ['id' => 'listed-dark', 'query' => 'variant=listed&theme=dark', 'label' => 'Card, dark', 'width' => 212, 'height' => 64, 'dark' => true],
            ['id' => 'pill-light', 'query' => 'variant=pill', 'label' => 'Pill', 'width' => 226, 'height' => 36, 'dark' => false],
            ['id' => 'pill-dark', 'query' => 'variant=pill&theme=dark', 'label' => 'Pill, dark', 'width' => 226, 'height' => 36, 'dark' => true],
        ];
        if ($stats['has_rating']) {
            $variants[] = ['id' => 'horizontal', 'query' => 'variant=horizontal', 'label' => 'Rating', 'width' => 220, 'height' => 60, 'dark' => false];
            $variants[] = ['id' => 'compact', 'query' => 'variant=compact', 'label' => 'Rating chip', 'width' => 160, 'height' => 40, 'dark' => false];
        }

        // Pre-render the HTML snippets so the copy button just grabs a string.
        $snippets = [];
        foreach ($variants as $v) {
            $svgUrl = $base . '/badge/' . $brand->slug . '.svg?' . str_replace('&', '&amp;', $v['query']);
            $alt = str_starts_with($v['id'], 'listed') || str_starts_with($v['id'], 'pill')
                ? "{$name} is listed on Peptidemap (www.peptidemap.com)"
                : "{$name} rated {$stats['rating']}/5 on Peptidemap";
            $snippets[$v['id']] = <<<HTML
<a href="{$brandUrl}?utm_source=vendor_badge&amp;utm_medium=embed&amp;utm_campaign={$brand->slug}"
   target="_blank" rel="noopener">
  <img src="{$svgUrl}"
       alt="{$alt}"
       width="{$v['width']}" height="{$v['height']}"
       loading="lazy" />
</a>
HTML;
        }

        // Optional line under the badge for vendors who disclose the
        // partnership (Vistara offered to note our commission).
        $code = trim((string) ($brand->vendorSetting?->coupon_code ?? ''));
        $codeText = $code !== '' ? 'code ' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') : 'its code';
        $partnerNote = '<p style="margin:6px 0 0;font-size:12px;color:#64748B;">'
            . "Partner listing. Peptidemap receives a commission on orders that use {$codeText}.</p>";

        return Inertia::render('Frontend/VendorBadge', [
            'brand' => [
                'slug' => $brand->slug,
                'name' => $brand->name,
                'brand_url' => $brandUrl,
            ],
            'stats' => $stats,
            'variants' => $variants,
            'snippets' => $snippets,
            'partnerNote' => $partnerNote,
        ]);
    }

    /**
     * Combined rating — native reviews + external (Trustpilot) reviews,
     * weighted by count. Same signal the brand page shows.
     */
    private function ratingStats(Brand $brand): array
    {
        $nativeAvg = (float) ($brand->rating_average ?? 0);
        $nativeCount = (int) ($brand->rating_count ?? 0);

        // Merge external reviews if present.
        $ext = ExternalReview::where('brand_id', $brand->id)
            ->whereNotNull('rating')
            ->selectRaw('AVG(rating) as avg, COUNT(*) as cnt')
            ->first();
        $extAvg = $ext && $ext->cnt ? (float) $ext->avg : 0;
        $extCount = $ext ? (int) $ext->cnt : 0;

        $totalCount = $nativeCount + $extCount;
        $avg = $totalCount > 0
            ? (($nativeAvg * $nativeCount) + ($extAvg * $extCount)) / $totalCount
            : 0;

        $productCount = Product::visible()->where('brand_id', $brand->id)->where('status', 'active')->count();

        return [
            'rating' => round($avg, 1),
            'rating_count' => $totalCount,
            'product_count' => $productCount,
            'has_rating' => $totalCount > 0,
        ];
    }

    /**
     * Assemble the SVG. Kept as a raw string (not a Blade view) so it's
     * cache-friendly, size-tight, and doesn't drag in the Vue layout.
     */
    private function buildBadgeSvg(Brand $brand, array $stats, string $variant, string $theme): string
    {
        $bg = $theme === 'dark' ? '#0F172A' : '#FFFFFF';
        $fg = $theme === 'dark' ? '#F8FAFC' : '#0F172A';
        $muted = $theme === 'dark' ? '#94A3B8' : '#64748B';
        $accent = '#4338CA';
        $star = '#F59E0B';

        $rating = $stats['has_rating'] ? number_format($stats['rating'], 1) : '—';
        $count = $stats['rating_count'];
        $countLabel = $count === 1 ? '1 review' : ($count > 0 ? "{$count} reviews" : 'No reviews yet');

        // Escape brand name for XML (< > & ' " → entities)
        $name = htmlspecialchars($brand->name, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        // Star polygon path (single 5-point star, filled)
        $starPath = 'M12 2 L15.09 8.26 L22 9.27 L17 14.14 L18.18 21.02 L12 17.77 L5.82 21.02 L7 14.14 L2 9.27 L8.91 8.26 Z';

        if ($variant === 'compact') {
            // 160×40 chip: [★] [4.7] · [reviews] · [Peptidemap]
            return <<<SVG
<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 160 40" width="160" height="40" role="img" aria-label="{$name} on Peptidemap">
  <title>{$name} on Peptidemap</title>
  <rect x="0.5" y="0.5" width="159" height="39" rx="6" fill="{$bg}" stroke="#E2E8F0"/>
  <g transform="translate(8, 8) scale(1)">
    <path d="{$starPath}" fill="{$star}" transform="scale(1)"/>
  </g>
  <text x="34" y="17" fill="{$fg}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="12" font-weight="700">{$rating}</text>
  <text x="34" y="30" fill="{$muted}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="9">{$countLabel}</text>
  <text x="154" y="24" text-anchor="end" fill="{$accent}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="10" font-weight="600">Peptidemap</text>
</svg>
SVG;
        }

        if ($variant === 'vertical') {
            // 140×140 square
            return <<<SVG
<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 140 140" width="140" height="140" role="img" aria-label="{$name} on Peptidemap">
  <title>{$name} on Peptidemap</title>
  <rect x="0.5" y="0.5" width="139" height="139" rx="10" fill="{$bg}" stroke="#E2E8F0"/>
  <text x="70" y="24" text-anchor="middle" fill="{$accent}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="10" font-weight="700" letter-spacing="1">PEPTIDEMAP</text>
  <g transform="translate(58, 40)">
    <path d="{$starPath}" fill="{$star}"/>
  </g>
  <text x="70" y="88" text-anchor="middle" fill="{$fg}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="28" font-weight="700">{$rating}</text>
  <text x="70" y="104" text-anchor="middle" fill="{$muted}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="10">out of 5</text>
  <line x1="30" y1="115" x2="110" y2="115" stroke="#E2E8F0" stroke-width="1"/>
  <text x="70" y="130" text-anchor="middle" fill="{$muted}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="9">{$countLabel}</text>
</svg>
SVG;
        }

        // Default: horizontal 220×60
        return <<<SVG
<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 220 60" width="220" height="60" role="img" aria-label="{$name} on Peptidemap">
  <title>{$name} on Peptidemap</title>
  <rect x="0.5" y="0.5" width="219" height="59" rx="8" fill="{$bg}" stroke="#E2E8F0"/>
  <g transform="translate(12, 18)">
    <path d="{$starPath}" fill="{$star}"/>
  </g>
  <text x="42" y="27" fill="{$fg}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="18" font-weight="700">{$rating}</text>
  <text x="72" y="27" fill="{$muted}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="10">/ 5</text>
  <text x="42" y="42" fill="{$muted}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="10">{$countLabel}</text>
  <line x1="128" y1="14" x2="128" y2="46" stroke="#E2E8F0" stroke-width="1"/>
  <text x="140" y="27" fill="{$accent}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="11" font-weight="700" letter-spacing="0.5">PEPTIDEMAP</text>
  <text x="140" y="42" fill="{$muted}" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" font-size="9">Listed on Peptidemap</text>
</svg>
SVG;
    }

    /**
     * Unknown or delisted vendor: the logo and our address, without
     * "Listed on", so a mistyped slug still renders something true.
     */
    private function buildFallbackSvg(string $theme = 'light'): string
    {
        $t = $this->listedTheme($theme);
        $font = self::FONT;
        $sphere = $this->asset('sphere.png');
        $wordmark = $this->asset($theme === 'dark' ? 'wordmark-white.png' : 'wordmark-ink.png');

        return <<<SVG
<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 212 64" width="212" height="64" role="img" aria-label="Peptidemap, www.peptidemap.com">
  <rect x="0.5" y="0.5" width="211" height="63" rx="12" fill="{$t['bg']}" stroke="{$t['stroke']}"/>
  <image xlink:href="{$sphere}" x="14" y="12" width="40.8" height="40"/>
  <image xlink:href="{$wordmark}" x="65" y="17" width="107.3" height="17"/>
  <text x="66" y="48" font-family="{$font}" font-size="9.5" font-weight="600" fill="{$t['url']}">www.peptidemap.com</text>
</svg>
SVG;
    }

    private function svgResponse(string $svg): Response
    {
        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            // Cache 1h at browser + 1h at CDN. Rating changes take up to 1h
            // to reflect on embedded badges — acceptable tradeoff for a
            // widget rendered on every vendor's site pageview.
            'Cache-Control' => 'public, max-age=3600, s-maxage=3600',
            // CORS + embed-friendly headers so browsers don't block the
            // <img> from cross-origin vendor sites.
            'Access-Control-Allow-Origin' => '*',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
