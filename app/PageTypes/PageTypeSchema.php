<?php

namespace App\PageTypes;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The shape of a page type, in one place: what each part may hold, how {tokens} in patterns work,
 * and how a pattern is filled from one data row. Everything the builder saves goes through normalize().
 */
class PageTypeSchema
{
    public const FIELD_TYPES = [
        'text' => 'Short text',
        'long_text' => 'Long text',
        'list' => 'List',
        'number' => 'Number',
        'url' => 'Link',
    ];

    public const SECTION_KINDS = [
        'text' => 'Paragraphs',
        'list' => 'List of points',
        'faq' => 'Questions and answers',
    ];

    /** Tokens every pattern may use without a field of that name. */
    public const BUILT_IN = ['company' => 'Your company name'];

    public const MAX_FIELDS = 40;

    public const MAX_SECTIONS = 20;

    public static function defaultSeo(): array
    {
        return [
            'h1_pattern' => '',
            'title_pattern' => '',
            'description_hint' => 'Say what the page offers and where, in one plain sentence. No hype.',
            'keyword_pattern' => '',
            'title_max' => 60,
            'description_max' => 155,
        ];
    }

    public static function defaultWriting(): array
    {
        return ['about' => '', 'voice' => 'Plain, specific and friendly. Short sentences. No marketing hype.', 'audience' => '', 'language' => 'English', 'extra' => ''];
    }

    public static function defaultRules(): array
    {
        return [
            'min_words' => 600,
            'similarity_flag' => 25,
            'keyword_max_uses' => 4,
            'faq_answer_min_words' => 25,
            'facts_required' => 2,
            'no_hype' => true,
            'no_promises' => true,
            'delivery_times_need_data' => true,
            'claims_need_data' => true,
            'numbers_need_data' => true,
            'keyword_placed' => true,
            'no_long_dashes' => true,
            'google_questions' => true,
            'second_look' => false,
            'about_field' => '',
            'banned_words' => [],
        ];
    }

    /** {token} names used in a pattern, in order, without repeats. @return list<string> */
    public static function tokens(string $pattern): array
    {
        preg_match_all('/\{([a-z][a-z0-9_]*)\}/', $pattern, $m);

        return array_values(array_unique($m[1]));
    }

    /** Fill a pattern from a row. $slug: each value becomes a URL part ("Leeds City" -> "leeds-city"). */
    /** A value as part of an address: "1.5 ton" is not "15 ton", and a name in Tamil or Hindi is written in Latin letters. */
    public static function slug(string $v): string
    {
        $v = preg_replace('/(?<=\d),(?=\d{2,3}(?:,\d{2,3})*(?!\d))/', '', RuleChecker::digits($v)); // 1,00,000
        $v = preg_replace('/(?<=\d)[.,](?=\d)/', '-', $v);
        if (preg_match('/[^\p{Latin}\p{Cyrillic}\p{Greek}\p{Arabic}\p{Hebrew}\p{Common}\p{Inherited}]/u', $v) && class_exists(\Transliterator::class)) {
            $v = \Transliterator::create('Any-Latin; Latin-ASCII')?->transliterate($v) ?: $v;
        }

        return Str::slug($v);
    }

    public static function fill(string $pattern, array $values, bool $slug = false): string
    {
        return preg_replace_callback('/\{([a-z][a-z0-9_]*)\}/', function ($m) use ($values, $slug) {
            $v = $values[$m[1]] ?? '';
            $v = is_array($v) ? implode(', ', $v) : (string) $v;

            return $slug ? self::slug($v) : $v;
        }, $pattern);
    }

    /** Example values for a preview: each field's example, plus the built-in tokens. */
    public static function exampleRow(array $fields, string $company): array
    {
        $row = ['company' => $company];
        foreach ($fields as $f) {
            $ex = (string) ($f['example'] ?? '');
            $row[$f['key']] = ($f['type'] ?? 'text') === 'list'
                ? array_values(array_filter(array_map('trim', preg_split('/\R/', $ex))))
                : $ex;
        }

        return $row;
    }

