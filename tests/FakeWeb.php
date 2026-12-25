<?php

use App\Models\AiConnection;
use App\Models\SeoIssue;
use App\Models\SeoReport;
use App\Publishing\HtmlEdits;
use App\Seo\PageFacts;
use App\Seo\SeoWork;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** A small website, an AI and SEO tools that answer from memory. */
class FakeWeb
{
    /** @var array<string, string|int|array> path => html, error status, or [redirect status, target] */
    public static array $pages = [];

    /** @var list<array> what the AI answers, in order */
    public static array $ai = [];

    public static array $tools = [];

    public static array $calls = [];

    public static function start(): void
    {
        self::$pages = self::$ai = self::$tools = self::$calls = [];
        Http::fake(function (Request $r) {
            self::$calls[] = $r;
            $url = $r->url();
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
            if (str_contains($url, 'api.openai.com')) {
                return Http::response(['choices' => [['message' => ['content' => json_encode(array_shift(self::$ai) ?? ['summary' => 'Fine.'])], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1],
                    'output' => []]);
            }
            foreach (self::$tools as $part => $answer) {
                if (str_contains($url, $part)) {
                    return Http::response(...$answer);
                }
            }
            if (str_ends_with($path, '/page-studio/v1/snippet')) {
                $at = parse_url($r['url'], PHP_URL_PATH);
                if ($at === '/author/x/') {
                    return Http::response(['code' => 'psc_no_post', 'message' => 'This address is not a single page or post.'], 422);
                }
                if ($r['check'] ?? false) {
                    return Http::response(['post_id' => 3]);
                }
                $f = PageFacts::read(self::$pages[$at]);
                self::$pages[$at] = self::html($r['title'], $r['description'], $f->text);

                return Http::response(['post_id' => 3, 'before' => ['title' => '', 'description' => '']]);
            }
            if (str_ends_with($path, '/page-studio/v1/links')) {
                $at = parse_url($r['url'], PHP_URL_PATH);
                $done = [];
                foreach ($r['edits'] as $i => $e) {
                    $old = self::$pages[$at];
                    $new = isset($e['from']) ? str_replace("href=\"{$e['from']}\"", 'href="'.$e['to'].'"', $old) : preg_replace('/(?<=[ >])'.preg_quote($e['text'], '/').'/', "<a href=\"{$e['to']}\">{$e['text']}</a>", $old, 1);
                    if ($new !== $old) {
                        $done[] = $i;
                        self::$pages[$at] = $r['check'] ? $old : $new;
                    }
                }

                return Http::response(['post_id' => 3, 'done' => $done]);
            }
            if (str_ends_with($path, '/page-studio/v1/images')) {
                $at = parse_url($r['url'], PHP_URL_PATH);
                [$new, $done] = ($r['undo'] ?? false) ? [HtmlEdits::withoutAlts(self::$pages[$at], $r['images']), []] : HtmlEdits::alts(self::$pages[$at], $r['images']);
                self::$pages[$at] = ($r['check'] ?? false) ? self::$pages[$at] : $new;

                return Http::response(['done' => $done]);
            }
            if (str_ends_with($path, '/page-studio/v1/company')) {
                if (! $r['check']) {
                    self::$pages['/'] = str_replace('</head>', '<script type="application/ld+json">'.json_encode($r['schema']).'</script></head>', self::$pages['/']);
                }

                return Http::response(['ok' => true]);
            }
            if (str_ends_with($path, '/page-studio/v1/pages')) {
                self::$pages[$r['path']] = "<html><head><title>{$r['meta_title']} | Site</title><meta name=\"description\" content=\"".e($r['meta_description'])."\"></head><body><main><h1>{$r['title']}</h1>{$r['html']}</main></body></html>";

                return Http::response(['post_id' => 7, 'url' => 'https://example.com'.$r['path']]);
            }
            $page = self::$pages[$path.'?'.parse_url($url, PHP_URL_QUERY)] ?? self::$pages[$path] ?? 404;
            if (is_array($page)) {
                return Http::response('', $page[0], ['Location' => $page[1]]);
            }

            return is_int($page) ? Http::response('', $page) : Http::response($page, 200, ['Content-Type' => 'text/html']);
        });
    }

    public static function html(string $title, string $description, string $text = '', string $more = ''): string
    {
        return "<!doctype html><html lang='en'><head><meta name='viewport' content='width=device-width'><title>$title</title>".($description ? '<meta name="Description" content="'.e($description).'">' : '')."</head><body><nav><a href='/'>Home</a></nav><main><h1>$title</h1><p>$text</p>$more</main></body></html>";
    }
}

const LONG_TEXT = 'We repair boilers in Leeds and York on weekdays from 8 to 18. A visit takes about one hour and you get the price before we start. We carry common parts in the van.';

function ai(): void
{
    AiConnection::create(['provider' => 'openai', 'api_key' => 'sk-x', 'model' => 'gpt', 'models' => ['gpt'], 'is_default' => true]);
}

function runReport(): SeoReport
{
    SeoWork::start();

    return SeoReport::latest('id')->first();
}

function issue(string $kind, string $path): ?SeoIssue
{
    return SeoIssue::where('kind', $kind)->where('url', "https://example.com$path")->first();
}
