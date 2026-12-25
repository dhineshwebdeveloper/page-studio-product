<?php

namespace App\Publishing;

use App\Models\Page;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Collection;

/** Links between pages made here, for companies that switched them on. */
class RelatedPages
{
    private const MOST = 5;

    /** The nearest online pages of the same website: they share the most of what they are about. @param  ?Collection  $pool  of pool(), to read it once for many pages. @return list<Page> */
    public static function for(Page $page, ?Collection $pool = null): array
    {
        if (self::heading() === null || ! $page->site_id) {
            return [];
        }
        $mine = self::subjects($page);

        return ($pool ?? self::pool($page->site_id))->reject(fn ($r) => $r[0]->id === $page->id)
            ->map(fn ($r) => [$p = $r[0], count(array_intersect_key($mine, $r[1])) * 10 + (int) ($p->page_type_id === $page->page_type_id), ($p->id > $page->id ? $p->id - $page->id : $p->id - $page->id + 1_000_000_000)])
            ->filter(fn ($r) => $r[1] > 0)
            // Equal ones go round in a circle, so each page gets links and not always the first five.
            ->sort(fn ($a, $b) => [$b[1], $a[2]] <=> [$a[1], $b[2]])->take(self::MOST)->pluck(0)->values()->all();
    }

    /** @return Collection<int, array{Page, array<string, true>}> */
    private static function pool(int $site): Collection
    {
        return Page::where('site_id', $site)->whereNotNull('live_revision')->whereNotNull('live_url')->select(['id', 'title', 'values', 'live_url', 'page_type_id'])->orderBy('id')->limit(2000)->get()
            ->toBase()->map(fn ($p) => [$p, self::subjects($p)]);
    }

    /** What the reader sees above the links; null: no links. */
    public static function heading(): ?string
    {
        return (app(CurrentWorkspace::class)->require()->seo['related'] ?? '') ?: null;
    }

    /** Changes when other pages should be linked than the ones that are online. */
    public static function mark(Page $page, ?Collection $pool = null): string
    {
        return sha1(self::heading().json_encode(array_map(fn ($p) => [$p->live_url, $p->title], self::for($page, $pool))));
    }

    /** Send live pages again whose links are out of date. Their approved text stays the same. */
    public static function refresh(int $most = 200): int
    {
        $count = 0;
        $pools = [];
        if (PublishQueue::blocked()) {
            return 0;
        }
        foreach (Page::where('status', 'live')->whereColumn('revision', 'live_revision')->lazyById(100) as $page) {
            if ($count >= $most) {
                break;
            }
            // Pages from before this existed have no mark; without links there is nothing to do for them.
            if (($page->related ?? sha1('[]')) !== self::mark($page, $page->site_id ? $pools[$page->site_id] ??= self::pool($page->site_id) : null)) {
                $count += (int) PublishQueue::again($page);
            }
        }

        return $count;
    }

    /** Short values such as the service and the city. @return array<string, true> */
    private static function subjects(Page $page): array
    {
        $out = [];
        foreach ($page->values ?? [] as $key => $v) {
            if (is_string($v) && $v !== '' && mb_strlen($v) <= 60) {
                $out["$key|".mb_strtolower($v)] = true;
            }
        }

        return $out;
    }
}