    /**
     * Validate and clean everything the builder sends. Throws ValidationException with messages keyed like
     * "fields.2.key" so the editor can show them beside the right input. Returns the cleaned attributes.
     */
    public static function normalize(array $in): array
    {
        $errors = [];
        $out = [];

        $out['name'] = trim((string) ($in['name'] ?? ''));
        if ($out['name'] === '') {
            $errors['name'] = 'Give the page type a name.';
        } elseif (mb_strlen($out['name']) > 120) {
            $errors['name'] = 'Keep the name under 120 characters.';
        }
        $out['description'] = mb_substr(trim((string) ($in['description'] ?? '')), 0, 500) ?: null;
        $out['status'] = ($in['status'] ?? 'draft') === 'active' ? 'active' : 'draft';

        // ---- fields
        $fields = array_values((array) ($in['fields'] ?? []));
        if (! $fields) {
            $errors['fields'] = 'Add at least one field: the data each page is written from.';
        }
        if (count($fields) > self::MAX_FIELDS) {
            $errors['fields'] = 'A page type can have up to '.self::MAX_FIELDS.' fields.';
        }
        $keys = [];
        $out['fields'] = [];
        foreach ($fields as $i => $f) {
            $key = Str::lower(trim((string) ($f['key'] ?? '')));
            $label = trim((string) ($f['label'] ?? ''));
            $type = array_key_exists($f['type'] ?? '', self::FIELD_TYPES) ? $f['type'] : 'text';
            if ($label === '') {
                $errors["fields.$i.label"] = 'Name this field.';
            }
            if ($key === '' && $label !== '') {
                $key = Str::limit(Str::snake(Str::ascii($label)), 40, '');
                $key = preg_replace('/[^a-z0-9_]/', '', $key);
            }
            if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) {
                $errors["fields.$i.key"] = 'Use lowercase letters, numbers and _ only, starting with a letter.';
            } elseif (isset(self::BUILT_IN[$key])) {
                $errors["fields.$i.key"] = "\"$key\" is built in. Choose another name.";
            } elseif (in_array($key, $keys, true)) {
                $errors["fields.$i.key"] = "Another field already uses \"$key\".";
            }
            $keys[] = $key;
            $out['fields'][] = [
                'key' => $key,
                'label' => mb_substr($label, 0, 80),
                'type' => $type,
                'required' => (bool) ($f['required'] ?? false),
                'is_fact' => (bool) ($f['is_fact'] ?? false),
                'hint' => mb_substr(trim((string) ($f['hint'] ?? '')), 0, 300),
                'example' => mb_substr(trim((string) ($f['example'] ?? '')), 0, 2000),
            ];
        }
        $known = array_merge($keys, array_keys(self::BUILT_IN));
        $unknown = fn (string $p) => array_values(array_diff(self::tokens($p), $known));
        $tokenMsg = fn (array $u) => 'No field called '.implode(', ', array_map(fn ($t) => '{'.$t.'}', $u)).'.';

        // ---- URL
        $url = trim((string) ($in['url_pattern'] ?? ''));
        $url = '/'.trim($url, '/').'/';
        if (! preg_match('#^/[a-z0-9\-_/{}]+/$#', $url)) {
            $errors['url_pattern'] = 'Use lowercase letters, numbers, - and / with {field} tokens, for example /{service}-in-{city}/.';
        } elseif (! self::tokens($url)) {
            $errors['url_pattern'] = 'Put at least one {field} in the URL, or every page gets the same address.';
        } elseif ($u = $unknown($url)) {
            $errors['url_pattern'] = $tokenMsg($u);
        }
        $out['url_pattern'] = $url;

        // ---- SEO
        $seo = array_merge(self::defaultSeo(), array_intersect_key((array) ($in['seo'] ?? []), self::defaultSeo()));
        foreach (['h1_pattern' => 'H1', 'title_pattern' => 'Meta title', 'keyword_pattern' => 'Focus keyword'] as $k => $what) {
            $seo[$k] = mb_substr(trim((string) $seo[$k]), 0, 200);
            if ($seo[$k] === '' && $k !== 'keyword_pattern') {
                $errors["seo.$k"] = "$what pattern is needed.";
            } elseif ($u = $unknown($seo[$k])) {
                $errors["seo.$k"] = $tokenMsg($u);
            }
        }
        $seo['description_hint'] = mb_substr(trim((string) $seo['description_hint']), 0, 500);
        $seo['title_max'] = self::int($seo['title_max'], 30, 80);
        $seo['description_max'] = self::int($seo['description_max'], 80, 200);
        $out['seo'] = $seo;

