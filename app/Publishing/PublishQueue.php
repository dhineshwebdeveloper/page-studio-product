<?php

namespace App\Publishing;

use App\Billing\Billing;
use App\Enums\PageStatus;
use App\Jobs\PublishPage;
use App\Models\ActivityLog;
use App\Models\Page;
use App\Models\Site;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;

class PublishQueue
{
    public static function blocked(): ?string
    {
        if ($why = Billing::blocked()) {
            return $why;
        }

        return Site::exists() ? null : 'Connect a website first.';
    }

    public static function addAll(Builder $query): int
    {
        $count = 0;
        foreach ($query->where('status', PageStatus::Approved)->select(['id', 'workspace_id', 'site_id', 'live_revision', 'revision'])->lazyById(200) as $page) {
            $count += (int) self::add($page);
        }
        if ($count) {
            ActivityLog::record('pages.publishing', "Sent $count ".str('page')->plural($count).' to the website', ['count' => $count]);
        }

        return $count;
    }

    /** The next few, longest approved first. */
    public static function some(int $count): int
    {
        if ($count < 1 || self::blocked()) {
            return 0;
        }
        $ids = Page::where('status', PageStatus::Approved)->whereNull('publish_error')->orderBy('reviewed_at')->orderBy('id')->limit($count)->pluck('id');

        return self::addAll(Page::whereIn('id', $ids));
    }

    /** The same approved text once more, for example because its links to other pages changed. */
    public static function again(Page $page): bool
    {
        $changed = $page->site_id && Page::whereKey($page->id)->where('status', PageStatus::Live)->where('revision', $page->revision)->whereColumn('revision', 'live_revision')
            ->update(['status' => PageStatus::Publishing, 'publish_error' => null]);
        if ($changed) {
            PublishPage::dispatch($page->workspace_id, $page->id);
        }

        return (bool) $changed;
    }

    /** Status and version are part of the update: only the text that was approved goes online, and only once. */
    public static function add(Page $page): bool
    {
        // A page that is online stays on its website; others go to the main one.
        $site = $page->live_revision && $page->site_id ? $page->site_id : Site::main()?->id;
        $changed = $site && Page::whereKey($page->id)->where('status', PageStatus::Approved)->where('revision', $page->revision)
            // The id on another website means nothing on this one.
            ->update(['status' => PageStatus::Publishing, 'site_id' => $site, 'publish_error' => null] + ($page->site_id === $site ? [] : ['remote_id' => null]));
        if ($changed) {
            PublishPage::dispatch(app(CurrentWorkspace::class)->require()->id, $page->id);
        }

        return (bool) $changed;
    }
}
