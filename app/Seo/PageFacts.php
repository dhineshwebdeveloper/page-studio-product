<?php

namespace App\Seo;

use App\Publishing\HtmlEdits;
use DOMDocument;
use DOMXPath;

/** What a search engine reads in one HTML page. */
class PageFacts
{
    public string $title = '';

    public string $description = '';

    public bool $noindex = false;

    /** Google may show no text of it, and use none in its AI answers. */
    public bool $nosnippet = false;

    public ?string $canonical = null;

    /** Links of the page start here when it says so. */
    public ?string $base = null;

    /** The same page in other languages or for other countries. @var list<string> */
    public array $alternates = [];

    public int $h1 = 0;

    public int $imagesWithoutAlt = 0;

    /** Images that show something and have no alternative text, as written in the page. @var list<string> */
    public array $bareImages = [];

    /** @var array<string, string> image name => alternative text */
    public array $alts = [];

    public string $lang = '';

    public bool $viewport = false;

    /** Files loaded without encryption. */
    public int $insecure = 0;

    /** @var list<string> schema.org types */
    public array $schema = [];

    /** @var list<string> as written in the page */
    public array $links = [];

    public string $text = '';

    public int $words = 0;

    public static function read(string $html, string $robotsHeader = ''): self
    {
        $f = new self;
        $doc = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        $loaded = trim($html) !== '' && $doc->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        if (! $loaded) {
            return $f;
        }
        $x = new DOMXPath($doc);
        $lower = fn (string $attr) => "translate($attr, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')";
        $f->title = self::line($x->evaluate('string(//head/title)') ?: $x->evaluate('string(//title[not(ancestor::svg)])'));
        $f->description = self::line($x->evaluate("string(//meta[{$lower('@name')}='description']/@content)"));
        $robots = $robotsHeader;
        foreach ($x->query("//meta[{$lower('@name')}='robots' or {$lower('@name')}='googlebot']/@content") as $a) {
            $robots .= ','.$a->nodeValue;
        }
        $f->noindex = (bool) preg_match('/\bnoindex\b|(?:^|[,:])\s*none\s*(?:,|$)/i', preg_replace('/max-image-preview\s*:\s*none/i', '', $robots));
        $f->nosnippet = (bool) preg_match('/\bnosnippet\b|\bmax-snippet\s*:\s*0\b/i', $robots);
        $f->canonical = trim($x->evaluate("string(//link[{$lower('@rel')}='canonical']/@href)")) ?: null;
        $f->base = trim($x->evaluate('string(//base/@href)')) ?: null;
        foreach ($x->query("//link[{$lower('@rel')}='alternate'][@hreflang]/@href") as $a) {
            $f->alternates[] = trim($a->nodeValue);
        }
        $f->h1 = $x->query('//h1')->length;
        foreach ($x->query('//img') as $img) {
            $src = trim($img->getAttribute('src'));
            if ($src === '' || str_starts_with($src, 'data:')) { // loaded later
                $src = trim($img->getAttribute('data-src') ?: $img->getAttribute('data-lazy-src'));
            }
            $alt = self::line($img->getAttribute('alt'));
            if ($alt !== '') {
                $f->alts[HtmlEdits::imageKey($src)] = $alt;
            }
            // An empty text is right for decoration. WordPress also writes one when nobody filled it in, and marks its own images.
            if (! $img->hasAttribute('alt') || ($alt === '' && preg_match('/\bwp-(image-\d|post-image)/', $img->getAttribute('class')))) {
                $f->imagesWithoutAlt++;
                if ($src !== '' && ! in_array($src, $f->bareImages, true) && ! in_array($img->getAttribute('width'), ['0', '1'], true)) {
                    $f->bareImages[] = $src;
                }
            }
        }
        $f->lang = trim($x->evaluate('string(/html/@lang)'));
        $f->viewport = $x->query("//meta[{$lower('@name')}='viewport']")->length > 0;
        $f->insecure = $x->query("//img[starts-with(@src,'http://')]|//script[starts-with(@src,'http://')]|//iframe[starts-with(@src,'http://')]|//link[@rel='stylesheet'][starts-with(@href,'http://')]")->length;
        foreach ($x->query("//script[{$lower('@type')}='application/ld+json']") as $s) {
            $data = json_decode(trim($s->textContent), true);
            if (is_array($data)) {
                array_walk_recursive($data, function ($v, $k) use ($f) {
                    if (is_string($v) && $k === '@type') {
                        $f->schema[] = $v;
                    }
                });
                array_push($f->schema, ...self::typeLists($data));
            }
        }
        foreach ($x->query('//@itemtype') as $a) {
            $f->schema[] = basename(trim($a->nodeValue));
        }
        $f->schema = array_values(array_unique($f->schema));
        foreach ($x->query('//a[@href]/@href') as $a) {
            $f->links[] = trim($a->nodeValue);
        }

        foreach (iterator_to_array($x->query('//script|//style|//noscript|//template|//svg|//nav|//header[not(ancestor::main or ancestor::article)]|//footer[not(ancestor::main or ancestor::article)]|//comment()')) as $node) {
            $node->parentNode?->removeChild($node);
        }
        foreach ($x->query('//p|//li|//h1|//h2|//h3|//h4|//td|//div|//br') as $node) {
            // So that words of two blocks stay apart.
            $node->parentNode->insertBefore($doc->createTextNode(' '), $node);
            $node->parentNode->insertBefore($doc->createTextNode(' '), $node->nextSibling);
        }
        $main = $x->query('//main')->item(0) ?? $x->query('//body')->item(0);
        $f->text = self::line($main?->textContent ?? '');
        $f->words = $f->text === '' ? 0 : count(preg_split('/\s+/u', $f->text));

        return $f;
    }

    /** "@type": ["Store", "Organization"] is allowed too. @return list<string> */
    private static function typeLists(array $data): array
    {
        $out = is_array($data['@type'] ?? null) ? array_values(array_filter($data['@type'], 'is_string')) : [];
        foreach ($data as $v) {
            if (is_array($v)) {
                array_push($out, ...self::typeLists($v));
            }
        }

        return $out;
    }

    public static function line(string $v): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $v) ?? '');
    }
}
