<?php

namespace App\Writing;

/**
 * The text of a page in one fixed shape, whoever wrote it:
 * ['meta_title' => '', 'meta_description' => '', 'sections' => [key => text | list of points | list of {q, a}]].
 * Only plain text is kept, so nothing the AI returns can put code on a customer's website.
 */
class PageContent
{
    /** Read the AI's answer. Null when it holds no JSON object. */
    public static function fromAi(array $type, string $answer): ?array
    {
        $data = self::json($answer);

        return is_array($data['sections'] ?? null) ? self::written($type, $data) : null;
    }

    /** Put the parts the AI corrected into the page. What it left out or emptied stays. Null when it returned no part. */
    public static function withEdits(array $type, array $page, string $answer): ?array
    {
        $data = self::json($answer);
        $new = self::written($type, $data ?? []);
        $changed = false;
        foreach (['meta_title', 'meta_description'] as $k) {
            if ($new[$k] !== '') {
                $page[$k] = $new[$k];
                $changed = true;
            }
        }
        foreach (array_filter($new['sections']) as $key => $v) {
            $page['sections'][$key] = $v;
            $changed = true;
        }

        return $changed ? $page : null;
    }

    /** The JSON object in an answer, also with words around it. */
    public static function json(string $answer): ?array
    {
        $answer = trim(preg_replace('#<think>.*?</think>#s', '', $answer) ?? $answer);
        $data = json_decode(trim(preg_replace('/^\s*```(?:json)?|```\s*$/', '', $answer)), true);
        // Some models talk around it: "Here is the page: {...} Let me know."
        if (! is_array($data) && ($from = strpos($answer, '{')) !== false) {
            $data = json_decode(substr($answer, $from, (int) strrpos($answer, '}') - $from + 1), true);
        }

        return is_array($data) ? $data : null;
    }

    /** Text from the AI, cleaned the way the rules of the page type ask. */
    private static function written(array $type, array $data): array
    {
        $page = self::clean($type, $data);
        if (! ($type['rules']['no_long_dashes'] ?? false)) {
            return $page;
        }
        $english = ($type['writing']['language'] ?? 'English') === 'English';
        $fix = fn (string $s, bool $title = false, bool $question = false) => Dashes::remove($s, $title, $question, $english);
        $page['meta_title'] = $fix($page['meta_title'], true);
        $page['meta_description'] = $fix($page['meta_description']);
        foreach ($page['sections'] as $k => $v) {
            $page['sections'][$k] = is_string($v) ? $fix($v) : array_map(fn ($i) => is_string($i) ? $fix($i) : ['q' => $fix($i['q'], false, true), 'a' => $fix($i['a'])], $v);
        }

        return $page;
    }

    public static function clean(array $type, array $in): array
    {
        $sections = [];
        foreach ($type['sections'] as $s) {
            $v = $in['sections'][$s['key']] ?? null;
            $sections[$s['key']] = match ($s['kind']) {
                'list' => self::points($v),
                'faq' => self::questions($v),
                default => self::paragraphs($v),
            };
        }

        return [
            'meta_title' => self::line($in['meta_title'] ?? ''),
            'meta_description' => self::line($in['meta_description'] ?? ''),
            'sections' => $sections,
        ];
    }

    private static function paragraphs(mixed $v): string
    {
        $text = is_array($v) ? implode("\n\n", array_filter($v, 'is_string')) : (string) $v;
        $parts = preg_split('/\R\s*\R/', self::plain($text)) ?: [];

        return implode("\n\n", array_filter(array_map(fn ($p) => trim(preg_replace('/\s+/u', ' ', $p)), $parts), 'strlen'));
    }

    /** @return list<string> */
    private static function points(mixed $v): array
    {
        $items = is_array($v) ? $v : preg_split('/\R/', (string) $v);

        return array_values(array_filter(array_map(fn ($i) => is_scalar($i) ? preg_replace('/^(?:[-•*]|\d+[.)])\s+/u', '', self::line($i)) : '', $items), 'strlen'));
    }

    /** @return list<array{q: string, a: string}> */
    private static function questions(mixed $v): array
    {
        $out = [];
        foreach (is_array($v) ? $v : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $q = self::line($item['q'] ?? $item['question'] ?? '');
            $a = self::line($item['a'] ?? $item['answer'] ?? '');
            if ($q !== '' && $a !== '') {
                $out[] = ['q' => $q, 'a' => $a];
            }
        }

        return $out;
    }

    private static function line(mixed $v): string
    {
        return is_scalar($v) ? trim(preg_replace('/\s+/u', ' ', self::plain((string) $v))) : '';
    }

    private static function plain(string $v): string
    {
        // Only real tags go: "less than <5 mm" stays.
        $v = preg_replace('#<(script|style)\b.*?</\1\s*>#is', '', $v);
        $v = preg_replace('#</?[a-z][^<>]*>#i', '', $v);

        return preg_replace(['/\*\*(.+?)\*\*/s', '/^#{1,6}\s+/m'], ['$1', ''], $v);
    }
}
