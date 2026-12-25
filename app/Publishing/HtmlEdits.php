<?php

namespace App\Publishing;

/** Small changes in the HTML of someone else's page. Everything that is not changed stays byte for byte. */
class HtmlEdits
{
    /** @return array{0: string, 1: list<int>} the new HTML and the numbers of the edits that did something */
    public static function links(string $html, array $edits, string $host): array
    {
        $done = [];
        foreach ($edits as $i => $e) {
            $new = match (true) {
                isset($e['from']) => self::replaceLink($html, $e['from'], (string) ($e['to'] ?? ''), $host),
                filled($e['to'] ?? null) => self::addLink($html, (string) ($e['text'] ?? ''), $e['to']),
                default => $html,
            };
            if ($new !== $html) {
                $done[] = $i;
                $html = $new;
            }
        }

        return [$html, $done];
    }

    /** @return array{0: string, 1: list<int>} */
    public static function alts(string $html, array $images): array
    {
        $done = [];
        foreach ($images as $i => $image) {
            $html = self::eachImage($html, $image['src'], function (string $tag) use ($image, $i, &$done) {
                $alt = self::attribute($tag, 'alt');
                if ($alt !== null && trim($alt) !== '') {
                    return $tag;
                }
                $done[] = $i;

                return self::setAlt($tag, $image['alt']);
            });
        }

        return [$html, array_values(array_unique($done))];
    }

    public static function withoutAlts(string $html, array $images): string
    {
        foreach ($images as $image) {
            $html = self::eachImage($html, $image['src'], fn ($tag) => self::attribute($tag, 'alt') === $image['alt'] ? self::setAlt($tag, '') : $tag);
        }

        return $html;
    }

    /** One name for an image, whatever its size, version or server. */
    public static function imageKey(string $src): string
    {
        $path = rawurldecode((string) parse_url(html_entity_decode(trim($src), ENT_QUOTES | ENT_HTML5), PHP_URL_PATH));

        return mb_strtolower((string) preg_replace('/(?:-\d{2,5}x\d{2,5}|_\d{2,5}x(?:\d{2,5})?)(?=\.[a-z]{3,4}$)/i', '', basename($path)));
    }

    /** One way to write an address of this website; null for other websites and addresses with a query. */
    private static function same(string $href, string $host): ?string
    {
        $bare = fn (string $h) => preg_replace('/^www\./', '', strtolower($h));
        $p = parse_url(html_entity_decode($href, ENT_QUOTES | ENT_HTML5));
        if (! $p || (isset($p['host']) && $bare($p['host']) !== $bare($host)) || ! str_starts_with($p['path'] ?? '', '/') || isset($p['query'])) {
            return null;
        }

        return rtrim(rawurldecode($p['path']), '/');
    }

    /** Without $to the link goes and its words stay. */
    private static function replaceLink(string $html, string $from, string $to, string $host): string
    {
        if (($from = self::same($from, $host)) === null) {
            return $html;
        }

        return preg_replace_callback('#(<a\b[^>]*?\shref\s*=\s*)(["\'])(.*?)\2([^>]*>)(.*?)</a>#is', fn ($m) => match (true) {
            self::same($m[3], $host) !== $from => $m[0],
            $to === '' => $m[5],
            default => $m[1].$m[2].e($to).$m[2].$m[4].$m[5].'</a>',
        }, $html) ?? $html;
    }

    /** Link the first place in the running text where these words stand. */
    private static function addLink(string $html, string $text, string $to): string
    {
        if (strlen($text) < 4) {
            return $html;
        }
        $find = '/(?<![\p{L}\p{M}\p{N}])('.preg_quote($text, '/').'|'.preg_quote(e($text), '/').')(?![\p{L}\p{M}\p{N}])/u';
        $parts = preg_split('/(<!--.*?-->|<[^>]*>|\{[{%].*?[%}]\})/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $deep = 0;
        foreach ($parts as $i => $part) {
            if ($i % 2) {
                if (preg_match('#^<(/?)(a|h[1-6]|button|script|style|pre|code|figcaption|textarea)\b#i', $part, $m)) {
                    $deep = max(0, $deep + ($m[1] ? -1 : 1));
                }
            } elseif (! $deep && preg_match($find, $part)) {
                $parts[$i] = preg_replace_callback($find, fn ($m) => '<a href="'.e($to).'">'.$m[1].'</a>', $part, 1);

                return implode('', $parts);
            }
        }

        return $html;
    }

    /** @param  callable(string): string  $change  gets and returns one img tag */
    private static function eachImage(string $html, string $src, callable $change): string
    {
        $key = self::imageKey($src);

        return $key === '' ? $html : preg_replace_callback('/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', function ($m) use ($key, $change) {
            foreach (['src', 'data-src'] as $name) {
                if (($found = self::attribute($m[0], $name)) !== null && self::imageKey($found) === $key) {
                    return $change($m[0]);
                }
            }

            return $m[0];
        }, $html) ?? $html;
    }

    /** One attribute: space, name, and value with or without quotes. */
    private const ATTRIBUTE = '/\s+([^\s=>"\'\/]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/';

    private static function attribute(string $tag, string $name): ?string
    {
        preg_match_all(self::ATTRIBUTE, $tag, $all, PREG_SET_ORDER);
        foreach ($all as $m) {
            if (strtolower($m[1]) === $name) {
                return html_entity_decode(implode('', array_slice($m, 2)), ENT_QUOTES | ENT_HTML5);
            }
        }

        return null;
    }

    private static function setAlt(string $tag, string $alt): string
    {
        $tag = preg_replace_callback(self::ATTRIBUTE, fn ($m) => strtolower($m[1]) === 'alt' ? '' : $m[0], $tag);

        return substr($tag, 0, 4).' alt="'.e($alt).'"'.substr($tag, 4);
    }
}
