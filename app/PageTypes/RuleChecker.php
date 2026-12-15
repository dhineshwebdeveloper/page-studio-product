<?php

namespace App\PageTypes;

/**
 * Checks a written page against its page type's rules.
 * "must" = a break the AI is asked to fix before a person sees the page; "note" = shown to the reviewer.
 * The near-copy check against the workspace's other pages runs in the writing queue, where those pages are.
 */
class RuleChecker
{
    public const HYPE = '/\b(?:the best|best[- ]in[- ]class|best quality|best price|no\.?\s?1\b|number one|(?:leading|foremost|premier)\s+(?:[\p{L}-]+\s+)?(?:manufacturer|supplier|provider|brand|company|firm|installer|specialist|expert|business|team|contractor|name)s?|top[- ](?:quality|rated|notch)|cheapest|premium[- ]quality|superior quality|world[- ]class|unbeatable|unmatched|second to none)/iu';

    public const PROMISE = '/\b(?:guarantee[ds]?|guaranteeing|assured|always (?:on time|deliver\w*)|on[- ]time delivery|never late|without (?:any )?delay|100\s?% satisfaction|risk[- ]free)\b/iu';

    public const DURATION = '/\b(?:within|in|under)\s+(?:a\s+few|a\s+couple\s+of|\d+(?:\s*(?:-|–|to)\s*\d+)?)\s*(?:working\s+|business\s+)?(?:days?|weeks?|hours?|minutes?)\b|\b(?:same|next)[- ](?:working[- ])?day\b|\b(?:prompt|quick|quicker|fast|faster|speedy|swift|express|rapid)\s+(?:delivery|deliveries|dispatch|supply|response|service|turnaround)\b/iu';

    public const SPEED = '/\b(?:deliver\w*|dispatch\w*|ship\w*|arriv\w*|respond\w*|fitted|installed|completed)\b[^.!?]{0,40}?\b(?:quickly|promptly|speedily|swiftly|rapidly|in no time|at short notice)\b/iu';

    public const HEDGE = '/\b(?:usually|typically|normally|generally|often|in most cases)\b/iu';

    /** Claims that need DATA behind them. Key = word that, if found in DATA, allows the claim. */
    public const CLAIMS = [
        'certif' => '/\b(?:certified|certification|accredited|ISO\s?\d{3,5}|approved by|compliant with)\b/iu',
        'warrant' => '/\b(?:warrant(?:y|ies|eed)|lifetime|lifespan of|lasts? (?:for )?\d+|\d+\+?\s*years? (?:of )?(?:life|service))\b/iu',
        'fire' => '/\b(?:fire[- ]?(?:proof|rated|rating|resistan\w+|retardant|safe\w*)|non[- ]combustible|flame[- ]retardant)\b/iu',
        'maintenance' => '/\b(?:maintenance[- ]free|zero maintenance|waterproof|100\s?%)/iu',
    ];

    private const STOP = ['with', 'from', 'that', 'this', 'have', 'there', 'their', 'which', 'about', 'many', 'more', 'most', 'some', 'into', 'across', 'parts', 'than', 'they', 'were', 'will', 'your', 'ours', 'also', 'only', 'each', 'over', 'such', 'been', 'being', 'very'];

