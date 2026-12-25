<?php

namespace App\Seo;

use App\Models\Page;
use App\Models\SearchRow;
use App\Models\SeoConnection;
use App\Models\SeoIssue;
use App\Models\SeoPage;
use App\Models\SeoReport;
use App\Models\Site;
use App\Models\ToolKeyword;
use App\Models\Workspace;
use App\Search\SearchResults;
use App\Support\CurrentWorkspace;
use App\Support\OutsideHttp;
use App\Support\UnsafeUrl;
use Illuminate\Support\Facades\DB;

/** Checks a company's whole website and keeps one row per problem and address up to date. */
class Report
{
    private const TITLE_MAX = 65;

    private const DESCRIPTION_MAX = 165;

    private const THIN = 200; // words

    /** A changed page gets this long to move in Google before the same problem counts again. */
    private const WATCH_DAYS = 28;

    /** @var array<string, array> fingerprint => what was found */
    private array $found = [];

    /** @var array<string, PageFacts> address key => facts */
    private array $facts = [];

    /** @var array<string, string> address key => full address */
    private array $urls = [];

    /** @var array<string, true> address keys that were opened, also broken ones */
    private array $opened = [];

    /** Pages whose state is known now: read, sent on, or gone. */
    private array $judged = [];

    /** Pages that name another page we read as the real one. */
    private array $copies = [];

    /** Pages Google is asked to list: in the sitemap, or made here. */
    private array $wanted = [];

    /** Some page gave no usable answer, so what is missing may only be unread. */
    private bool $gaps = false;

    private bool $whole = false;

    private const LISTS = 40;

    /** @var array<string, array<string, true>> address key => keys of the pages that link to it */
    private array $in = [];

    /** @var array<string, int> address key => milliseconds */
    private array $ms = [];

    /** @var array<string, string> address key => key it is sent on to */
    private array $sentTo = [];

    private string $home = '';

    /** Kinds this run could not judge, so their open problems stay as they are. @var list<string> */
    private array $unknown = [];

    /** @var array<string, Page> address key => page made here */
    private array $ours = [];

    /** The website of a company as it set it, or as its publishing goes. */
    public static function website(Workspace $workspace): ?string
    {
        if ($url = $workspace->seo['url'] ?? null) {
            return $url;
        }
        $site = Site::main();
        if (! $site || $site->kind === 'webhook') {
            return null;
        }
        $url = $site->settings['domain'] ?? $site->url;

        return $site->kind === 'webflow' ? preg_replace('#^(https?://[^/]+).*$#', '$1', $url) : $url;
    }

    public function run(SeoReport $report): void
    {
        $crawler = new Crawler($report->url);
        try {
            OutsideHttp::to($report->url);
        } catch (UnsafeUrl $e) {
            throw new SeoException($e->getMessage());
        }
        foreach (Page::whereNotNull('live_revision')->whereNotNull('live_url')->select(['id', 'workspace_id', 'live_url', 'title', 'status', 'clicks', 'impressions', 'position', 'queries', 'published_at', 'speed_score'])->limit(5000)->get() as $page) {
            $this->ours[SearchResults::key($page->live_url)] = $page;
        }

        $report->is_complete = $this->crawl($crawler, $report->url);
        if (! $this->facts) {
            throw new SeoException('The website could not be opened. Check the address.');
        }
        $this->judge();
        $this->whole = $report->is_complete && ! $this->gaps;
        $this->structure($this->whole);
        $this->google();
        $report->tools = $this->tools(preg_replace('/^www\./', '', (string) parse_url($report->url, PHP_URL_HOST)), $toolsRead);
        $this->save($toolsRead);
        $this->snapshot();
        TrackedKeywords::update();

        $bad = SeoIssue::whereIn('level', ['error', 'warning'])->where('kind', '!=', 'audit')->whereNotIn('status', ['fixed', 'closed', 'ignored', 'watching'])->pluck('url')->map(fn ($u) => SearchResults::key($u))->flip();
        $report->fill([
            'pages' => count($this->facts),
            'good_pages' => count(array_diff_key($this->facts, $bad->all())),
            'counts' => SeoIssue::whereNotIn('status', ['fixed', 'closed', 'ignored'])->toBase()->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind')->all(),
            'score' => $this->score(),
            'status' => 'done', 'finished_at' => now(),
        ])->save();
    }

