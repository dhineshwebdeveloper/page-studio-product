<?php

namespace App\Writing;

use App\Billing\Billing;
use App\Enums\PageStatus;
use App\Jobs\WritePage;
use App\Models\ActivityLog;
use App\Models\AiConnection;
use App\Models\Page;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Hands pages to the AI and takes them back. */
class WriteQueue
{
    /** Why nothing can be written now, or null. */
    public static function blocked(): ?string
    {
        if ($why = Billing::blocked()) {
            return $why;
        }
        if (Billing::pagesLeft() === 0) {
            return 'The pages of this month are used up. Take a larger plan, or wait for the next month.';
        }

        return AiConnection::exists() ? null : 'Add your AI key first. Pages are written on your own AI account.';
    }

    /** Where to solve what blocked() says. @return array{string, string} route and link text */
    public static function fix(): array
    {
        return Billing::blocked() || Billing::pagesLeft() === 0 ? ['billing', 'Billing'] : ['settings.ai', 'AI keys'];
    }

    /** Waiting and failed pages with complete data and an active page type. */
    public static function writable(Builder $query): Builder
    {
        return $query->whereIn('status', [PageStatus::Waiting, PageStatus::Failed])
            ->whereJsonLength('problems', 0)
            ->whereHas('pageType', fn ($q) => $q->withoutTrashed()->where('status', 'active'));
    }

    public static function addAll(Builder $query): int
    {
        $count = 0;
        $left = Billing::pagesLeft();
        foreach (self::writable($query)->select(['id', 'workspace_id', 'status'])->lazyById(200) as $page) {
            if ($left !== null && $count >= $left) {
                break; // The rest waits for the next month.
            }
            $count += (int) self::add($page);
        }
        if ($count) {
            ActivityLog::record('pages.queued', "Sent $count ".str('page')->plural($count).' to the AI', ['count' => $count]);
        }

        return $count;
    }

    /** The status is part of the update, so two people clicking at once queue a page only once. */
    public static function add(Page $page, ?string $note = null): bool
    {
        $changed = Page::whereKey($page->id)->where('status', $page->status)->whereNotIn('status', [PageStatus::Queued, PageStatus::Writing, PageStatus::Publishing])
            ->update(['status' => PageStatus::Queued, 'error' => null, 'write_token' => $token = Str::random(16)]);
        if ($changed) {
            WritePage::dispatch(app(CurrentWorkspace::class)->require()->id, $page->id, $note, auth()->id(), $token);
        }

        return (bool) $changed;
    }

    /** Take pages the AI has not started on out of the queue. */
    public static function stop(Builder $query): int
    {
        $written = (clone $query)->where('status', PageStatus::Queued)->whereNotNull('content')->update(['status' => PageStatus::ToCheck]);

        return $written + $query->where('status', PageStatus::Queued)->update(['status' => PageStatus::Waiting]);
    }
}
