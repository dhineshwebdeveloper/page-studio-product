<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * For every address a customer typed. Refuses addresses inside our own network, connects to the exact IP that was
 * checked (so the name cannot point elsewhere a moment later) and never follows redirects.
 */
class OutsideHttp
{
    /** @var (callable(string): list<string>)|null replaced in tests */
    public static $resolver = null;

    /** Clean an address, or throw UnsafeUrl with a message for the person who typed it. */
    public static function clean(string $url): string
    {
        $url = rtrim(trim($url), '/');
        $p = parse_url($url);
        $local = config('studio.allow_private_hosts');
        if (! $p || ! in_array($p['scheme'] ?? '', $local ? ['https', 'http'] : ['https'], true) || ($p['host'] ?? '') === '' || preg_match('/[\s\x00-\x1F\\\\]/', $url)) {
            throw new UnsafeUrl('Use a full address that starts with https://.');
        }
        if (isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])) {
            throw new UnsafeUrl('Leave out names, passwords, ? and # from the address.');
        }

        return $url;
    }

    /** A request that can only reach the host of $url. */
    public static function to(string $url): PendingRequest
    {
        $url = self::clean($url);
        $p = parse_url($url);
        $host = $p['host'];
        $port = $p['port'] ?? ($p['scheme'] === 'https' ? 443 : 80);
        $ips = self::$resolver ? (self::$resolver)($host) : (gethostbynamel($host) ?: []);
        if (! $ips) {
            throw new UnsafeUrl("No website was found at $host.");
        }
        if (! config('studio.allow_private_hosts')) {
            foreach ($ips as $ip) {
                if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                    throw new UnsafeUrl("$host is not on the public internet.");
                }
            }
        }

        return Http::connectTimeout(15)->withOptions([
            'allow_redirects' => false,
            'proxy' => '',
            'curl' => [CURLOPT_RESOLVE => ["$host:$port:{$ips[0]}"], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4],
        ]);
    }
}
