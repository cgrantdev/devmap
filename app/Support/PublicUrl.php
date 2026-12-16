<?php

namespace App\Support;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Fetches a page or file at an address someone typed into a form: the
 * store check on the signup form, in admin and in the vendor dashboard,
 * and the product lists it connects.
 *
 * Only http and https on the usual ports, and only hosts that resolve to
 * public addresses. A typed address must never reach this server or its
 * network: localhost, private ranges, or the cloud metadata address
 * (169.254.169.254), which hands out server credentials. Each request is
 * pinned to the address that was checked, so a host cannot answer the
 * check with a public address and the request with a private one.
 * Redirects are followed by hand, at most three, each checked the same
 * way; an Authorization header goes to the first host only.
 */
final class PublicUrl
{
    public const MAX_REDIRECTS = 3;

    /** Bodies larger than this are refused (a product list is far smaller). */
    public const MAX_BYTES = 15 * 1024 * 1024;

    /** @var (callable(string): list<string>)|null */
    private static $resolver = null;

    /**
     * "store.com/shop" → "https://store.com/shop". Null when the text is not
     * a web address. Spaces and the brackets apps put around links go.
     */
    public static function normalize(?string $input): ?string
    {
        $url = trim((string) $input, " \t\n\r\0\x0B<>()[]\"'`");
        if ($url === '' || preg_match('~\s~', $url) === 1) {
            return null;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*://~i', $url) !== 1) {
            if (str_contains($url, ':') && preg_match('~^[^/]+:\d+(/|$)~', $url) !== 1) {
                return null; // mailto:, javascript: and the like
            }
            $url = 'https://'.ltrim($url, '/');
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }

    /** Why $url may not be fetched, in plain words; null when it may. */
    public static function problem(string $url): ?string
    {
        try {
            self::target($url);
        } catch (PublicUrlRefused $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * GET $url with $headers, following up to three redirects. Throws
     * PublicUrlRefused when an address on the way may not be fetched.
     *
     * @param  array<string, string>  $headers
     * @param  string|null  $finalUrl  Set to the address that answered (after redirects).
     */
    public static function get(string $url, array $headers = [], int $timeout = 12, ?string &$finalUrl = null): Response
    {
        $firstHost = strtolower((string) parse_url($url, PHP_URL_HOST));
        $current = $url;
        $finalUrl = $url;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$host, $port, $ip] = self::target($current);

            $send = $headers;
            if ($host !== $firstHost) {
                $send = array_filter($send, fn ($value, $name) => strcasecmp((string) $name, 'Authorization') !== 0, ARRAY_FILTER_USE_BOTH);
            }

            $options = [
                'allow_redirects' => false,
                'on_headers' => function ($response) {
                    $length = (int) ($response->getHeaderLine('Content-Length') ?: 0);
                    if ($length > self::MAX_BYTES) {
                        throw new PublicUrlRefused('That file is too large to read.');
                    }
                },
            ];
            if (defined('CURLOPT_RESOLVE')) {
                $options['curl'] = [CURLOPT_RESOLVE => [$host.':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]];
            }

            $response = Http::timeout($timeout)
                ->connectTimeout(min(6, $timeout))
                ->withHeaders($send)
                ->withOptions($options)
                ->get($current);

            if (!in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                return $response;
            }
            $location = trim((string) $response->header('Location'));
            if ($location === '') {
                return $response;
            }
            $current = self::resolve($current, $location);
            $finalUrl = $current;
        }

        throw new PublicUrlRefused('That address redirects too many times.');
    }

    /** For tests: how host names resolve. Null goes back to DNS. */
    public static function resolveUsing(?callable $resolver): void
    {
        self::$resolver = $resolver;
    }

    /** True for an address on the public internet. */
    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            // Ranges the PHP flags let through: this network, shared
            // (carrier-grade NAT), IETF, test nets, benchmarking, multicast.
            $blocked = [['0.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8], ['169.254.0.0', 16], ['192.0.0.0', 24],
                ['192.0.2.0', 24], ['198.18.0.0', 15], ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 3]];
            foreach ($blocked as [$network, $bits]) {
                $mask = -1 << (32 - $bits);
                if (($long & $mask) === (ip2long($network) & $mask)) {
                    return false;
                }
            }

            return true;
        }

        $bin = (string) inet_pton($ip);
        if (strlen($bin) !== 16) {
            return false;
        }
        // An IPv4 address written as IPv6 is checked as IPv4.
        if (str_starts_with($bin, str_repeat("\0", 10)."\xff\xff")) {
            return self::isPublicIp((string) inet_ntop(substr($bin, 12)));
        }
        $first = ord($bin[0]);
        $second = ord($bin[1]);

        return $first !== 0xff                                  // multicast
            && ($first & 0xfe) !== 0xfc                          // unique local fc00::/7
            && !($first === 0xfe && ($second & 0xc0) === 0x80)  // link local fe80::/10
            && $bin !== str_repeat("\0", 15)."\1"                // ::1
            && $bin !== str_repeat("\0", 16);                    // ::
    }

    /**
     * Host, port and checked address for a request to $url.
     *
     * @return array{0: string, 1: int, 2: string}
     */
    private static function target(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new PublicUrlRefused('Only web addresses (http or https) can be checked.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new PublicUrlRefused('Leave the user name and password out of the address.');
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!in_array($port, [80, 443], true)) {
            throw new PublicUrlRefused('Only addresses on the usual web ports can be checked.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (!self::isPublicIp($host)) {
                throw new PublicUrlRefused('That address is not on the public internet.');
            }

            return [$host, $port, $host];
        }

        if (!str_contains($host, '.') || preg_match('~(^|\.)(localhost|local|internal|lan|home|intranet|corp)$~', $host) === 1) {
            throw new PublicUrlRefused('That address is not on the public internet.');
        }

        // Tests fake their HTTP calls; their made-up hosts resolve to a
        // public address unless a test sets its own resolver.
        $ips = match (true) {
            self::$resolver !== null => (self::$resolver)($host),
            app()->runningUnitTests() => ['93.184.215.14'],
            default => self::lookup($host),
        };
        $ips = array_values(array_filter(array_map('strval', (array) $ips), fn (string $ip) => $ip !== ''));
        if ($ips === []) {
            throw new PublicUrlRefused('We could not find that website. Check the address.');
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                throw new PublicUrlRefused('That address is not on the public internet.');
            }
        }

        return [$host, $port, $ips[0]];
    }

    /** @return list<string> */
    private static function lookup(string $host): array
    {
        $ips = @gethostbynamel($host) ?: [];
        $records = @dns_get_record($host, DNS_AAAA) ?: [];
        foreach ($records as $record) {
            if (!empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    /** $location (absolute, root-relative or relative) against $base. */
    public static function resolve(string $base, string $location): string
    {
        if (preg_match('~^https?://~i', $location) === 1) {
            return $location;
        }
        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
        if (str_starts_with($location, '//')) {
            return ($parts['scheme'] ?? 'https').':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }
        $path = (string) ($parts['path'] ?? '/');
        $dir = str_ends_with($path, '/') ? $path : (string) preg_replace('~/[^/]*$~', '/', $path);

        return $origin.($dir === '' ? '/' : $dir).$location;
    }
}
