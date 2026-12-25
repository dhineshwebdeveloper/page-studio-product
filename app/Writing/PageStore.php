<?php

namespace App\Writing;

use App\Data\RowData;
use App\Enums\PageStatus;
use App\Models\Page;
use App\Models\PageVersion;
use App\PageTypes\PageTypeSchema;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The one way new text gets onto a page: it is checked, kept in the history and sent to "To check". */
class PageStore
{
    /**
     * @param  callable(Page): bool  $still  asked on the locked row: may this text still be saved?
     * @param  array  $extra  more columns to set (model, tokens)
     */
    public static function put(Page $page, array $content, array $check, string $source, callable $still, array $extra = [], ?int $userId = null): bool
    {
        return DB::transaction(function () use ($page, $content, $check, $source, $still, $extra, $userId) {
            $fresh = Page::whereKey($page->id)->lockForUpdate()->first();
            if (! $fresh || ! $still($fresh)) {
                return false;
            }
            $extra = array_map(fn ($v) => $v instanceof Closure ? $v($fresh) : $v, $extra);
            $type = $page->pageType->definition();
            $company = app(CurrentWorkspace::class)->require()->name;
            $row = RowData::forWriting($type, $fresh->values, $company);
            $fresh->forceFill($extra + [
                'title' => Str::limit(trim(PageTypeSchema::fill($type['seo']['h1_pattern'], $row)), 250, '') ?: $fresh->title,
                // The headings and their order are part of what a person approves.
                'outline' => array_map(fn ($s) => ['key' => $s['key'], 'heading' => PageTypeSchema::fill($s['heading'], $row)], $type['sections']),
                'content' => $content,
                'issues' => $check['issues'],
                'words' => $check['words'],
                'similarity' => $check['similarity'],
                'revision' => $fresh->revision + 1,
                'status' => PageStatus::ToCheck,
                'error' => null,
                'reject_reason' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ])->save();
            PageVersion::create(['page_id' => $fresh->id, 'revision' => $fresh->revision, 'content' => $content, 'source' => $source, 'user_id' => $userId]);

            return true;
        });
    }
}
