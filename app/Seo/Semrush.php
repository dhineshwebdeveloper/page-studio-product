<?php

namespace App\Seo;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Semrush API version 4. */
class Semrush extends SeoTool
{
    public function check(): void
    {
        $this->get($this->http(), $this->url('/domain-analytics/v1/meta/countries'), ['device_type' => 'DESKTOP']);
    }

    public function links(string $domain): array
    {
        $d = $this->get($this->http(), $this->url('/backlinks/v1/overview'), ['url' => $domain, 'scope' => 'ROOT_DOMAIN', 'fields' => 'score,backlinks_count,domains_count'])['data'] ?? [];

        return ['authority' => $d['score'] ?? null, 'links' => $d['backlinks_count'] ?? null, 'domains' => $d['domains_count'] ?? null];
    }

    public function keywords(string $domain): array
    {
        $rows = $this->get($this->http(), $this->url('/domain-analytics/v1/organic-search/keywords/monthly'), [
            'url' => $domain, 'scope' => 'ROOT_DOMAIN', 'country' => $this->connection->country, 'device_type' => 'DESKTOP', 'position_type' => 'ORGANIC',
            'fields' => 'keyword,position,url,volume', 'filter' => 'position < 21', 'order_by' => 'traffic', 'direction' => 'DESC', 'limit' => self::KEYWORDS,
        ])['data'] ?? [];

        return array_values(array_map(fn ($r) => ['keyword' => (string) ($r['keyword'] ?? ''), 'position' => (int) ($r['position'] ?? 0), 'url' => (string) ($r['url'] ?? ''), 'volume' => (int) ($r['volume'] ?? 0)], $rows));
    }

    public function linking(string $domain, int $limit, int $most): array
    {
        $rows = $this->get($this->http(), $this->url('/backlinks/v1/ref-domains'), [
            'url' => $domain, 'scope' => 'ROOT_DOMAIN', 'fields' => 'domain,domain_score,is_lost', 'filter' => 'domain_score < '.($most + 1), 'order_by' => 'domain_score', 'direction' => 'DESC', 'limit' => $limit,
        ])['data'] ?? [];

        return ['rows' => self::linkRows(array_filter($rows, fn ($r) => empty($r['is_lost'])), 'domain_score'), 'full' => count($rows) >= $limit];
    }

    public function audit(string $domain): array
    {
        $campaigns = $this->get($this->http(), $this->url('/site-audit/v1/campaigns'), ['limit' => 100])['data'] ?? [];
        $mine = collect($campaigns)->first(fn ($c) => preg_replace('#^(https?://)?(www\.)?|/.*$#', '', strtolower($c['domain'] ?? '')) === $domain && ! empty($c['last_success_audit_report_id']));
        if (! $mine) {
            throw new SeoException("Semrush has no finished site audit for $domain. Run one there first.");
        }
        $issues = $this->get($this->http(), $this->url('/site-audit/v1/campaigns/'.(int) $mine['campaign_id'].'/issues'))['data'] ?? [];

        return array_values(array_map(fn ($i) => [
            'name' => ucfirst(strtolower(str_replace('_', ' ', (string) ($i['issue_type'] ?? '')))),
            'level' => strtolower((string) ($i['severity'] ?? 'notice')),
            'count' => (int) ($i['total_issues_count'] ?? 0),
            'urls' => array_slice(array_values(array_unique(array_filter(array_column($i['issues_preview'] ?? [], 'source_url'), 'is_string'))), 0, 10),
        ], array_filter($issues, fn ($i) => ($i['total_issues_count'] ?? 0) > 0)));
    }

    private function url(string $path): string
    {
        return config('studio.semrush_base').$path;
    }

    private function http(): PendingRequest
    {
        return Http::withHeaders(['Authorization' => 'Apikey '.$this->connection->api_key]);
    }
}
