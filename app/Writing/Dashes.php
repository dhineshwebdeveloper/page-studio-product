<?php

namespace App\Writing;

/**
 * Takes long dashes out of a written text, because readers take them for a sign of AI writing.
 * What replaces one depends on its place: a comma in a sentence, a full stop before "it" or "they",
 * a colon after a short label, a hyphen in a range. A minus sign before a number stays a minus.
 */
class Dashes
{
    public static function remove(string $text, bool $title = false, bool $question = false, bool $english = true): string
    {
        if (! preg_match('/[—–]/u', $text)) {
            return $text;
        }
        $out = '';
        $rest = $text;
        while (preg_match('/^(.*?)([^\S\n]*)([—–])([^\S\n]*)(.*)$/su', $rest, $m)) {
            [, $before, $left, $dash, $right, $after] = $m;
            $said = $out.$before;
            $line = trim(mb_strrchr("\n".$said, "\n"));
            $with = self::instead($line, $dash, $left !== '', $right !== '', $after, $title, $question, $english);
            if ($with === '. ') {
                $after = mb_strtoupper(mb_substr($after, 0, 1)).mb_substr($after, 1);
            }
            $out = $said.$with;
            $rest = $after;
        }

        return preg_replace('/,\s*,/u', ',', $out.$rest);
    }

    private static function instead(string $line, string $dash, bool $left, bool $right, string $after, bool $title, bool $question, bool $english): string
    {
        $spaced = $left || $right;
        $digit = (bool) preg_match('/^\d/', $after);
        if ($digit && ! $right && ($left || $line === '')) {
            return $left ? ' -' : '-'; // "at –18 °C"
        }
        if ($line === '' || trim(strtok($after, "\n") ?: '') === '') {
            return '';
        }
        if ($title) {
            return $spaced ? ' - ' : '-';
        }
        if ($digit) {
            if (! $spaced) {
                return '-';
            }

            return ! preg_match('/(?:\d|\b(?:am|pm))$/iu', $line) ? ', ' : ($english ? ' to ' : '-');
        }
        if (! $spaced && $dash === '–') {
            return '-';
        }
        if (preg_match('/[.,;:!?(]$/u', $line)) {
            return ' ';
        }
        if (preg_match('/^[^.!?\n]*[—–]/u', $after)) {
            return ', ';
        }
        if (preg_match("/^(?:it|it['’]s|they|they['’]re|you|you['’]re|we|we['’]re|this|that|there|these|those)\b/iu", $after)) {
            return $question ? ', ' : '. ';
        }
        $words = count(preg_split('/\s+/u', $line));

        return ! $question && $words >= 2 && $words <= 8 && ! preg_match('/[.!?]/u', $line) && preg_match('/^(?:\p{Lu}\p{Ll}|A\s)/u', $after) ? ': ' : ', ';
    }
}
