<?php

namespace App\Seo;

/** Finds words on one page that could carry a link to another. */
class Phrases
{
    private const SMALL = ['a', 'an', 'the', 'and', 'or', 'of', 'in', 'on', 'at', 'to', 'for', 'with', 'by', 'from', 'your', 'our', 'we', 'is', 'are', 'us', 'der', 'die', 'das', 'und', 'für', 'mit', 'im', 'de', 'la', 'le', 'el', 'en', 'et', 'y'];

    /** Word groups of a title that mean something alone, longest first. @return list<string> */
    public static function of(string $title): array
    {
        $title = trim(preg_split('/\s[|–—-]\s|[:|]/u', $title)[0]);
        $words = preg_split('/\s+/u', trim(preg_replace('/[^\p{L}\p{M}\p{N}\'’&\s-]+/u', ' ', $title)), -1, PREG_SPLIT_NO_EMPTY);
        $small = fn ($w) => in_array(mb_strtolower($w), self::SMALL, true);
        $out = [];
        for ($n = min(6, count($words)); $n >= 2; $n--) {
            for ($i = 0; $i + $n <= count($words); $i++) {
                $part = array_slice($words, $i, $n);
                if (! $small($part[0]) && ! $small($part[$n - 1]) && mb_strlen(implode(' ', $part)) >= 8) {
                    $out[] = implode(' ', $part);
                }
            }
        }

        return $out;
    }

    /** The first of these phrases that stands in the text as whole words, as it is written there. */
    public static function in(string $text, array $phrases): ?string
    {
        foreach ($phrases as $p) {
            if (preg_match('/(?<![\p{L}\p{M}\p{N}])'.preg_quote($p, '/').'(?![\p{L}\p{M}\p{N}])/iu', $text, $m)) {
                return $m[0];
            }
        }

        return null;
    }
}
