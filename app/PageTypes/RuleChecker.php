<?php

namespace App\PageTypes;

/**
 * Checks a written page against its page type's rules.
 * "must" = a break the AI is asked to fix before a person sees the page; "note" = shown to the reviewer.
 * The near-copy check against the workspace's other pages runs in the writing queue, where those pages are.
 */
class RuleChecker
{
    public const HYPE = '/\b(?:(?<!choose )(?<!pick )(?<!find )(?<!select )(?<!decide )(?<!suggest )the best|best[- ]in[- ]class|best quality|best price|no\.?\s?1\b|number one|(?:leading|foremost|premier)\s+(?:[\p{L}-]+\s+)?(?:manufacturer|supplier|provider|brand|company|firm|installer|specialist|expert|business|team|contractor|name)s?|top[- ](?:quality|rated|notch)|cheapest|premium[- ]quality|superior quality|world[- ]class|unbeatable|unmatched|second to none)/iu';

    public const PROMISE = '/\b(?:guarantee[ds]?|guaranteeing|assured|always (?:on time|deliver\w*)|on[- ]time delivery|never late|without (?:any )?delay|100\s?% satisfaction|risk[- ]free)\b/iu';

    public const DURATION = '/\b(?:within|in|under)\s+(?:a\s+few|a\s+couple\s+of|\d+(?:\s*(?:-|–|to)\s*\d+)?)\s*(?:working\s+|business\s+)?(?:days?|weeks?|hours?|minutes?)\b|\b(?:same|next)[- ](?:working[- ])?day\b|\b(?:prompt|quick|quicker|fast|faster|speedy|swift|express|rapid)\s+(?:delivery|deliveries|dispatch|supply|response|service|turnaround)\b/iu';

    public const SPEED = '/\b(?:suppl(?:y|ies|ied|ying)|deliver\w*|dispatch\w*|ship\w*|arriv\w*|respond\w*|fitted|installed|completed)\b[^.!?]{0,40}?\b(?:quickly|promptly|speedily|swiftly|rapidly|in no time|at short notice)\b/iu';

    public const HEDGE = '/\b(?:usually|typically|normally|generally|often|in most cases)\b/iu';

    /** Claims that need DATA behind them. Key = word that, if found in DATA, allows the claim. */
    public const CLAIMS = [
        'certif' => '/\b(?:certified|certification|accredited|ISO\s?\d{3,5}|approved by|compliant with)\b/iu',
        'warrant' => '/\b(?:warrant(?:y|ies|eed)|lifetime|lifespan of|lasts? (?:for )?\d+|\d+\+?\s*years? (?:of )?(?:life|service))\b/iu',
        'fire' => '/\b(?:fire[- ]?(?:proof|rated|rating|resistan\w+|retardant|safe\w*)|non[- ]combustible|flame[- ]retardant)\b/iu',
        'maintenance' => '/\b(?:maintenance[- ]free|zero maintenance|waterproof|100\s?%)/iu',
    ];

    public const PAGE_TALK = '/\b(?:according to (?:the|our) data|the data (?:shows?|says?|states?)|on this page|this page (?:is|explains?|covers?|shows?|describes?|gives?)|the key facts are)\b/iu';

    /** A number of one digit is only a claim with one of these behind it: "3 ways" is fine, "3 years" is not. */
    private const UNIT = '/^\s*(?:%|°|€|£|\$|₹|(?:mm|cm|m|km|kg|g|t|l|kw|w|v|percent|per cent|times|x|years?|months?|weeks?|days?|hours?|minutes?|miles?|metres?|meters?|tonnes?|tons?|stars?|million|lakh|crore)\b)/iu';

    /** Notes that the AI corrects in one round of its own, because they decide how a page is found. */
    public const FOUND_BY = ['keyword_title', 'keyword_description', 'keyword_question', 'question_style', 'about_question', 'about_answer', 'page_talk'];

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

        if ($structure) {
            foreach (self::found($type, $page, $row, $kw) as [$code, $message]) {
                $add('note', $code, $message);
            }
        }
        if (preg_match(self::PAGE_TALK, $text, $m)) {
            $add('note', 'page_talk', "The text talks about itself: \"{$m[0]}\". Write about what the reader needs.");
        }

