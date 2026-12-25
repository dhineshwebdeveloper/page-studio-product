<?php

namespace App\Data;

use App\Models\Page;
use App\Models\PageType;
use App\PageTypes\PageTypeSchema;
use Illuminate\Support\Str;

/** Turns what a person typed or a spreadsheet held into one page's data, and says what is missing. */
class RowData
{
    /** One value in the form its field needs: a list for list fields, text for the rest. */
    public static function clean(array $field, mixed $value): string|array
    {
        if ($field['type'] !== 'list') {
            return mb_substr(trim(is_array($value) ? implode(', ', $value) : (string) $value), 0, 5000);
        }
        if (! is_array($value)) {
            $value = trim((string) $value);
            // A spreadsheet cell often holds a list on one line: "one | two" or "one; two".
            $value = preg_split(preg_match('/\R/', $value) ? '/\R/' : (str_contains($value, '|') ? '/\|/' : '/;/'), $value);
        }
        $items = array_map(fn ($v) => mb_substr(trim(preg_replace('/^\s*[-•*]\s+/u', '', (string) $v)), 0, 1000), $value);

        return array_slice(array_values(array_filter($items, 'strlen')), 0, 100);
    }

    /** @return list<string> what stops this row from being written */
    public static function problems(array $fields, array $values, int $facts = 0): array
    {
        $out = [];
        foreach ($fields as $f) {
            $v = $values[$f['key']] ?? '';
            if ($v === '' || $v === []) {
                if ($f['required']) {
                    $out[] = "{$f['label']} is empty.";
                }
            } elseif ($f['type'] === 'number' && (! preg_match('/\p{Nd}/u', (string) $v) || mb_strlen((string) $v) > 60)) {
                $out[] = "{$f['label']} is not a number.";
            } elseif ($f['type'] === 'url' && ! preg_match('#^https?://[^\s/]+\.[^\s]+$#i', (string) $v)) {
                $out[] = "{$f['label']} is not a link. Links start with https://.";
            }
        }
        // Without facts of its own a page can only repeat what others say, so it is not written.
        $have = array_sum(array_map(fn ($f) => $f['is_fact'] ? count(array_filter((array) ($values[$f['key']] ?? []), fn ($v) => trim((string) $v) !== '')) : 0, $fields));
        if ($facts > 0 && ! $out && $have < $facts) {
            $out[] = "This row has $have ".($have === 1 ? 'fact' : 'facts')."; a page of this kind needs $facts. Add what is true only for this page.";
        }

        return $out;
    }

    /** The page's address and heading. Throws when a field in the address has no usable value. */
    public static function identity(array $type, array $values, string $company): array
    {
        $values['company'] = $company;
        foreach (PageTypeSchema::tokens($type['url_pattern']) as $token) {
            if (PageTypeSchema::fill('{'.$token.'}', $values, true) === '') {
                $label = collect($type['fields'])->firstWhere('key', $token)['label'] ?? $token;
                throw new DataException(trim(is_array($v = $values[$token] ?? '') ? implode('', $v) : (string) $v) === '' ? "$label is empty, so the page has no address."
                    : "$label cannot be turned into a web address. Write it in Latin letters, or add a field for the address.");
            }
        }
        $path = PageTypeSchema::fill($type['url_pattern'], $values, true);
        if (strlen($path) > 255) {
            throw new DataException('The page address is longer than 255 characters.');
        }

        return ['url_path' => $path, 'title' => Str::limit(trim(PageTypeSchema::fill($type['seo']['h1_pattern'], $values)), 250, '') ?: $path];
    }

    /** Are these two rows about the same thing? Then a page that is online keeps its address, also after the pattern was changed. */
    public static function addressValues(array $type, array $values): string
    {
        return implode('|', array_map(fn ($t) => mb_strtolower(implode(', ', (array) ($values[$t] ?? ''))), array_diff(PageTypeSchema::tokens($type['url_pattern']), ['company'])));
    }

    /** The full row the AI instructions and the rule check work from. */
    public static function forWriting(array $type, array $values, string $company): array
    {
        $row = ['company' => $company];
        foreach ($type['fields'] as $f) {
            $row[$f['key']] = self::clean($f, $values[$f['key']] ?? '');
        }

        return $row;
    }

    /** After a page type changes: work out addresses, headings and missing data again for its pages that are not online. */
    public static function refresh(PageType $pageType, string $company): void
    {
        $type = $pageType->definition();
        foreach ($pageType->pages()->whereNull('live_revision')->lazyById(200) as $page) {
            $page->problems = self::problems($type['fields'], $page->values, $type['rules']['facts_required']);
            try {
                $id = self::identity($type, $page->values, $company);
                if ($id['url_path'] !== $page->url_path && Page::where('url_path', $id['url_path'])->exists()) {
                    throw new DataException("Another page already has the address {$id['url_path']}.");
                }
                $page->fill($id);
            } catch (DataException $e) {
                $page->problems = [...$page->problems, $e->getMessage()];
            }
            $page->save();
        }
    }
}
