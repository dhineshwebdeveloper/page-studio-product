<?php

namespace App\Search;

use App\Models\GoogleConnection;
use App\Models\Page;
use App\Models\SearchDay;
use App\Models\SearchRow;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;

/** Brings Google Search numbers to the pages that are online, and says what to improve. */
class SearchResults
{
    private const KEEP = 5000; // rows of each kind

    /** @return int pages Google showed at least once */
    public static function update(GoogleConnection $google): int
    {
        $token = Google::token((string) $google->client_email, (string) $google->private_key);
        $property = (string) $google->property;
        $pages = [];
        foreach ($byPage = Google::results($token, $property, ['page']) as $row) {
            $pages[self::key($row['keys'][0])] = $row;
        }
        $queries = [];
        foreach ($byTerm = Google::results($token, $property, ['page', 'query']) as $row) {
            $key = self::key($row['keys'][0]);
            if (count($queries[$key] ?? []) < 5) {
                $queries[$key][] = ['q' => mb_substr($row['keys'][1], 0, 150), 'clicks' => (int) $row['clicks'], 'impressions' => (int) $row['impressions'], 'position' => round($row['position'] ?? 0, 1)];
            }
        }

        self::keep('page', $byPage, Google::results($token, $property, ['page'], 28));
        self::keep('term', $byTerm, Google::results($token, $property, ['page', 'query'], 28));
        self::keepDays(Google::results($token, $property, ['date'], 0, 90));

        $shown = 0;
        foreach (Page::whereNotNull('live_revision')->whereNotNull('live_url')->select(['id', 'live_url'])->lazyById(500) as $page) {
            $key = self::key($page->live_url);
            $row = $pages[$key] ?? null;
            $shown += $row ? 1 : 0;
            Page::whereKey($page->id)->toBase()->update([
                'clicks' => (int) ($row['clicks'] ?? 0),
                'impressions' => (int) ($row['impressions'] ?? 0),
                'position' => isset($row['position']) ? round($row['position'], 1) : null,
                'queries' => json_encode($queries[$key] ?? [], JSON_UNESCAPED_UNICODE),
            ]);
        }
        $google->update(['ai' => self::inAiAnswers($token, $property), 'synced_at' => now(), 'last_error' => null]);

        return $shown;
    }

    /** The whole website, also pages that were not made here: these 28 days next to the 28 before. */
    private static function keep(string $kind, array $rows, array $before): void
    {
        $workspace = app(CurrentWorkspace::class)->require()->id;
        $id = fn ($r) => self::key($r['keys'][0]).'|'.mb_strtolower($r['keys'][1] ?? '');
        $all = [];
        foreach ([['', $rows], ['prev_', $before]] as [$as, $part]) {
            foreach ($part as $r) {
                $k = $id($r);
                $all[$k] ??= ['workspace_id' => $workspace, 'kind' => $kind, 'hash' => sha1(self::key($r['keys'][0])), 'url' => mb_substr($r['keys'][0], 0, 500), 'term' => isset($r['keys'][1]) ? mb_substr(mb_strtolower($r['keys'][1]), 0, 200) : null,
                    'clicks' => 0, 'impressions' => 0, 'position' => 0, 'prev_clicks' => 0, 'prev_impressions' => 0, 'prev_position' => null];
                // An address with and without its last slash is one page. The place counts by how often it was seen.
                $seen = $all[$k][$as.'impressions'] + $r['impressions'];
                $all[$k][$as.'position'] = $seen ? round((($all[$k][$as.'position'] ?? 0) * $all[$k][$as.'impressions'] + $r['position'] * $r['impressions']) / $seen, 1) : round($r['position'], 1);
                $all[$k][$as.'clicks'] += (int) $r['clicks'];
                $all[$k][$as.'impressions'] = (int) $seen;
            }
        }
        usort($all, fn ($a, $b) => max($b['impressions'], $b['prev_impressions']) <=> max($a['impressions'], $a['prev_impressions']));
        DB::transaction(function () use ($kind, $all) {
            SearchRow::where('kind', $kind)->delete();
            foreach (array_chunk(array_slice($all, 0, self::KEEP), 500) as $part) {
                SearchRow::insert($part);
            }
        });
    }

    private static function keepDays(array $rows): void
    {
        $workspace = app(CurrentWorkspace::class)->require()->id;
        $days = array_map(fn ($r) => ['workspace_id' => $workspace, 'day' => $r['keys'][0], 'clicks' => (int) $r['clicks'], 'impressions' => (int) $r['impressions'], 'position' => round($r['position'] ?? 0, 1)],
            array_filter($rows, fn ($r) => preg_match('/^\d{4}-\d\d-\d\d$/', $r['keys'][0])));
        foreach (array_chunk($days, 200) as $part) {
            SearchDay::upsert($part, ['workspace_id', 'day'], ['clicks', 'impressions', 'position']);
        }
    }

    /** How often Google showed the website in its AI answers. Null when Google does not say. */
    private static function inAiAnswers(string $token, string $property): ?array
    {
        try {
            $pages = Google::results($token, $property, ['page'], scope: 'generativeAi');
            $days = Google::results($token, $property, ['date'], scope: 'generativeAi');
            $before = Google::results($token, $property, ['date'], 28, scope: 'generativeAi');
        } catch (GoogleException $e) {
            if ($e->retryable) {
                throw $e;
            }

            return null; // The other numbers are there all the same.
        }
        usort($pages, fn ($a, $b) => $b['impressions'] <=> $a['impressions']);
        $sum = fn ($rows, $what) => (int) array_sum(array_column($rows, $what));

        return ['clicks' => $sum($days, 'clicks'), 'impressions' => $sum($days, 'impressions'), 'prev_clicks' => $sum($before, 'clicks'), 'prev_impressions' => $sum($before, 'impressions'),
            'pages' => array_map(fn ($r) => ['url' => mb_substr($r['keys'][0], 0, 500), 'clicks' => (int) $r['clicks'], 'impressions' => (int) $r['impressions']], array_slice($pages, 0, 10))];
    }

    /** Numbers of a property that is no longer read. */
    public static function forget(): void
    {
        SearchRow::query()->delete();
        SearchDay::query()->delete();
        GoogleConnection::query()->update(['ai' => null]);
    }

    /** One address, however it is written. */
    public static function key(string $url): string
    {
        $p = parse_url($url) ?: [];

        return strtolower($p['host'] ?? '').rtrim(rawurldecode($p['path'] ?? ''), '/');
    }

    /** What to do about a page, most useful first. Needs clicks, impressions, position, speed_score and published_at. */
    public static function advice(Page $page): ?string
    {
        $seen = $page->impressions;

        return match (true) {
            $seen === 0 && $page->published_at?->lt(now()->subDays(30)) => 'Google has not shown this page in 28 days. Link to it from other pages of your website.',
            $seen >= 100 && $page->position <= 10 && $page->clicks / $seen < 0.01 => 'Many people see it in Google, few open it. Write a better search title and description.',
            $seen >= 50 && $page->position > 10 && $page->position <= 20 => 'On page 2 of Google. A fuller text that answers the searches below can lift it.',
            $page->speed_score !== null && $page->speed_score < 50 => 'Slow on phones. This is mostly the theme and plugins of the website.',
            default => null,
        };
    }
}