    /** @return bool false when pages were left unread */
    private function crawl(Crawler $crawler, string $start): bool
    {
        $limit = config('studio.seo_pages');
        $until = microtime(true) + config('studio.seo_seconds');
        $map = array_values(array_filter($crawler->sitemap($limit), [Crawler::class, 'isPage']));
        $inMap = array_flip(array_map([SearchResults::class, 'key'], $map));
        $this->wanted = $inMap + $this->ours;
        $queue = array_merge([parse_url($start, PHP_URL_PATH) ? $start : "$start/"], array_map(fn ($p) => $p->live_url, array_values($this->ours)), $map);
        $from = $broken = $noindex = $detours = [];
        $robots = new Robots($crawler->robots());
        if (! $map) {
            $noMap = true;
        }

        $lists = $listsSeen = [];
        $listsRead = 0;
        $links = function (PageFacts $f, string $at, string $source) use ($crawler, &$from, &$queue, &$lists, &$listsSeen) {
            $base = $f->base ? (Crawler::full($f->base, $at) ?? $at) : $at;
            foreach ($f->links as $link) {
                $to = $crawler->absolute($link, $base, query: true);
                if (! $to || ! Crawler::isPage($to)) {
                    continue;
                }
                [$page, $query] = explode('?', $to, 2) + [1 => ''];
                if (preg_match('/^(page|paged|p|pg)=\d{1,4}$/', $query) && ! isset($listsSeen[$to])) {
                    $listsSeen[$to] = true;
                    $lists[] = $to;
                }
                $from[SearchResults::key($page)][$source] = true;
                $queue[] = $page;
            }
        };

        for ($i = 0; $i < count($queue); $i++) {
            $url = $queue[$i];
            $key = SearchResults::key($url);
            if (isset($this->opened[$key])) {
                continue;
            }
            if (count($this->opened) >= $limit || microtime(true) > $until) {
                $left = true;
                break;
            }
            $this->opened[$key] = true;
            $r = $crawler->get($url);
            if (in_array($r['status'], [404, 410], true)) {
                $broken[$key] = [$url, $r['status']];
                $this->judged[$key] = true;

                continue;
            }
            if ($r['status'] >= 500 && (isset($inMap[$key]) || isset($this->ours[$key]))) {
                $this->urls[$key] = $url;
                $this->add('page_broken', $key, 'error', 'broken', "The page answered with error {$r['status']} when we looked.");
            }
            // No answer, a busy server or a page behind a sign-in says nothing about the page or the links to it.
            if ($r['status'] === 0 || $r['status'] === 429 || $r['status'] >= 500) {
                if ($i === 0) {
                    throw new SeoException('The home page could not be opened'.($r['status'] ? " (error {$r['status']})" : '').'. Check the address, or try again later.');
                }
                $this->gaps = true;
            }
            // A sent-on page is judged under its last address.
            if ($r['status'] !== 200 || $r['html'] === '') {
                if ($r['status'] === 200 && $r['url'] === '') {
                    if ($i === 0 && ($to = parse_url($r['away'] ?? '', PHP_URL_HOST))) {
                        throw new SeoException("Your home page sends visitors to $to. Enter that address under SEO, Settings, and connect it under Websites, then check again.");
                    }
                    $this->judged[$key] = true; // It leaves for another website.
                }

                continue;
            }
            $this->judged[$key] = true;
            $end = SearchResults::key($r['url']);
            $this->home = $this->home ?: $end; // the first page read
            $this->opened[$end] = $this->judged[$end] = true;
            if ($end !== $key) {
                if (! array_diff($r['hops'], [301, 308])) { // A temporary one is meant to end.
                    $detours[$key] = [$url, $r['url'], count($r['hops'])];
                }
                $this->sentTo[$key] = $end;
            } elseif ($r['ms']) {
                $this->ms[$end] = $r['ms'];
            }
            if (isset($this->facts[$end])) {
                continue;
            }
            $f = $this->facts[$end] = PageFacts::read($r['html'], $r['robots']);
            $this->urls[$end] = $r['url'];
            if ($f->noindex && (isset($inMap[$end]) || isset($this->ours[$end]))) {
                $noindex[] = $end;
            } elseif (! $f->noindex && (isset($inMap[$end]) || isset($this->ours[$end])) && ! $robots->allows(parse_url($r['url'], PHP_URL_PATH) ?: '/')) {
                $this->add('robots', $end, 'error', 'blocked', 'The page is in your sitemap or was published from here, but robots.txt forbids Google to read it.');
            }
            $links($f, $r['url'], $end);
            // Pages 2, 3 and so on of a list are read for their links only.
            while ($lists && $listsRead < self::LISTS && microtime(true) < $until) {
                $list = array_shift($lists);
                $listsRead++;
                $r = $crawler->get($list);
                if ($r['status'] === 200 && $r['html'] !== '') {
                    $links(PageFacts::read($r['html']), $r['url'], SearchResults::key($list));
                }
            }
        }

        foreach ($noindex as $key) {
            $this->add('noindex', $key, 'error', 'noindex', 'The page is in your sitemap or was published from here, but tells Google to leave it out.');
        }
        $missing = [];
        foreach ($broken as $key => [$url, $status]) {
            $this->urls[$key] = $url;
            if (isset($inMap[$key]) || isset($this->ours[$key])) {
                $this->add('page_broken', $key, 'error', 'broken', "The page answers with error $status.");
            }
            foreach (array_keys($from[$key] ?? []) as $source) {
                $missing[$source][] = $url;
            }
        }
        foreach ($missing as $source => $paths) {
            $this->add('link_broken', $source, 'warning', 'links', count($paths).' '.str('link')->plural(count($paths)).' to pages that do not open: '.implode(', ', array_map(fn ($u) => parse_url($u, PHP_URL_PATH) ?: '/', array_slice($paths, 0, 5))).(count($paths) > 5 ? ' and more' : '').'.', ['links' => array_map(fn ($u) => ['from' => $u, 'to' => $this->closest($u)], array_slice($paths, 0, 20))]);
        }
        $long = [];
        foreach ($detours as $key => [$url, $last, $hops]) {
            foreach (array_keys($from[$key] ?? []) as $source) {
                $long[$source][] = ['from' => $url, 'to' => $last, 'hops' => $hops];
            }
        }
        foreach ($long as $source => $links) {
            $worst = max(array_column($links, 'hops'));
            $this->add('link_redirect', $source, $worst > 1 ? 'warning' : 'notice', 'detour', count($links).' '.str('link')->plural(count($links)).' to an old address that sends visitors on'.($worst > 1 ? ", $worst times in a row" : '').': '.implode(', ', array_map(fn ($l) => parse_url($l['from'], PHP_URL_PATH) ?: '/', array_slice($links, 0, 5))).'.', ['links' => array_slice($links, 0, 20)]);
        }
        foreach ($from as $key => $sources) {
            $this->in[$this->sentTo[$key] ?? $key] = array_diff_key(($this->in[$this->sentTo[$key] ?? $key] ?? []) + $sources, [($this->sentTo[$key] ?? $key) => true]);
        }
        if ($this->home) {
            if (isset($noMap)) {
                $this->add('sitemap', $this->home, 'notice', 'sitemap', 'No sitemap was found. Google finds new pages faster with one.');
            }
            if ($out = $robots->shutsOut()) {
                $this->add('robots', $this->home, 'notice', 'ai', 'robots.txt keeps the search of these AI assistants out: '.implode(', ', $out).'. They can hardly name you in their answers. Leave it if that is what you want.');
            }
        }

        return ! isset($left);
    }

