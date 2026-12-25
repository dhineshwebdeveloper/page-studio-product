<?php

namespace App\Writing;

use App\Enums\PageStatus;
use App\Models\Page;
use App\PageTypes\RuleChecker;

/**
 * How much of a page is a near copy of another page in the workspace.
 * Each page's own short values (its city, its product) are taken out first, so two pages that differ only in
 * the city name count as the copies they are.
 */
class Similarity
{
    private const RUN = 5; // words in a row that count as "the same text"

    /** @return array{percent: int, page: ?Page, same: list<string>} the closest other page and some phrases both have */
    public static function closest(Page $page, array $content): array
    {
        $mine = self::runs($content, $page->values);
        $best = ['percent' => 0, 'page' => null, 'same' => []];
        if (! $mine) {
            return $best;
        }
        $others = Page::whereNotNull('content')->where('status', '!=', PageStatus::Rejected)->whereKeyNot($page->id)
            ->select(['id', 'workspace_id', 'public_id', 'title', 'values', 'content'])->lazyById(100);
        foreach ($others as $other) {
            $same = array_intersect_key($mine, self::runs($other->content, $other->values));
            $percent = (int) round(count($same) / count($mine) * 100);
            if ($percent > $best['percent']) {
                // Every fifth phrase, so that they come from different sentences.
                $some = array_filter(array_keys($same), fn ($i) => $i % self::RUN === 0, ARRAY_FILTER_USE_KEY);
                $best = ['percent' => $percent, 'page' => $other, 'same' => array_map(fn ($p) => str_replace('_', '...', $p), array_slice(array_values($some), 0, 12))];
            }
        }

        return $best;
    }

    /** @return array<string, true> */
    private static function runs(array $content, array $values): array
    {
        $text = mb_strtolower(RuleChecker::pageText($content));
        $own = array_filter($values, fn ($v) => is_string($v) && $v !== '' && mb_strlen($v) <= 60);
        usort($own, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($own as $v) {
            $text = preg_replace('/(?<![\p{L}\p{M}\p{N}])'.preg_quote(mb_strtolower($v), '/').'(?![\p{L}\p{M}\p{N}])/u', ' _ ', $text);
        }
        $words = preg_split('/[^\p{L}\p{M}\p{N}_]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $runs = [];
        for ($i = 0; $i + self::RUN <= count($words); $i++) {
            $runs[implode(' ', array_slice($words, $i, self::RUN))] = true;
        }

        return $runs;
    }
}
