<?php

namespace App\Search;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** The Google calls we need. Addresses are fixed here; nothing in a pasted key file can change them. */
class Google
{
    private const TOKEN = 'https://oauth2.googleapis.com/token';

    private const SEARCH = 'https://www.googleapis.com/webmasters/v3/sites';

    private const SPEED = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    private const SHEETS = 'https://sheets.googleapis.com/v4/spreadsheets';

    /** Sign in as a service account. Lasts an hour. */
    public static function token(string $email, string $privateKey, string $scope = 'https://www.googleapis.com/auth/webmasters.readonly'): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $now = now()->getTimestamp();
        $jwt = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
            'iss' => $email, 'scope' => $scope, 'aud' => self::TOKEN, 'iat' => $now, 'exp' => $now + 3600,
        ]));
        if (! @openssl_sign($jwt, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new GoogleException('The private key in this file is damaged. Download a new key file.');
        }
        $r = self::send(fn () => Http::timeout(30)->asForm()->post(self::TOKEN, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt.'.'.$b64($signature),
        ]));

        return (string) $r->json('access_token');
    }

    /** @return list<string> the properties this account may read */
    public static function properties(string $token): array
    {
        $all = self::send(fn () => Http::timeout(30)->withToken($token)->get(self::SEARCH))->json('siteEntry') ?? [];

        return collect($all)->where('permissionLevel', '!=', 'siteUnverifiedUser')->pluck('siteUrl')->filter()->sort()->values()->all();
    }

    /**
     * Search results of 28 full days, best rows first. $back: that many days earlier. $days: another length.
     *
     * $scope "generativeAi": only what Google showed in its AI answers. It has no place and no searches.
     *
     * @param  list<string>  $dimensions
     * @return list<array{keys: list<string>, clicks: int|float, impressions: int|float, position: float}>
     */
    public static function results(string $token, string $property, array $dimensions, int $back = 0, int $days = 28, string $scope = ''): array
    {
        $rows = [];
        for ($start = 0; $start < 100000; $start += 25000) { // enough for our largest companies, and it ends
            $part = self::send(fn () => Http::timeout(60)->withToken($token)->post(self::SEARCH.'/'.rawurlencode($property).'/searchAnalytics/query', array_filter(['scope' => $scope]) + [
                'startDate' => now('America/Los_Angeles')->subDays($back + $days + 2)->format('Y-m-d'),
                'endDate' => now('America/Los_Angeles')->subDays($back + 3)->format('Y-m-d'),
                'dimensions' => $dimensions, 'rowLimit' => 25000, 'startRow' => $start,
            ]))->json('rows') ?? [];
            array_push($rows, ...$part);
            if (count($part) < 25000) {
                break;
            }
        }

        return $rows;
    }

    /** One tab of a private sheet that was shared with the service account. @return list<list<string>> */
    public static function sheet(string $token, string $id, ?string $gid): array
    {
        $base = self::SHEETS.'/'.rawurlencode($id);
        $tabs = collect(self::send(fn () => Http::timeout(30)->withToken($token)->get($base, ['fields' => 'sheets.properties(sheetId,title)']))->json('sheets'))->pluck('properties');
        $tab = $gid === null ? $tabs->first() : $tabs->first(fn ($t) => (string) ($t['sheetId'] ?? 0) === $gid);
        if (! $tab) {
            throw new GoogleException('This tab is no longer in the sheet.');
        }
        $range = "'".str_replace("'", "''", $tab['title'])."'";

        return self::send(fn () => Http::timeout(60)->withToken($token)->get($base.'/values/'.rawurlencode($range)))->json('values') ?? [];
    }

    /** @return array{score: int, lcp: ?string, cls: ?string, tbt: ?string} how fast the page is on a phone */
    public static function speed(string $key, string $url): array
    {
        $r = self::send(fn () => Http::timeout(90)->get(self::SPEED, ['url' => $url, 'key' => $key, 'strategy' => 'mobile', 'category' => 'performance']));
        $score = $r->json('lighthouseResult.categories.performance.score');
        if (! is_numeric($score)) {
            throw new GoogleException('Google could not measure this page.');
        }
        $audits = $r->json('lighthouseResult.audits') ?? [];
        $show = fn ($id) => isset($audits[$id]['displayValue']) ? str_replace("\u{a0}", ' ', (string) $audits[$id]['displayValue']) : null;

        return ['score' => (int) round($score * 100), 'lcp' => $show('largest-contentful-paint'), 'cls' => $show('cumulative-layout-shift'), 'tbt' => $show('total-blocking-time')];
    }

    /** Refuse a wrong PageSpeed key without waiting for a measurement: a key is checked before the address is. */
    public static function checkSpeedKey(string $key): void
    {
        try {
            self::send(fn () => Http::timeout(30)->get(self::SPEED, ['url' => 'not-an-address', 'key' => $key]));
        } catch (GoogleException $e) {
            if ($e instanceof RefusedKey || $e->retryable || str_contains($e->getMessage(), 'has not been used') || str_contains($e->getMessage(), 'blocked')) {
                throw $e;
            }
        }
    }

    /** @param  callable(): Response  $call */
    public static function send(callable $call): Response
    {
        try {
            $r = $call();
        } catch (ConnectionException) {
            throw new GoogleException('Google could not be reached.', true);
        }
        if ($r->successful()) {
            return $r;
        }
        $error = $r->json('error');
        $detail = mb_substr((string) (is_array($error) ? ($error['message'] ?? '') : $r->json('error_description')), 0, 300);
        if (str_contains($detail, 'API key not valid') || $error === 'invalid_grant' || $error === 'invalid_client') {
            throw new RefusedKey('Google refused this key.'.($error === 'invalid_grant' ? " $detail" : ''));
        }
        if ($r->status() === 429) {
            throw new GoogleException('The Google quota for today is used up, or too many calls were made at once.', true);
        }
        throw new GoogleException('Google answered: '.($detail ?: "error {$r->status()}"), $r->serverError());
    }
}
