<?php

namespace App\Data;

use App\Enums\PageStatus;
use App\Models\DataSource;
use App\Models\Page;
use App\Models\PageType;
use App\PageTypes\PageTypeSchema;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Brings spreadsheet rows in as pages. The page address is what tells rows apart: a row whose address is
 * known updates that page's data, a new address adds a page. Nothing is ever deleted by an import.
 */
class RowImporter
{
    /** Best guess of which column fills which field. @return array<string, string> field key => column ('' = none) */
    public static function guess(array $fields, array $columns): array
    {
        $norm = fn (string $s) => preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($s)));
        $map = [];
        $taken = [];
        foreach ($fields as $f) {
            $map[$f['key']] = '';
            foreach ($columns as $c) {
                if (! in_array($c, $taken, true) && $norm($c) !== '' && in_array($norm($c), [$norm($f['key']), $norm($f['label'])], true)) {
                    $map[$f['key']] = $taken[] = $c;
                    break;
                }
            }
        }
        // Then names that begin alike: "Delivery time" for "Delivery". The person sees and can change each match.
        foreach ($fields as $f) {
            foreach ($map[$f['key']] === '' ? $columns : [] as $c) {
                [$a, $b] = [$norm($c), $norm($f['label'])];
                if (! in_array($c, $taken, true) && min(strlen($a), strlen($b)) >= 4 && (str_starts_with($a, $b) || str_starts_with($b, $a))) {
                    $map[$f['key']] = $taken[] = $c;
                    break;
                }
            }
        }

        return $map;
    }

    /** @return array<string, string> field key => message, for matches that cannot work */
    public static function mappingErrors(array $type, array $mapping, array $columns): array
    {
        $errors = [];
        $inAddress = PageTypeSchema::tokens($type['url_pattern']);
        foreach ($type['fields'] as $f) {
            $column = $mapping[$f['key']] ?? '';
            if ($column !== '' && ! in_array($column, $columns, true)) {
                $errors[$f['key']] = "There is no column \"$column\" any more.";
            } elseif ($column === '' && in_array($f['key'], $inAddress, true)) {
                $errors[$f['key']] = 'Pick a column. This field is part of the page address.';
            }
        }

        return $errors;
    }

    /**
     * @return array{added: int, updated: int, unchanged: int, incomplete: int, skipped: int, reasons: list<string>}
     */
    public static function import(PageType $pageType, CsvTable $table, array $mapping, ?DataSource $source = null): array
    {
        $type = $pageType->definition();
        $company = app(CurrentWorkspace::class)->require()->name;
        $mapped = array_filter($type['fields'], fn ($f) => ($mapping[$f['key']] ?? '') !== '');
        $result = ['added' => 0, 'updated' => 0, 'unchanged' => 0, 'incomplete' => 0, 'skipped' => 0, 'reasons' => []];
        $skip = function (int $line, string $why) use (&$result) {
            $result['skipped']++;
            if (count($result['reasons']) < 50) {
                $result['reasons'][] = "Row $line: $why";
            }
        };
        $seen = [];
        // Pages that are online keep their address when the pattern changes. They are recognised by the values in it.
        $online = Page::where('page_type_id', $pageType->id)->whereNotNull('live_revision')->select(['id', 'workspace_id', 'url_path', 'values'])->get()
            ->mapWithKeys(fn ($p) => [RowData::addressValues($type, $p->values) => $p->url_path]);
        $removed = array_flip($source?->removed ?? []);

        DB::transaction(function () use ($table, $mapped, $mapping, $type, $company, $pageType, $source, $skip, $online, $removed, &$result, &$seen) {
            foreach (array_chunk($table->rows, 200) as $chunk) {
                $ready = [];
                foreach ($chunk as $row) {
                    $values = [];
                    foreach ($mapped as $f) {
                        $values[$f['key']] = RowData::clean($f, $row['cells'][$mapping[$f['key']]] ?? '');
                    }
                    try {
                        $id = RowData::identity($type, $values, $company);
                    } catch (DataException $e) {
                        $skip($row['line'], $e->getMessage());

                        continue;
                    }
                    $id['url_path'] = $online[RowData::addressValues($type, $values)] ?? $id['url_path'];
                    if (isset($removed[$id['url_path']])) {
                        $skip($row['line'], "the page {$id['url_path']} was deleted here. To have it again, use Add a page.");

                        continue;
                    }
                    if (isset($seen[$id['url_path']])) {
                        $skip($row['line'], "same address as row {$seen[$id['url_path']]} ({$id['url_path']}).");

                        continue;
                    }
                    $seen[$id['url_path']] = $row['line'];
                    $ready[] = [$row['line'], $values, $id];
                }

                $known = Page::whereIn('url_path', array_map(fn ($r) => $r[2]['url_path'], $ready))->lockForUpdate()->get()->keyBy('url_path');
                foreach ($ready as [$line, $values, $id]) {
                    $page = $known->get($id['url_path']);
                    if ($page && $page->page_type_id !== $pageType->id) {
                        $skip($line, "the address {$id['url_path']} belongs to a page of another page type.");

                        continue;
                    }
                    $isNew = ! $page;
                    $changed = $isNew;
                    if ($isNew) {
                        $page = new Page(['page_type_id' => $pageType->id, 'values' => []]);
                        $page->created_by = auth()->id();
                    }
                    $changed = self::apply($page, $type, $values, $id) || $changed;
                    if ($source) {
                        $page->data_source_id = $source->id;
                    }
                    $page->save();

                    $result[$isNew ? 'added' : ($changed ? 'updated' : 'unchanged')]++;
                    if ($page->problems) {
                        $result['incomplete']++;
                    }
                }
            }
        });

        return $result;
    }

    /** Put new values on a page. Fields not given keep what they have. Returns whether the data changed. */
    public static function apply(Page $page, array $type, array $values, array $identity): bool
    {
        $old = $page->values;
        $new = array_merge($old, $values);
        $changed = collect($values)->contains(fn ($v, $k) => ! array_key_exists($k, $old) || $old[$k] !== $v);

        $page->values = $new;
        $page->problems = RowData::problems($type['fields'], $new, $type['rules']['facts_required']);
        // What visitors see changes only with a text that someone approved.
        $page->fill($page->isOnline() ? array_diff_key($identity, ['title' => 1]) : $identity);
        if ($changed && ($page->content || $page->status === PageStatus::Writing)) {
            $page->data_changed = true;
            if ($page->status === PageStatus::Approved) {
                $page->status = PageStatus::ToCheck;
                $page->reviewed_by = $page->reviewed_at = null;
            }
        }

        return $changed;
    }
}