    private function judge(): void
    {
        $visible = array_filter($this->facts, fn ($f, $key) => ! $f->noindex || isset($this->ours[$key]), ARRAY_FILTER_USE_BOTH);
        foreach ($visible as $key => $f) {
            $to = $f->canonical ? Crawler::full($f->canonical, $this->urls[$key]) : null;
            if ($to && SearchResults::key($to) !== $key && isset($this->facts[SearchResults::key($to)])) {
                $this->copies[$key] = true; // It says itself that another page is the real one, so it does not compete with it.
            }
        }
        $same = fn (string $what) => array_filter(array_count_values(array_filter(array_map(fn ($f) => mb_strtolower($f->$what), array_diff_key($visible, $this->copies)), 'strlen')), fn ($n) => $n > 1);
        $titles = $same('title');
        $descriptions = $same('description');

        foreach ($visible as $key => $f) {
            $now = ['title' => $f->title, 'description' => $f->description];
            if ($f->title === '') {
                $this->add('snippet', $key, 'error', 'title_missing', 'There is no title for search results.', $now);
            } elseif (mb_strlen($f->title) > self::TITLE_MAX) {
                $this->add('snippet', $key, 'notice', 'title_long', 'The title has '.mb_strlen($f->title).' characters, so Google cuts it off.', $now);
            }
            if (! isset($this->copies[$key]) && isset($titles[mb_strtolower($f->title)])) {
                $this->add('snippet', $key, 'warning', 'title_same', $titles[mb_strtolower($f->title)].' pages have this same title.', $now);
            }
            if ($f->description === '') {
                $this->add('snippet', $key, 'warning', 'description_missing', 'There is no description, so Google picks a piece of text.', $now);
            } elseif (mb_strlen($f->description) > self::DESCRIPTION_MAX) {
                $this->add('snippet', $key, 'notice', 'description_long', 'The description has '.mb_strlen($f->description).' characters, so Google cuts it off.', $now);
            }
            if (! isset($this->copies[$key]) && isset($descriptions[mb_strtolower($f->description)])) {
                $this->add('snippet', $key, 'warning', 'description_same', $descriptions[mb_strtolower($f->description)].' pages have this same description.', $now);
            }
            if ($f->h1 !== 1) {
                $this->add('h1', $key, $f->h1 ? 'notice' : 'warning', 'h1', $f->h1 ? "The page has {$f->h1} main headings." : 'The page has no main heading.');
            }
            if ($f->imagesWithoutAlt) {
                $this->add('images', $key, 'notice', 'alt', $f->imagesWithoutAlt.' '.str('image')->plural($f->imagesWithoutAlt).' without an alternative text.',
                    ['images' => array_values(array_filter(array_map(fn ($s) => Crawler::full($s, $this->urls[$key]), array_slice($f->bareImages, 0, 30))))]);
            }
            $to = $f->canonical ? Crawler::full($f->canonical, $this->urls[$key]) : null;
            $host = fn (string $u) => preg_replace('/^www\./', '', strtolower((string) parse_url($u, PHP_URL_HOST)));
            if ($to && $host($to) !== $host($this->urls[$key])) {
                $this->add('canonical', $key, 'error', 'canonical', 'It names a page on another website as the real one: '.$host($to).'. Google then leaves this page out.');
            } elseif ($to && SearchResults::key($to) !== $key && (isset($this->wanted[$key]) || ! isset($this->copies[$key]))) {
                // A copy nobody asks Google to list, such as a product inside a collection, is right to point elsewhere.
                $this->add('canonical', $key, 'warning', 'canonical', 'It names '.(parse_url($to, PHP_URL_PATH) ?: '/').' as the real page.');
            }
            // Contact and login pages are short for a reason; only pages made here are meant to answer a search.
            if ($f->words < self::THIN && isset($this->ours[$key])) {
                $this->add('text', $key, 'warning', 'thin', "Only {$f->words} words on the page.");
            }
        }
    }