        $all = trim(($page['meta_title'] ?? '').'. '.($page['meta_description'] ?? '').'. '.$text, '. ');
        foreach ($r['banned_words'] as $b) {
            if (preg_match('/(?<![\p{L}\p{M}\p{N}])'.preg_quote($b, '/').'(?![\p{L}\p{M}\p{N}])/iu', $all, $m)) {
                $add('must', 'banned', "Banned word \"{$m[0]}\".");
            }
        }
        if ($r['no_hype'] && preg_match_all(self::HYPE, $all, $m)) {
            // "Plot No. 1" is an address when the data has it.
            foreach (array_slice(array_filter($m[0], fn ($h) => ! str_contains($dataText, mb_strtolower($h))), 0, 1) as $hype) {
                $add('must', 'hype', "Boast or unproven claim \"$hype\".");
            }
        }
        if ($r['no_promises'] && preg_match(self::PROMISE, $all, $m)) {
            $add('must', 'promise', "Promise \"{$m[0]}\". Delivery and results must not be promised.");
        }
        if ($r['delivery_times_need_data']) {
            $dataHasTime = (bool) preg_match(self::DURATION, $dataText) || (bool) preg_match('/\b\d+\s*(?:-|–|to)?\s*\d*\s*(?:working\s+)?(?:days?|weeks?|hours?)\b|\b(?:same|next)[- ](?:working[- ])?day\b/iu', $dataText);
            foreach (preg_split('/(?<=[.!?])\s+/u', $all) ?: [] as $sentence) {
                if (preg_match(self::SPEED, $sentence, $m)) {
                    $add('must', 'speed', 'Speed promise "'.trim($m[0]).'". Say how long it usually takes, from the data, or nothing.');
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
                preg_match_all($re, $all, $m);
                foreach ($m[0] as $claim) {
                    // "Certified to ISO 9001" says no more than "ISO 9001" in the data.
                    $same = preg_match('/^(?:certified|certification|accredited)$/iu', $claim) && preg_match('/\biso\s?\d/u', $dataText);
                    if (! $same && ! str_contains($dataText, mb_strtolower($claim))) {
                        $add('must', 'claim', "Claim \"$claim\" is not in the data.");
                        break;
                    }
                }
            }
        }

        if ($r['numbers_need_data'] && $row && ($new = self::newNumbers($all, $type, $row))) {
            $add('must', 'numbers', (count($new) === 1 ? 'Number' : 'Numbers').' not in the data: '.implode(', ', array_slice($new, 0, 8)).'.');
        }

        return ['issues' => $issues, 'words' => $words];
    }

    /** What helps a search engine or an AI assistant to find and quote the page. @return list<array{string, string}> */
    private static function found(array $type, array $page, array $row, string $kw): array
    {
        $r = $type['rules'];
        $out = [];
        $has = fn ($text) => str_contains(self::spaced((string) $text), self::spaced($kw));
        $faqs = [];
        foreach ($type['sections'] as $s) {
            if ($s['kind'] === 'faq') {
                array_push($faqs, ...array_filter((array) ($page['sections'][$s['key']] ?? []), 'is_array'));
            }
        }
        $list = fn (array $of) => implode(' / ', array_map(fn ($f) => '"'.($f['q'] ?? '').'"', array_slice($of, 0, 3)));

        if ($r['keyword_placed'] && $kw !== '') {
            if (mb_strlen($kw) <= $type['seo']['title_max'] && ! $has($page['meta_title'] ?? '')) {
                $out[] = ['keyword_title', "The meta title does not hold the focus keyword \"$kw\"."];
            }
            if (! $has($page['meta_description'] ?? '')) {
                $out[] = ['keyword_description', "The meta description does not hold the focus keyword \"$kw\"."];
            }
            if ($faqs && ! $has($faqs[0]['q'] ?? '')) {
                $out[] = ['keyword_question', "The first question does not hold the focus keyword \"$kw\"."];
            }
        }
        if ($odd = array_filter($faqs, fn ($f) => preg_match('/;|:(?!\d)/u', (string) ($f['q'] ?? '')))) {
            $out[] = ['question_style', 'Write one plain question without ":" or ";": '.$list($odd).'.'];
        }
        $names = self::names($type, $row);
        if ($faqs && $names) {
            $named = fn ($text) => (bool) array_filter($names, fn ($n) => str_contains(self::spaced((string) $text), self::spaced($n)));
            $facts = self::facts($type, $row);
            if ($other = array_filter($faqs, fn ($f) => ! $named($f['q'] ?? ''))) {
                $out[] = ['about_question', "Questions that are not about {$names[0]}: ".$list($other).'.'];
            }
            if ($other = array_filter($faqs, fn ($f) => ! $named($f['a'] ?? '') && ! array_filter($facts, fn ($fact) => self::usesFact((string) ($f['a'] ?? ''), $fact)))) {
                $out[] = ['about_answer', "Answers that would fit any page, with nothing about {$names[0]}: ".$list($other).'.'];
            }
        }

        return $out;
    }

