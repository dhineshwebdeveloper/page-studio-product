<?php

namespace App\Writing;

use App\Data\RowData;
use App\Models\Page;
use App\PageTypes\RuleChecker;

/** All checks on a page's text: the page type's rules plus the near-copy check. */
class PageCheck
{
    /** @return array{issues: list<array{level: string, code: string, message: string, same?: list<string>}>, words: int, similarity: int} */
    public static function run(Page $page, array $type, array $content, string $company): array
    {
        $result = RuleChecker::check($type, $content, RowData::forWriting($type, $page->values, $company));
        $closest = Similarity::closest($page, $content);
        if ($closest['page'] && $closest['percent'] > $type['rules']['similarity_flag']) {
            $result['issues'][] = [
                'level' => 'must',
                'code' => 'similar',
                'message' => "{$closest['percent']}% of the text is the same as the page \"{$closest['page']->title}\"; the limit is {$type['rules']['similarity_flag']}%. Say things only this page can say.",
                'same' => $closest['same'],
            ];
        }

        return $result + ['similarity' => $closest['percent']];
    }

    /** Notes that are worth a round with the AI, because they decide how the page is found. */
    public static function foundByCount(array $issues): int
    {
        return count(array_filter($issues, fn ($i) => in_array($i['code'], RuleChecker::FOUND_BY, true)));
    }

    /** @param  list<array{level: string}>  $issues */
    public static function mustCount(array $issues): int
    {
        return count(array_filter($issues, fn ($i) => $i['level'] === 'must'));
    }
}