    /** What only shows when all pages are seen together. */
    private function structure(bool $complete): void
    {
        $pages = array_filter($this->facts, fn ($f) => ! $f->noindex);
        foreach ($pages as $key => $f) {
            $url = $this->urls[$key];
            if (! $f->viewport) {
                $this->add('setup', $key, 'warning', 'viewport', 'The page is not set up for phones (no viewport), and Google judges the phone version.');
            }
            if ($f->nosnippet) {
                $this->add('robots', $key, 'warning', 'nosnippet', 'The page forbids Google to show any of its text (nosnippet or max-snippet:0). Google also leaves it out of its AI answers then.');
            }
            if ($f->lang === '') {
                $this->add('setup', $key, 'notice', 'lang', 'The page does not say which language it is in.');
            }
            if ($f->insecure && str_starts_with($url, 'https://')) {
                $this->add('setup', $key, 'warning', 'insecure', $f->insecure.' '.str('file')->plural($f->insecure).' loaded without encryption (http). Browsers block or warn about them.');
            }
            if (($ms = $this->ms[$key] ?? 0) > 2000) {
                $this->add('slow', $key, $ms > 4000 ? 'warning' : 'notice', 'slow', 'The server needed '.number_format($ms / 1000, 1).' seconds to answer when we looked.');
            }
        }
        $local = in_array(parse_url($this->urls[$this->home], PHP_URL_HOST), ['localhost', '127.0.0.1'], true);
        if (str_starts_with($this->urls[$this->home], 'http://') && ! $local) {
            $this->add('setup', $this->home, 'error', 'http', 'The website opens without encryption (http). Turn on a certificate and send all visitors to https.');
        }
        $about = array_diff($this->facts[$this->home]->schema, ['WebSite', 'WebPage', 'CollectionPage', 'BreadcrumbList', 'ListItem', 'SearchAction', 'ReadAction', 'EntryPoint', 'PropertyValueSpecification', 'ImageObject']);
        if (! $about) {
            $this->add('schema', $this->home, 'notice', 'company', 'The home page does not tell Google and AI assistants in their own format (schema.org) who the company is.');
        }
        $this->duplicates(array_diff_key($pages, $this->copies));

        if (! $complete) {
            array_push($this->unknown, 'orphan', 'deep'); // An unread page may hold the link.

            return;
        }
        $depth = $this->depths();
        foreach ($pages as $key => $f) {
            if ($key === $this->home || isset($this->copies[$key])) {
                continue;
            }
            if (empty($this->in[$key])) {
                $this->add('orphan', $key, 'warning', 'orphan', 'No other page links to it. Google hardly finds or values such a page.'.(isset($this->ours[$key]) ? ' Links between the pages made here can be switched on under SEO, Settings.' : ''), ['sources' => $this->sources($key)]);
            } elseif (($depth[$key] ?? 0) > 3) {
                $this->add('deep', $key, 'notice', 'deep', "It is {$depth[$key]} clicks away from the home page. Three or fewer is better.");
            }
        }
    }