    /** What a page about one place may call it: the place itself, and the areas or parts listed in its data. @return list<string> */
    private static function names(array $type, array $row): array
    {
        $about = $type['rules']['about_field'];
        $main = is_string($row[$about] ?? null) ? trim($row[$about]) : '';
        if ($about === '' || $main === '') {
            return [];
        }
        $out = [$main];
        $title = PageTypeSchema::tokens($type['url_pattern'].$type['seo']['h1_pattern']);
        foreach ($type['fields'] as $f) {
            $v = $row[$f['key']] ?? '';
            if ($f['is_fact'] || in_array($f['key'], $title, true) || ! in_array($f['type'], ['text', 'list'], true)) {
                continue;
            }
            $parts = array_filter(array_map('trim', is_array($v) ? $v : preg_split('/[,;|]/', (string) $v)), fn ($p) => mb_strlen($p) >= 3 && mb_strlen($p) <= 40);
            if (count($parts) > 1) {
                array_push($out, ...$parts);
            }
        }

        return $out;
    }

    private static function spaced(string $text): string
    {
        return ' '.implode(' ', preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY)).' ';
    }

    /** Numbers in the text that neither the row nor the page type gives. @return list<string> */
    private static function newNumbers(string $text, array $type, array $row): array
    {
        $given = implode("\n", [self::flatten($row), self::flatten($type['writing']), self::flatten($type['seo']), self::flatten(array_map(fn ($s) => [$s['heading'], $s['instructions']], $type['sections']))]);
        // 1,00,000 and 100,000 and 100000 are one number, and so are 40.0 and 40.
        $plain = function (string $n) {
            $n = preg_match('/^\d{1,3}(?:,\d{2,3})*,\d{3}(?:\.\d+)?$/', $n) ? str_replace(',', '', $n) : preg_replace('/[.,](?=\d{3}(?!\d))/', '', $n);
            $n = str_replace(',', '.', $n);

            return substr_count($n, '.') === 1 ? rtrim(rtrim($n, '0'), '.') : $n;
        };
        [$given, $text] = [self::digits($given), self::digits($text)];
        $read = function (string $s) {
            preg_match_all('/\d+(?:[.,]\d+)*/', $s, $m, PREG_OFFSET_CAPTURE);

            return $m[0];
        };
        $known = array_flip(array_map(fn ($m) => $plain($m[0]), $read($given)));
        $out = [];
        foreach ($read($text) as [$n, $at]) {
            $after = substr($text, $at + strlen($n), 24);
            $before = substr($text, max(0, $at - 4), min(4, $at));
            if (isset($known[$plain($n)]) || (strlen($n) === 1 && ! preg_match(self::UNIT, mb_strcut($after, 0, 20)) && ! preg_match('/(?:€|£|\$|₹)\s*$/', $before))) {
                continue;
            }
            $out[$n] = (string) $n;
        }

        return array_values($out);
    }

    /** Digits of Hindi, Tamil, Arabic and other scripts as 0 to 9. */
    public static function digits(string $text): string
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach ([0x0660, 0x06F0, 0x0966, 0x09E6, 0x0A66, 0x0AE6, 0x0B66, 0x0BE6, 0x0C66, 0x0CE6, 0x0D66] as $zero) {
                for ($i = 0; $i < 10; $i++) {
                    $map[mb_chr($zero + $i)] = (string) $i;
                }
            }
        }

        return strtr($text, $map);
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
        return count(preg_split('/[^\p{L}\p{M}\p{N}\']+/u', $text, -1, PREG_SPLIT_NO_EMPTY));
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
        $all = preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($fact), -1, PREG_SPLIT_NO_EMPTY);
        // A fact of short words only ("PUF core") counts with all of them.
        $words = array_values(array_unique(array_filter($all, fn ($w) => (mb_strlen($w) >= 4 || is_numeric($w)) && ! in_array($w, self::STOP, true)))) ?: $all;
        if (! $words) {
            return false;
        }
        $page = ' '.implode(' ', preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY)).' ';
        $hits = count(array_filter($words, fn ($w) => str_contains($page, ' '.$w) || str_contains($page, ' '.rtrim($w, 's'))));

        return $hits / count($words) >= 0.6;
    }

    /** 10 or more words in a row copied from a long data value, or ''. */
    private static function copied(string $text, array $row): string
    {
        $page = ' '.implode(' ', preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY)).' ';
        foreach ($row as $v) {
            foreach ((array) $v as $item) {
                $w = preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower((string) $item), -1, PREG_SPLIT_NO_EMPTY);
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