        // ---- sections
        $sections = array_values((array) ($in['sections'] ?? []));
        if (! $sections) {
            $errors['sections'] = 'Add at least one section for the AI to write.';
        }
        if (count($sections) > self::MAX_SECTIONS) {
            $errors['sections'] = 'A page type can have up to '.self::MAX_SECTIONS.' sections.';
        }
        $skeys = [];
        $out['sections'] = [];
        foreach ($sections as $i => $s) {
            $heading = trim((string) ($s['heading'] ?? ''));
            $kind = array_key_exists($s['kind'] ?? '', self::SECTION_KINDS) ? $s['kind'] : 'text';
            $key = Str::lower(trim((string) ($s['key'] ?? '')));
            if ($key === '' && $heading !== '') {
                $key = preg_replace('/[^a-z0-9_]/', '', Str::limit(Str::snake(Str::ascii(preg_replace('/\{[^}]*\}/', '', $heading))), 40, '')) ?: 'section_'.($i + 1);
            }
            if ($heading === '') {
                $errors["sections.$i.heading"] = 'Give this section a heading.';
            } elseif ($u = $unknown($heading)) {
                $errors["sections.$i.heading"] = $tokenMsg($u);
            }
            if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) {
                $errors["sections.$i.key"] = 'Use lowercase letters, numbers and _ only.';
            } elseif (in_array($key, $skeys, true)) {
                $key .= '_'.($i + 1);
            }
            $skeys[] = $key;
            $min = self::int($s['min_words'] ?? 0, 0, 3000);
            $max = self::int($s['max_words'] ?? 0, 0, 3000);
            if ($kind === 'text' && $max && $min > $max) {
                $errors["sections.$i.max_words"] = 'The most words must be at least the fewest.';
            }
            $instructions = mb_substr(trim((string) ($s['instructions'] ?? '')), 0, 2000);
            if ($u = $unknown($instructions)) {
                $errors["sections.$i.instructions"] = $tokenMsg($u);
            }
            $out['sections'][] = [
                'key' => $key,
                'heading' => mb_substr($heading, 0, 150),
                'kind' => $kind,
                'instructions' => $instructions,
                'min_words' => $min,
                'max_words' => $max,
                'items' => $kind === 'text' ? 0 : self::int($s['items'] ?? 5, 1, 30),
            ];
        }

        // ---- writing brief
        $w = array_merge(self::defaultWriting(), array_intersect_key((array) ($in['writing'] ?? []), self::defaultWriting()));
        foreach ($w as $k => $v) {
            $w[$k] = mb_substr(trim((string) $v), 0, $k === 'language' ? 40 : 2000);
        }
        $w['language'] = $w['language'] ?: 'English';
        $out['writing'] = $w;

        // ---- rules
        $r = array_merge(self::defaultRules(), array_intersect_key((array) ($in['rules'] ?? []), self::defaultRules()));
        $r['min_words'] = self::int($r['min_words'], 0, 5000);
        $r['similarity_flag'] = self::int($r['similarity_flag'], 5, 90);
        $r['keyword_max_uses'] = self::int($r['keyword_max_uses'], 1, 50);
        $r['faq_answer_min_words'] = self::int($r['faq_answer_min_words'], 0, 200);
        $r['facts_required'] = self::int($r['facts_required'], 0, 20);
        foreach (['no_hype', 'no_promises', 'delivery_times_need_data', 'claims_need_data', 'numbers_need_data', 'keyword_placed', 'no_long_dashes', 'google_questions', 'second_look'] as $b) {
            $r[$b] = (bool) $r[$b];
        }
        $r['about_field'] = in_array($r['about_field'], $keys, true) ? $r['about_field'] : '';
        $banned = is_array($r['banned_words']) ? $r['banned_words'] : preg_split('/[\r\n,]+/', (string) $r['banned_words']);
        $r['banned_words'] = array_slice(array_values(array_unique(array_filter(array_map(fn ($b) => mb_substr(trim((string) $b), 0, 60), $banned), 'strlen'))), 0, 200);
        if ($r['facts_required'] > 0 && ! collect($out['fields'])->contains('is_fact', true)) {
            $errors['rules.facts_required'] = 'Mark at least one field as facts, or set this to 0.';
        }
        $out['rules'] = $r;

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    private static function int(mixed $v, int $min, int $max): int
    {
        return max($min, min($max, (int) $v));
    }
}