    /** @return array<string, int> clicks from the home page */
    private function depths(): array
    {
        $out = [];
        foreach ($this->in as $to => $sources) {
            foreach ($sources as $source => $_) {
                $out[$source][] = $to;
            }
        }
        $depth = [$this->home => 0];
        for ($queue = [$this->home], $i = 0; $i < count($queue); $i++) {
            foreach ($out[$queue[$i]] ?? [] as $to) {
                if (! isset($depth[$to]) && isset($this->facts[$to])) {
                    $depth[$to] = $depth[$queue[$i]] + 1;
                    $queue[] = $to;
                }
            }
        }

        return $depth;
    }

    private function duplicates(array $pages): void
    {
        $sets = [];
        foreach ($pages as $key => $f) {
            $words = array_slice(preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($f->text), -1, PREG_SPLIT_NO_EMPTY), 0, 800);
            if (count($words) < 40) {
                continue;
            }
            $set = [];
            for ($i = 0; $i + 4 < count($words); $i++) {
                $set[crc32(implode(' ', array_slice($words, $i, 5)))] = true;
            }
            foreach ($sets as $other => $theirs) {
                $small = min(count($set), count($theirs));
                $partner = fn (string $a, string $b) => in_array($b, array_map([SearchResults::class, 'key'], $this->facts[$a]->alternates), true);
                if ($small / max(count($set), count($theirs)) < 0.6 || $partner($key, $other) || $partner($other, $key)) {
                    continue;
                }
                $both = count(array_intersect_key($set, $theirs));
                $same = $both / (count($set) + count($theirs) - $both);
                if ($same >= 0.65) {
                    $this->add('duplicate', $key, 'warning', 'duplicate', round($same * 100).'% of the text is the same as on '.(parse_url($this->urls[$other], PHP_URL_PATH) ?: '/').'.', ['other' => $this->urls[$other]]);
                    break;
                }
            }
            $sets[$key] = $set;
        }
    }

    /** Pages that already mention this one in their text, best phrase first. @return list<array{on: string, text: string}> */
    private function sources(string $key): array
    {
        $phrases = Phrases::of($this->facts[$key]->title);
        $found = [];
        foreach ($phrases ? $this->facts : [] as $k => $f) {
            if ($k !== $key && ! $f->noindex && ! isset($this->ours[$k]) && ! isset($this->in[$key][$k]) && ($text = Phrases::in($f->text, $phrases))) {
                $found[] = ['on' => $this->urls[$k], 'text' => $text];
            }
        }
        usort($found, fn ($a, $b) => mb_strlen($b['text']) <=> mb_strlen($a['text']));

        return array_slice($found, 0, 6);
    }

    /** The page that most likely took the place of a missing one. */
    private function closest(string $url): ?string
    {
        $name = fn ($u) => str_replace(['-', '_'], ' ', basename(rawurldecode(rtrim((string) parse_url($u, PHP_URL_PATH), '/'))));
        $best = [70.0, null];
        foreach ($this->facts as $key => $f) {
            similar_text(mb_strtolower($name($url)), mb_strtolower($name($this->urls[$key])), $percent);
            if ($percent > $best[0] && ! $f->noindex) {
                $best = [$percent, $this->urls[$key]];
            }
        }

        return $best[1];
    }

    /** 100 is a website without a finding. An error weighs most, and it counts how many pages are touched. */
    private function score(): int
    {
        $pages = max(1, count($this->facts));
        $worst = [];
        foreach (SeoIssue::whereNotIn('status', ['fixed', 'closed', 'ignored', 'watching'])->where('kind', '!=', 'audit')->get(['url', 'level']) as $i) {
            $key = SearchResults::key($i->url);
            $worst[$key] = max($worst[$key] ?? 0, ['notice' => 15, 'warning' => 50, 'error' => 100][$i->level] ?? 0);
        }

        return max(0, (int) round(100 - array_sum($worst) / $pages));
    }

    private function snapshot(): void
    {
        $depth = $this->depths();
        $out = [];
        foreach ($this->in as $sources) {
            foreach ($sources as $s => $_) {
                $out[$s] = ($out[$s] ?? 0) + 1;
            }
        }
        $workspace = app(CurrentWorkspace::class)->require()->id;
        $rows = [];
        foreach ($this->facts as $key => $f) {
            $rows[sha1($key)] = ['workspace_id' => $workspace, 'page_id' => ($this->ours[$key] ?? null)?->id, 'hash' => sha1($key), 'url' => mb_substr($this->urls[$key], 0, 500), 'title' => mb_substr($f->title, 0, 500), 'words' => $f->words,
                'links_in' => count($this->in[$key] ?? []), 'links_out' => $out[$key] ?? 0, 'depth' => $depth[$key] ?? null, 'ms' => $this->ms[$key] ?? 0, 'indexable' => ! $f->noindex, 'schema_types' => json_encode($f->schema), 'created_at' => now(), 'updated_at' => now()];
        }
        DB::transaction(function () use ($rows) {
            SeoPage::query()->delete();
            foreach (array_chunk($rows, 200) as $part) {
                SeoPage::insert($part);
            }
        });
    }

    /** What Search Console says about every page of the website. */
    private function google(): void
    {
        $terms = SearchRow::where('kind', 'term')->orderByDesc('impressions')->limit(5000)->get()->groupBy('hash');
        $rows = SearchRow::where('kind', 'page')->get();
        if ($rows->isEmpty()) {
            $this->unknown[] = 'cannibal';
        }
        $numbers = [];
        foreach ($rows as $r) {
            $numbers[SearchResults::key($r->url)] = ['position' => $r->position, 'clicks' => $r->clicks, 'impressions' => $r->impressions, 'before' => $r->prev_clicks, 'searches' => ($terms[$r->hash] ?? collect())->take(8)->pluck('term')->all()];
        }
        foreach ($this->ours as $key => $page) {
            if ($page->impressions !== null) {
                $numbers[$key] ??= ['position' => (float) $page->position, 'clicks' => $page->clicks, 'impressions' => $page->impressions, 'before' => null, 'searches' => array_column($page->queries ?? [], 'q')];
            }
        }
        $fell = $this->wholeSiteFell($rows);
        foreach ($this->ours as $key => $page) {
            if ($rows->isNotEmpty() && isset($this->facts[$key]) && ! ($numbers[$key]['impressions'] ?? 0) && ! $this->facts[$key]->noindex && $page->published_at?->lt(now()->subDays(self::WATCH_DAYS))) {
                $this->add('text', $key, 'notice', 'unseen', 'Google has not shown this page to anyone in the last 4 weeks. Give it more that only you can say, and link to it from other pages.', ['google' => [], 'searches' => []]);
            }
        }
        foreach ($numbers as $key => $n) {
            if (! $f = $this->facts[$key] ?? null) {
                continue;
            }
            $about = ['google' => array_intersect_key($n, ['position' => 1, 'clicks' => 1, 'impressions' => 1]), 'searches' => $n['searches']];
            if ($n['impressions'] >= 100 && $n['position'] <= 10 && $n['clicks'] / $n['impressions'] < 0.01) {
                $this->add('snippet', $key, 'warning', 'few_clicks', "Google showed it {$n['impressions']} times, {$n['clicks']} people opened it.", ['title' => $f->title, 'description' => $f->description] + $about);
            }
            if ($n['impressions'] >= 50 && $n['position'] > 10 && $n['position'] <= 20) {
                $this->add('text', $key, 'warning', 'page_two', 'On page 2 of Google, place '.round($n['position']).'.', $about);
            }
            if (! $fell && $n['before'] >= 20 && $n['clicks'] < $n['before'] * 0.7) {
                $this->add('text', $key, 'warning', 'decay', "Fewer visitors from Google: {$n['before']} before, {$n['clicks']} in the last 4 weeks.", $about);
            }
            $links = count($this->in[$key] ?? []);
            if (! in_array('orphan', $this->unknown, true) && $key !== $this->home && $links === 1 && $n['impressions'] >= 50 && $n['position'] > 3 && $n['position'] <= 20) {
                $this->add('orphan', $key, 'notice', 'few_links', 'In reach of the top (place '.round($n['position']).'), but only one page links to it.', ['sources' => $this->sources($key)]);
            }
        }
        $this->rivals($terms->flatten(1));
    }

    /** When most pages fall together, the cause is not in one page, and rewriting single pages would not help. */
    private function wholeSiteFell($rows): bool
    {
        [$before, $now] = [$rows->sum('prev_clicks'), $rows->sum('clicks')];
        $known = $rows->where('prev_clicks', '>=', 5);
        if ($before < 50 || $now > $before * 0.75 || $known->count() < 4 || $known->filter(fn ($r) => $r->clicks < $r->prev_clicks * 0.85)->count() < $known->count() * 0.7) {
            return false;
        }
        $this->add('site_fell', $this->home, 'warning', 'site_fell', "Most pages lost visitors at the same time: $before before, $now in the last 4 weeks. Single pages are not blamed for it.");

        return true;
    }

    /** Searches for which Google cannot decide between two pages. */
    private function rivals($terms): void
    {
        // For the company's own name Google shows several pages of it, and should.
        $brand = str_replace('-', '', preg_replace('/^www\.|\..*$/', '', (string) parse_url($this->urls[$this->home], PHP_URL_HOST)));
        foreach ($terms->groupBy('term') as $term => $rows) {
            if (strlen($brand) > 2 && str_contains(preg_replace('/[\s-]+/', '', (string) $term), $brand)) {
                continue;
            }
            $all = $rows->sum('impressions');
            $strong = $rows->filter(fn ($r) => $r->impressions >= $all * 0.25 && $r->position <= 30 && isset($this->facts[SearchResults::key($r->url)]))->sortBy('position')->values();
            if ($all >= 50 && $strong->count() > 1) {
                $key = SearchResults::key($strong[0]->url);
                $this->add('cannibal', $key, 'warning', 'cannibal', "\"$term\": Google shows this page (place ".round($strong[0]->position).') and '.(parse_url($strong[1]->url, PHP_URL_PATH) ?: '/').' (place '.round($strong[1]->position).').', ['other' => $strong[1]->url]);
            }
        }
    }

    /** @param-out list<string> $read  tools whose keywords arrived */
    private function tools(string $domain, ?array &$read): array
    {
        $read = $out = [];
        foreach (SeoConnection::all() as $c) {
            $name = SeoTool::NAMES[$c->tool];
            try {
                $tool = $c->client();
                $words = $tool->keywords($domain);
                $links = $tool->links($domain);
                $out[$c->tool] = $links + ['keywords' => count($words), 'top3' => count(array_filter($words, fn ($w) => $w['position'] <= 3))];
                $read[] = 'keywords';
                $this->keep($c->tool, $domain, true, $words);
                foreach (collect($words)->filter(fn ($w) => $w['position'] >= 4 && $w['volume'] > 0 && $w['url'] !== '')->groupBy(fn ($w) => SearchResults::key($w['url'])) as $key => $group) {
                    $this->urls[$key] ??= $group[0]['url'];
                    $top = $group->sortByDesc('volume')->take(5)->values();
                    $this->add('text', $key, 'notice', 'keywords', "$name: close to the top for ".$top->map(fn ($w) => "\"{$w['keyword']}\" (place {$w['position']}, {$w['volume']} searches a month)")->implode(', ').'.',
                        ['searches' => $top->pluck('keyword')->all(), 'place' => $top->min('position')]);
                }
                if ($c->with_audit) {
                    foreach ($tool->audit($domain) as $i) {
                        $this->found[sha1("audit|{$c->tool}|{$i['name']}")] = ['kind' => 'audit', 'url' => $i['urls'][0] ?? "https://$domain/", 'level' => in_array($i['level'], ['error', 'warning'], true) ? $i['level'] : 'notice', 'page_id' => null,
                            'problems' => [['code' => 'audit', 'text' => "$name: {$i['name']}, {$i['count']} times."]], 'details' => ['urls' => $i['urls']]];
                    }
                    $read[] = "audit-{$c->tool}";
                }
                foreach (app(CurrentWorkspace::class)->require()->seo['competitors'] ?? [] as $rival) {
                    $this->keep($c->tool, $rival, false, $tool->keywords($rival));
                }
                $c->update(['synced_at' => now(), 'last_error' => null]);
            } catch (SeoException $e) {
                $c->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);
            }
        }

        return $out;
    }

    /** @param  list<array{keyword: string, position: int, url: string, volume: int}>  $words */
    private function keep(string $tool, string $domain, bool $own, array $words): void
    {
        $about = ['workspace_id' => app(CurrentWorkspace::class)->require()->id, 'tool' => $tool, 'domain' => $domain, 'own' => $own];
        $old = ToolKeyword::where($about)->pluck('position', 'term');
        $rows = array_map(fn ($w) => $about + ['term' => mb_substr(mb_strtolower($w['keyword']), 0, 200), 'position' => $w['position'], 'prev_position' => $old[mb_strtolower($w['keyword'])] ?? null, 'volume' => $w['volume'], 'url' => mb_substr($w['url'], 0, 500)], $words);
        DB::transaction(function () use ($about, $rows) {
            ToolKeyword::where($about)->delete();
            ToolKeyword::insert($rows);
        });
    }

    private function add(string $kind, string $key, string $level, string $code, string $text, array $details = []): void
    {
        $id = sha1("$kind|$key");
        $rank = ['notice' => 0, 'warning' => 1, 'error' => 2];
        $f = $this->found[$id] ?? ['kind' => $kind, 'url' => mb_substr($this->urls[$key], 0, 500), 'level' => 'notice', 'page_id' => ($this->ours[$key] ?? null)?->id, 'problems' => [], 'details' => []];
        $f['level'] = $rank[$level] > $rank[$f['level']] ? $level : $f['level'];
        $f['problems'][] = ['code' => $code, 'text' => $text];
        $searches = array_values(array_unique(array_merge($f['details']['searches'] ?? [], $details['searches'] ?? [])));
        $f['details'] = $details + $f['details'];
        if ($searches) {
            $f['details']['searches'] = $searches;
        }
        $this->found[$id] = $f;
    }

    /** @param  list<string>  $toolsRead */
    private function save(array $toolsRead): void
    {
        $known = SeoIssue::all()->keyBy('fingerprint');
        foreach ($this->found as $id => $f) {
            $row = $known[$id] ?? new SeoIssue(['fingerprint' => $id]);
            if (in_array($row->status, SeoIssue::BUSY, true) || $row->status === 'ignored') {
                continue;
            }
            if ($row->status === 'watching') {
                $row->result = ['now' => $f['details']['google'] ?? null, 'place_now' => $f['details']['place'] ?? null] + ($row->result ?? []);
                $onlyRanking = ! array_diff(array_column($f['problems'], 'code'), Kinds::RANKING);
                if ($onlyRanking && $row->approved_at?->gt(now()->subDays(self::WATCH_DAYS))) {
                    $row->save();

                    continue;
                }
            }
            if (in_array($row->status, ['fixed', 'closed', 'watching'], true)) {
                $row->fill(['status' => 'open', 'proposal' => null, 'result' => null, 'verified_at' => null, 'approved_at' => null, 'approved_by' => null]); // It is back.
            }
            $row->fill($f)->save();
        }

        // What was looked at again and not found is solved.
        foreach ($known as $id => $row) {
            if (isset($this->found[$id]) || ! in_array($row->status, ['open', 'proposed', 'watching'], true)) {
                continue;
            }
            if (in_array($row->kind, $this->unknown, true)) {
                continue;
            }
            $codes = array_column($row->problems, 'code');
            $ranking = (bool) array_intersect($codes, Kinds::RANKING);
            $fromTool = in_array('keywords', $codes, true);
            $looked = $row->kind === 'audit' ? (bool) preg_grep('/^audit-/', $toolsRead) : isset($this->judged[SearchResults::key($row->url)]) || ($fromTool && ! array_diff($codes, ['keywords']));
            // The whole website was read and no page or sitemap names this address any more.
            if (! $looked && $this->whole && $row->kind !== 'audit' && ! $fromTool && $row->status !== 'watching' && ! isset($this->opened[SearchResults::key($row->url)])) {
                $row->fill(['status' => 'closed', 'error' => null])->save();

                continue;
            }
            if (! $looked || ($fromTool && ! in_array('keywords', $toolsRead, true))) {
                continue;
            }
            // A ranking can also end by falling away, so only our own changes count as solved there.
            $row->fill(['status' => $row->kind === 'audit' || ($ranking && $row->status !== 'watching') ? 'closed' : 'fixed', 'verified_at' => now(), 'error' => null])->save();
        }
    }
}
