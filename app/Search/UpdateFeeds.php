<?php

namespace App\Search;

use App\Models\SearchUpdate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** Reads the official news of Google and Bing. */
class UpdateFeeds
{
    private const STATUS = 'https://status.search.google.com/';

    private const RANKING = 'rGHU1u87FJnkP6W2GwMi'; // the "Ranking" service on Google's status page

    private const BLOGS = ['google' => 'https://developers.google.com/search/blog/feed.xml', 'bing' => 'https://blogs.bing.com/webmaster/feed'];

    /** Each source on its own, so that one that is down does not hold up the others. */
    public static function fetch(): void
    {
        $since = now()->subYear();
        foreach (self::read(self::STATUS.'incidents.json')?->json() ?? [] as $i) {
            if (($i['service_key'] ?? '') === self::RANKING && ($begin = self::date($i['begin'] ?? null))?->gt($since)) {
                $text = $i['most_recent_update']['text'] ?? '';
                self::keep('ranking', (string) $i['id'], (string) ($i['external_desc'] ?? ''), self::STATUS.ltrim((string) ($i['uri'] ?? ''), '/'), is_string($text) ? $text : '', $begin, self::date($i['end'] ?? null));
            }
        }
        foreach (self::BLOGS as $source => $address) {
            $before = libxml_use_internal_errors(true);
            $xml = simplexml_load_string((string) self::read($address)?->body(), options: LIBXML_NONET | LIBXML_NOCDATA);
            libxml_clear_errors();
            libxml_use_internal_errors($before);
            foreach ($xml ? $xml->channel->item : [] as $item) {
                if (($day = self::date((string) $item->pubDate))?->gt($since)) {
                    self::keep($source, (string) $item->link, (string) $item->title, (string) $item->link, (string) $item->description, $day);
                }
            }
        }
        SearchUpdate::where('begins_at', '<', $since)->delete();
    }

    private static function keep(string $source, string $id, string $title, string $url, string $text, Carbon $begins, ?Carbon $ends = null): void
    {
        $line = fn (string $s, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5))), 0, $max);
        if (($title = $line($title, 300)) !== '' && str_starts_with($url, 'https://') && strlen($url) <= 500) {
            SearchUpdate::updateOrCreate(['key' => sha1("$source $id")], ['source' => $source, 'title' => $title, 'url' => $url, 'text' => $line($text, 800), 'begins_at' => $begins, 'ends_at' => $ends]);
        }
    }

    private static function date(mixed $v): ?Carbon
    {
        return is_string($v) && $v !== '' && strtotime($v) ? Carbon::parse($v)->utc() : null;
    }

    private static function read(string $url)
    {
        try {
            $r = Http::timeout(30)->get($url);
        } catch (ConnectionException) {
            return null;
        }

        return $r->successful() ? $r : null;
    }
}
