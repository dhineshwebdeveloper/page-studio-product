<?php

namespace App\Seo;

use App\Support\OutsideHttp;
use App\Support\UnsafeUrl;
use Illuminate\Http\Client\ConnectionException;

/** Reads the pages of one website, one at a time and only on that website. */
class Crawler
{
    private const MAX_BYTES = 3_000_000;

    private string $host;

    private ?string $robots = null;

    public function __construct(private string $base)
    {
        $this->host = self::bare((string) parse_url($base, PHP_URL_HOST));
    }

    /** @return array{status: int, url: string, html: string, robots: string, hops: list<int>, ms: int} status 0: no answer. url: after redirects */
    public function get(string $url, bool $fresh = false): array
    {
        $none = ['status' => 0, 'url' => $url, 'html' => '', 'robots' => '', 'hops' => [], 'ms' => 0];
        $hops = [];
        for ($hop = 0; $hop < 5; $hop++) {
            $began = microtime(true);
            try {
                // The extra word asks caches for a new copy after a change.
                $r = OutsideHttp::to(strtok($url, '?'))->timeout(20)->withUserAgent('PageStudioBot/1.0')->withOptions(['stream' => true])
                    ->get($fresh ? $url.(str_contains($url, '?') ? '&' : '?').'page-studio-check='.now()->getTimestamp() : $url);
                $body = $r->toPsrResponse()->getBody();
                $html = '';
                $ms = (int) round((microtime(true) - $began) * 1000); // until the answer began
                if ($r->successful() && preg_match('#html|xml|text/plain|gzip|octet-stream#i', $r->header('Content-Type') ?: 'text/html')) {
                    while (! $body->eof() && strlen($html) < self::MAX_BYTES) {
                        $html .= $body->read(65536);
                    }
                }
                $body->close();
            } catch (UnsafeUrl|ConnectionException|\RuntimeException) {
                return ['url' => $url] + $none;
            }
            if (! $r->redirect()) {
                return ['status' => $r->status(), 'url' => $url, 'html' => $html, 'robots' => $r->header('X-Robots-Tag'), 'hops' => $hops, 'ms' => $ms];
            }
            $hops[] = $r->status();
            $next = $this->absolute($r->header('Location'), $url, query: true);
            if (! $next) {
                return ['status' => 200, 'url' => '', 'away' => (string) self::full($r->header('Location'), $url)] + $none; // Leaves this website: not ours to judge.
            }
            $url = $next;
        }

        return ['url' => $url] + $none;
    }

    public function robots(): string
    {
        return $this->robots ??= $this->get($this->root().'/robots.txt')['html'];
    }

    private function root(): string
    {
        return parse_url($this->base, PHP_URL_SCHEME).'://'.parse_url($this->base, PHP_URL_HOST).(($p = parse_url($this->base, PHP_URL_PORT)) ? ":$p" : '');
    }

    /** Addresses from the website's sitemaps. @return list<string> */
    public function sitemap(int $limit): array
    {
        $root = $this->root();
        $maps = [];
        if (preg_match_all('/^\s*sitemap:\s*(\S+)/im', $this->robots(), $m)) {
            $maps = array_values(array_filter(array_map(fn ($u) => $this->absolute($u, $root), $m[1])));
        }
        $maps = $maps ?: ["$root/sitemap.xml"];
        $urls = $done = [];
        while ($maps && count($done) < 20 && count($urls) < $limit) {
            $map = array_shift($maps);
            if (isset($done[$map])) {
                continue;
            }
            $done[$map] = true;
            $xml = $this->get($map)['html'];
            if (str_starts_with($xml, "\x1f\x8b")) {
                $xml = (string) @gzdecode($xml, 20_000_000);
            }
            preg_match_all('#<loc>\s*(?:<!\[CDATA\[)?\s*(.*?)\s*(?:\]\]>)?\s*</loc>#is', $xml, $m);
            foreach ($m[1] as $loc) {
                if ($u = $this->absolute(html_entity_decode($loc, ENT_QUOTES | ENT_XML1), $root)) {
                    stripos($xml, '<sitemapindex') !== false ? $maps[] = $u : $urls[$u] = true;
                }
            }
        }

        return array_slice(array_keys($urls), 0, $limit);
    }

    /** A full address of a page on this website, without # part; null for everything else. What follows a ? names the same page, and is kept only when asked for. */
    public function absolute(string $link, string $from, bool $query = false): ?string
    {
        $link = trim(explode('#', $link)[0]);
        if ($link === '' || preg_match('/[\s\x00-\x1F\\\\]/', $link)) {
            return null;
        }
        $at = parse_url($from);
        $origin = $at['scheme'].'://'.$at['host'].(isset($at['port']) ? ":{$at['port']}" : '');
        if (str_starts_with($link, '//')) {
            $link = $at['scheme'].':'.$link;
        } elseif (str_starts_with($link, '/')) {
            $link = $origin.$link;
        } elseif (! preg_match('#^[a-z][a-z0-9+.-]*:#i', $link)) {
            $link = $origin.preg_replace('#[^/]*$#', '', $at['path'] ?? '/').$link;
        }
        $p = parse_url($link);
        if (! $p || ! in_array($p['scheme'] ?? '', ['http', 'https'], true) || self::bare($p['host'] ?? '') !== $this->host || ($p['port'] ?? null) !== ($at['port'] ?? null) || isset($p['user'])) {
            return null;
        }
        $path = $p['path'] ?? '/';
        while (preg_match('#/(?!\.\./)[^/]+/\.\./#', $path)) {
            $path = preg_replace('#/(?!\.\./)[^/]+/\.\./#', '/', $path, 1);
        }

        return $p['scheme'].'://'.strtolower($p['host']).(isset($p['port']) ? ":{$p['port']}" : '').preg_replace('#/\./#', '/', $path).($query && isset($p['query']) ? "?{$p['query']}" : '');
    }

    /** A full address, also on other websites, with its query. For images. */
    public static function full(string $link, string $from): ?string
    {
        $link = trim(explode('#', $link)[0]);
        $at = parse_url($from);
        $origin = $at['scheme'].'://'.$at['host'].(isset($at['port']) ? ":{$at['port']}" : '');
        $link = match (true) {
            $link === '' || (bool) preg_match('/[\x00-\x1F\\\\]/', $link) => '',
            str_starts_with($link, '//') => $at['scheme'].':'.$link,
            str_starts_with($link, '/') => $origin.$link,
            (bool) preg_match('#^https?://#i', $link) => $link,
            (bool) preg_match('#^[a-z][a-z0-9+.-]*:#i', $link) => '',
            default => $origin.preg_replace('#[^/]*$#', '', $at['path'] ?? '/').$link,
        };

        return $link === '' ? null : str_replace(' ', '%20', $link);
    }

    /** Is this likely a page, not a file or a part of the system? */
    public static function isPage(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '/';

        return ! preg_match('#\.(?!html?$|php$|aspx?$)[a-z0-9]{2,5}$|/wp-(admin|json|login|content|includes)|/feed/?$|/(cart|checkout|account|my-account|log-?in|sign-?in|sign-?up|register|(forgot|reset|lost)-password|cdn-cgi)(/|$)#i', $path);
    }

    private static function bare(string $host): string
    {
        return preg_replace('/^www\./', '', strtolower($host));
    }
}
