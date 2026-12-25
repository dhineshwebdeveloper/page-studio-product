<?php

namespace App\Seo;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Ahrefs API version 3. */
class Ahrefs extends SeoTool
{
    private const AUDIT_ISSUES = 10; // reading the addresses of one issue costs 50 units

    public function check(): void
    {
        $this->get($this->http(), $this->url('/subscription-info/limits-and-usage'));
    }

    public function links(string $domain): array
    {
        $about = ['target' => $domain, 'date' => now()->toDateString()];
        $rating = $this->get($this->http(), $this->url('/site-explorer/domain-rating'), $about)['domain_rating'] ?? [];
        $links = $this->get($this->http(), $this->url('/site-explorer/backlinks-stats'), $about + ['mode' => 'subdomains'])['metrics'] ?? [];

        return ['authority' => isset($rating['domain_rating']) ? (int) round($rating['domain_rating']) : null, 'links' => $links['live'] ?? null, 'domains' => $links['live_refdomains'] ?? null];
    }

    public function keywords(string $domain): array
    {
        $rows = $this->get($this->http(), $this->url('/site-explorer/organic-keywords'), [
            'target' => $domain, 'mode' => 'subdomains', 'date' => now()->toDateString(), 'country' => $this->connection->country,
            'select' => 'keyword,best_position,best_position_url,volume,sum_traffic', 'order_by' => 'sum_traffic:desc', 'limit' => self::KEYWORDS,
        ])['keywords'] ?? [];
        $rows = array_filter($rows, fn ($r) => ($r['best_position'] ?? 99) <= 20);

        return array_values(array_map(fn ($r) => ['keyword' => (string) $r['keyword'], 'position' => (int) $r['best_position'], 'url' => (string) ($r['best_position_url'] ?? ''), 'volume' => (int) ($r['volume'] ?? 0)], $rows));
    }

    public function linking(string $domain, int $limit, int $most): array
    {
        $rows = $this->get($this->http(), $this->url('/site-explorer/refdomains'), [
            'target' => $domain, 'mode' => 'subdomains', 'history' => 'live', 'select' => 'domain,domain_rating,is_spam', 'order_by' => 'domain_rating:desc', 'limit' => $limit,
            'where' => json_encode(['and' => [['field' => 'domain_rating', 'is' => ['lte', $most]], ['field' => 'is_spam', 'is' => ['eq', false]]]]),
        ])['refdomains'] ?? [];

        return ['rows' => self::linkRows($rows, 'domain_rating'), 'full' => count($rows) >= $limit];
    }

    public function audit(string $domain): array
    {
        $projects = $this->get($this->http(), $this->url('/site-audit/projects'))['healthscores'] ?? [];
        $mine = collect($projects)->first(fn ($p) => preg_replace('#^(https?://)?(www\.)?|/.*$#', '', strtolower($p['target_url'] ?? '')) === $domain && ($p['status'] ?? '') === 'Completed');
        if (! $mine) {
            throw new SeoException("Ahrefs has no finished site audit for $domain. Run one there first.");
        }
        $id = (int) $mine['project_id'];
        $rank = ['Error' => 0, 'Warning' => 1, 'Notice' => 2];
        $issues = collect($this->get($this->http(), $this->url('/site-audit/issues'), ['project_id' => $id])['issues'] ?? [])
            ->filter(fn ($i) => ($i['crawled'] ?? 0) > 0)->sortBy(fn ($i) => [$rank[$i['importance'] ?? 'Notice'] ?? 2, -$i['crawled']])->take(self::AUDIT_ISSUES);

        return $issues->map(fn ($i) => [
            'name' => (string) $i['name'], 'level' => strtolower($i['importance'] ?? 'notice'), 'count' => (int) $i['crawled'],
            'urls' => array_column($this->get($this->http(), $this->url('/site-audit/page-explorer'), ['project_id' => $id, 'issue_id' => $i['issue_id'], 'select' => 'url', 'limit' => 10])['pages'] ?? [], 'url'),
        ])->values()->all();
    }

    private function url(string $path): string
    {
        return config('studio.ahrefs_base').$path;
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->connection->api_key);
    }
}