    /**
     * @param  array  $type  normalized page type
     * @param  array  $page  ['meta_title' => ..., 'meta_description' => ..., 'sections' => [key => string|list|faq list]]
     * @param  array  $row  the data the page was written from
     * @param  bool  $structure  false = only the wording rules (used by the builder's "test a text" box)
     * @return array{issues: list<array{level: string, code: string, message: string}>, words: int}
     */
    public static function check(array $type, array $page, array $row, bool $structure = true): array
    {
        $r = $type['rules'];
        $issues = [];
        $add = function (string $level, string $code, string $message) use (&$issues) {
            $issues[] = compact('level', 'code', 'message');
        };

        $sections = (array) ($page['sections'] ?? []);
        $text = self::pageText($page);
        $words = self::wordCount($text);
        $dataText = mb_strtolower(self::flatten($row));

        if ($structure) {
            foreach (['meta_title' => $type['seo']['title_max'], 'meta_description' => $type['seo']['description_max']] as $k => $max) {
                $v = trim((string) ($page[$k] ?? ''));
                $name = $k === 'meta_title' ? 'Meta title' : 'Meta description';
                if ($v === '') {
                    $add('must', "missing_$k", "$name is missing.");
                } elseif (mb_strlen($v) > $max) {
                    $add('note', "long_$k", "$name has ".mb_strlen($v)." characters; the limit is $max.");
                }
            }
            foreach ($type['sections'] as $s) {
                $v = $sections[$s['key']] ?? null;
                $label = '"'.PageTypeSchema::fill($s['heading'], $row).'"';
                if ($v === null || $v === '' || $v === []) {
                    $add('must', 'missing_section', "Section $label is missing.");

                    continue;
                }
                if ($s['kind'] === 'text') {
                    $n = self::wordCount(is_array($v) ? implode(' ', $v) : (string) $v);
                    if ($s['min_words'] && $n < $s['min_words'] * 0.85) {
                        $add('note', 'short_section', "Section $label has $n words; it should have at least {$s['min_words']}.");
                    }
                    if ($s['max_words'] && $n > $s['max_words'] * 1.3) {
                        $add('note', 'long_section', "Section $label has $n words; it should have at most {$s['max_words']}.");
                    }
                } else {
                    $count = count((array) $v);
                    if ($count < $s['items']) {
                        $add('note', 'few_items', "Section $label has $count ".($s['kind'] === 'faq' ? 'questions' : 'points')."; it should have {$s['items']}.");
                    }
                    if ($s['kind'] === 'faq' && $r['faq_answer_min_words']) {
                        $short = collect((array) $v)->filter(fn ($f) => self::wordCount((string) ($f['a'] ?? '')) < $r['faq_answer_min_words'])->count();
                        if ($short) {
                            $add('note', 'short_answers', "$short ".($short === 1 ? 'answer has' : 'answers have')." fewer than {$r['faq_answer_min_words']} words.");
                        }
                    }
                }
            }
            if ($r['min_words'] && $words < $r['min_words']) {
                $add('must', 'too_short', "The page has $words words; it needs at least {$r['min_words']}.");
            }
            if ($r['facts_required'] > 0) {
                $facts = self::facts($type, $row);
                $used = count(array_filter($facts, fn ($f) => self::usesFact($text, $f)));
                if (! $facts) {
                    $add('note', 'no_facts', 'This data row has no facts. Add some so the page says something only it can say.');
                } elseif ($used < min($r['facts_required'], count($facts))) {
                    $add('must', 'facts', "The page uses $used of the facts in the data; it needs at least ".min($r['facts_required'], count($facts)).'.');
                }
            }
            if ($copied = self::copied($text, $row)) {
                $add('note', 'copied', "Text copied word for word from the data: \"$copied\".");
            }
        }

        $kw = mb_strtolower(trim(PageTypeSchema::fill($type['seo']['keyword_pattern'] ?? '', $row + ['company' => ''])));
        if ($kw !== '') {
            $uses = mb_substr_count(mb_strtolower($text.' '.($page['meta_title'] ?? '').' '.($page['meta_description'] ?? '')), $kw);
            if ($uses > $r['keyword_max_uses']) {
                $add('note', 'keyword', "The focus keyword \"$kw\" is used $uses times; the limit is {$r['keyword_max_uses']}.");
            }
        }

        $all = trim(($page['meta_title'] ?? '').'. '.($page['meta_description'] ?? '').'. '.$text, '. ');
        foreach ($r['banned_words'] as $b) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($b, '/').'(?![\p{L}\p{N}])/iu', $all, $m)) {
                $add('must', 'banned', "Banned word \"{$m[0]}\".");
            }
        }
        if ($r['no_hype'] && preg_match(self::HYPE, $all, $m)) {
            $add('must', 'hype', "Boast or unproven claim \"{$m[0]}\".");
        }
        if ($r['no_promises'] && preg_match(self::PROMISE, $all, $m)) {
            $add('must', 'promise', "Promise \"{$m[0]}\". Delivery and results must not be promised.");
        }
        if ($r['delivery_times_need_data']) {
            $dataHasTime = (bool) preg_match(self::DURATION, $dataText) || (bool) preg_match('/\b\d+\s*(?:-|–|to)?\s*\d*\s*(?:working\s+)?(?:days?|weeks?|hours?)\b|\b(?:same|next)[- ](?:working[- ])?day\b/iu', $dataText);
            foreach (preg_split('/(?<=[.!?])\s+/u', $all) ?: [] as $sentence) {
                if (preg_match(self::SPEED, $sentence, $m)) {
                    $add('must', 'speed', "Speed promise \"".trim($m[0]).'". Say how long it usually takes, from the data, or nothing.');
                    break;
                }
                if (preg_match(self::DURATION, $sentence, $m)) {
                    if (! $dataHasTime) {
                        $add('must', 'time_not_in_data', "Time \"{$m[0]}\" is not in the data.");
                        break;
                    }
                    if (! preg_match(self::HEDGE, $sentence)) {
                        $add('must', 'time_without_usually', "Time \"{$m[0]}\" without \"usually\" or \"typically\".");
                        break;
                    }
                }
            }
        }
        if ($r['claims_need_data']) {
            foreach (self::CLAIMS as $allowedBy => $re) {
                if (str_contains($dataText, $allowedBy)) {
                    continue;
                }
                if (preg_match($re, $all, $m) && ! str_contains($dataText, mb_strtolower($m[0]))) {
                    $add('must', 'claim', "Claim \"{$m[0]}\" is not in the data.");
                }
            }
        }

        return ['issues' => $issues, 'words' => $words];
    }

    /** All the words of a page's sections, for counting and checking. */
    public static function pageText(array $page): string
    {
        $parts = [];
        foreach ((array) ($page['sections'] ?? []) as $v) {
            $parts[] = self::flatten($v);
        }

        return trim(strip_tags(implode("\n", $parts)));
    }

    public static function wordCount(string $text): int
    {
        return count(preg_split('/[^\p{L}\p{N}\']+/u', $text, -1, PREG_SPLIT_NO_EMPTY));
    }

    /** Each fact item from the fields marked as facts (list items one by one, other fields whole). @return list<string> */
    public static function facts(array $type, array $row): array
    {
        $out = [];
        foreach ($type['fields'] as $f) {
            if (! $f['is_fact']) {
                continue;
            }
            foreach ((array) ($row[$f['key']] ?? []) as $item) {
                if (trim((string) $item) !== '') {
                    $out[] = (string) $item;
                }
            }
        }

        return $out;
    }

    /** A fact counts as used when most of its distinctive words appear in the page (rephrased is fine). */
    public static function usesFact(string $text, string $fact): bool
    {
        $words = array_values(array_unique(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($fact), -1, PREG_SPLIT_NO_EMPTY),
            fn ($w) => (mb_strlen($w) >= 4 || is_numeric($w)) && ! in_array($w, self::STOP, true)
        )));
        if (! $words) {
            return false;
        }
        $page = ' '.implode(' ', preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY)).' ';
        $hits = count(array_filter($words, fn ($w) => str_contains($page, ' '.$w) || str_contains($page, ' '.rtrim($w, 's'))));

        return $hits / count($words) >= 0.6;
    }

    /** 10 or more words in a row copied from a long data value, or ''. */
    private static function copied(string $text, array $row): string
    {
        $page = ' '.implode(' ', preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY)).' ';
        foreach ($row as $v) {
            foreach ((array) $v as $item) {
                $w = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $item), -1, PREG_SPLIT_NO_EMPTY);
                for ($i = 0; $i + 10 <= count($w); $i++) {
                    $run = implode(' ', array_slice($w, $i, 10));
                    if (str_contains($page, ' '.$run.' ')) {
                        return $run;
                    }
                }
            }
        }

        return '';
    }

    private static function flatten(mixed $v): string
    {
        if (is_array($v)) {
            return implode("\n", array_map([self::class, 'flatten'], $v));
        }

        return (string) $v;
    }
}
