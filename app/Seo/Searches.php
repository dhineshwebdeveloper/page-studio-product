<?php

namespace App\Seo;

use App\Models\AiAnswer;
use App\Models\SearchRow;
use App\Models\SeoPage;
use App\Models\ToolKeyword;
use Illuminate\Support\Collection;

/** What people search for, put together from Search Console and the SEO tools. */
class Searches
{
    /** Close to the top: a better page or a few links can bring most here. @return Collection<int, array> */
    public static function close(): Collection
    {
        $rows = SearchRow::where('kind', 'term')->where('impressions', '>=', 10)->whereBetween('position', [3.5, 20.4])->orderByDesc('impressions')->limit(300)->get()
            ->unique('term')->map(fn ($r) => ['term' => $r->term, 'place' => $r->position, 'seen' => $r->impressions, 'clicks' => $r->clicks, 'volume' => null, 'url' => $r->url, 'from' => 'Google']);
        $tool = ToolKeyword::where('own', true)->whereBetween('position', [4, 20])->orderByDesc('volume')->limit(300)->get()->keyBy('term');

        return $rows->map(fn ($r) => ['volume' => $tool->pull($r['term'])?->volume] + $r)
            ->concat($tool->values()->map(fn ($t) => ['term' => $t->term, 'place' => $t->position, 'seen' => null, 'clicks' => null, 'volume' => $t->volume, 'url' => $t->url, 'from' => SeoTool::NAMES[$t->tool]]))
            ->values();
    }

    /** Searches that brought clearly fewer visitors than in the 28 days before. @return Collection<int, SearchRow> */
    public static function losing(string $kind = 'term'): Collection
    {
        return SearchRow::where('kind', $kind)->where('prev_clicks', '>=', 5)->whereRaw('clicks < prev_clicks * 0.7')->orderByRaw('prev_clicks - clicks desc')->limit(100)->get();
    }

    /** @return Collection<int, SearchRow> */
    public static function winning(string $kind = 'term'): Collection
    {
        return SearchRow::where('kind', $kind)->where('clicks', '>=', 5)->whereRaw('clicks > prev_clicks * 1.3')->orderByRaw('cast(clicks as signed) - cast(prev_clicks as signed) desc')->limit(100)->get();
    }

    /** A competitor is on the first two pages, this website is not. @return Collection<int, array> */
    public static function gaps(): Collection
    {
        $own = ToolKeyword::where('own', true)->pluck('term')->merge(SearchRow::where('kind', 'term')->where('position', '<=', 20)->pluck('term'))->flip();

        return ToolKeyword::where('own', false)->orderByDesc('volume')->limit(1000)->get()->reject(fn ($k) => $own->has($k->term))->groupBy('term')
            ->map(fn ($g, $term) => ['term' => (string) $term, 'volume' => $g->max('volume'), 'who' => $g->sortBy('position')->unique('domain')->map(fn ($k) => ['domain' => $k->domain, 'place' => $k->position, 'url' => $k->url])->values()->all()])->values();
    }

    /** What the plan is made from. The numbers stay here; the AI only groups the words. @return Collection<string, array> term => numbers */
    public static function forPlan(): Collection
    {
        $brand = mb_strtolower(preg_replace('/^www\.|\..*$/', '', (string) parse_url((string) SeoPage::orderBy('id')->value('url'), PHP_URL_HOST)));

        return self::gaps()->take(80)->map(fn ($g) => ['term' => $g['term'], 'volume' => $g['volume'], 'place' => null, 'url' => null])
            ->concat(self::close()->take(80)->map(fn ($c) => ['term' => $c['term'], 'volume' => $c['volume'] ?? $c['seen'], 'place' => $c['place'], 'url' => $c['url']]))
            ->concat(AiAnswer::missed()->map(fn ($q) => ['term' => mb_strtolower($q), 'volume' => null, 'place' => null, 'url' => null]))
            ->reject(fn ($t) => $brand !== '' && str_contains(str_replace(' ', '', $t['term']), $brand))->unique('term')->keyBy('term');
    }
}
