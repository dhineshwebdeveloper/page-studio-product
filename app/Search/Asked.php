<?php

namespace App\Search;

use App\Models\SearchRow;
use App\Models\ToolKeyword;
use App\PageTypes\PageTypeSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * What people really type into Google about the subject of a page, so its questions are not made up.
 * First the company's own numbers (Search Console, Semrush, Ahrefs), then Google's search suggestions.
 * Suggestions are kept for 30 days: the same product words come back on every city page.
 */
class Asked
{
    private const MOST = 40;

    private const DAYS = 30;

    /** @return list<string> */
    public static function about(array $type, array $row, string $country = ''): array
    {
        [$subject, $other, $keyword] = self::subject($type, $row);
        if ($subject === '') {
            return [];
        }
        $out = self::known($subject);
        if (config('studio.google_suggestions')) {
            $seeds = [$keyword, $subject, "$subject price", "$subject vs"];
            if ($type['writing']['language'] === 'English') {
                array_push($seeds, "what is $subject", "how $subject", "which $subject", "is $subject", "why $subject", "can $subject");
            }
            if ($other !== '') {
                $seeds[] = "$subject $other";
            }
            foreach (array_unique(array_filter($seeds)) as $seed) {
                $found = self::suggested($seed, strtolower($country));
                if ($found === null) {
                    break; // Google does not answer now; the page is written with what there is.
                }
                array_push($out, ...$found);
            }
        }

        return array_slice(array_values(array_unique($out)), 0, self::MOST);
    }

    /** The first two values that name the page ("boiler repair", "leeds") and its focus keyword. */
    private static function subject(array $type, array $row): array
    {
        $line = fn ($v) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', is_array($v) ? '' : (string) $v)));
        $pattern = ($type['seo']['keyword_pattern'] ?? '') ?: $type['seo']['h1_pattern'];
        $names = array_values(array_filter(array_map(fn ($t) => $t === 'company' ? '' : $line($row[$t] ?? ''), PageTypeSchema::tokens($pattern)), fn ($v) => $v !== '' && mb_strlen($v) <= 60));

        return [$names[0] ?? '', $names[1] ?? '', $line(PageTypeSchema::fill($pattern, $row))];
    }

    /** @return list<string> */
    private static function known(string $subject): array
    {
        $words = array_filter(preg_split('/[^\p{L}\p{M}\p{N}]+/u', $subject), fn ($w) => mb_strlen($w) >= 3);
        $all = SearchRow::where('kind', 'term')->orderByDesc('impressions')->limit(1000)->pluck('term')
            ->concat(ToolKeyword::orderByDesc('volume')->limit(1000)->pluck('term'));

        return $all->map(fn ($t) => mb_strtolower($t))->unique()
            ->filter(fn ($t) => $words && ! array_filter($words, fn ($w) => ! str_contains($t, rtrim($w, 's'))))->take(20)->values()->all();
    }

    /** @return ?list<string> null when Google did not answer */
    private static function suggested(string $phrase, string $country): ?array
    {
        $key = 'asked:'.md5("$country|$phrase");
        if (($kept = Cache::get($key)) !== null) {
            return $kept;
        }
        try {
            $r = Http::timeout(5)->get('https://suggestqueries.google.com/complete/search', array_filter(['client' => 'firefox', 'gl' => $country, 'q' => $phrase]));
            $list = $r->successful() ? json_decode(mb_check_encoding($r->body(), 'UTF-8') ? $r->body() : mb_convert_encoding($r->body(), 'UTF-8', 'ISO-8859-1'), true)[1] ?? null : null;
        } catch (Throwable) {
            $list = null;
        }
        if (! is_array($list)) {
            return null;
        }
        $list = array_values(array_filter(array_map(fn ($s) => is_string($s) ? mb_substr(mb_strtolower(trim($s)), 0, 120) : '', $list), fn ($s) => $s !== '' && $s !== $phrase));
        Cache::put($key, $list, now()->addDays(self::DAYS));

        return $list;
    }
}
