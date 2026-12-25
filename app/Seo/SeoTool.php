<?php

namespace App\Seo;

use App\Models\SeoConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** A paid SEO service, used with the company's own key. To add one: write its class and list it in ALL. */
abstract class SeoTool
{
    /** Keywords per report. Each one costs the company units of its own account. */
    protected const KEYWORDS = 100;

    /** @var array<string, class-string<self>> */
    public const ALL = ['semrush' => Semrush::class, 'ahrefs' => Ahrefs::class];

    public const NAMES = ['semrush' => 'Semrush', 'ahrefs' => 'Ahrefs'];

    final public function __construct(protected SeoConnection $connection) {}

    public static function for(SeoConnection $c): self
    {
        $class = self::ALL[$c->tool] ?? throw new \InvalidArgumentException("Unknown SEO tool {$c->tool}.");

        return new $class($c);
    }

    /** Prove that the key works, without using units. */
    abstract public function check(): void;

    /** @return array{authority: ?int, links: ?int, domains: ?int} */
    abstract public function links(string $domain): array;

    /** Searches for which the website is in the first 20 places. @return list<array{keyword: string, position: int, url: string, volume: int}> */
    abstract public function keywords(string $domain): array;

    /** Problems of the tool's own site audit. @return list<array{name: string, level: string, count: int, urls: list<string>}> */
    abstract public function audit(string $domain): array;

    /** Live websites that link to a domain, strongest first, spam left out. $most: up to this authority. @return array{rows: list<array{domain: string, authority: int}>, full: bool} full: there may be more */
    abstract public function linking(string $domain, int $limit, int $most): array;

    protected static function linkRows(array $rows, string $authority): array
    {
        return array_values(array_filter(array_map(fn ($r) => ['domain' => mb_substr(self::domain((string) ($r['domain'] ?? '')), 0, 200), 'authority' => (int) round((float) ($r[$authority] ?? 0))], $rows), fn ($r) => $r['domain'] !== ''));
    }

    /** "https://www.Example.com/x" -> "example.com" */
    public static function domain(string $url): string
    {
        return preg_replace('#^(https?://)?(www\.)?|[/:].*$#', '', strtolower(trim($url)));
    }

    protected function name(): string
    {
        return self::NAMES[$this->connection->tool];
    }

    protected function get(PendingRequest $http, string $url, array $query = []): array
    {
        try {
            $r = $http->acceptJson()->connectTimeout(15)->timeout(60)->withOptions(['allow_redirects' => false])->get($url, $query);
        } catch (ConnectionException) {
            throw new SeoException("{$this->name()} could not be reached.", true);
        }
        if ($r->successful() && is_array($r->json())) {
            return $r->json();
        }
        $said = mb_substr($this->said($r), 0, 250);
        throw new SeoException(match (true) {
            $r->status() === 401 => "{$this->name()} refused the key.",
            $r->status() === 403 || $r->status() === 402 => "Your {$this->name()} plan does not allow this, or its API units are used up.".($said ? " It says: $said" : ''),
            $r->status() === 429 => "{$this->name()} is limiting how fast this key may read.",
            default => "{$this->name()} answered with error {$r->status()}".($said ? ": $said" : '.'),
        }, $r->status() === 429 || $r->serverError());
    }

    private function said(Response $r): string
    {
        $e = $r->json('error') ?? $r->json();

        return match (true) {
            is_string($e) => $e,
            is_array($e) && is_string($e['message'] ?? null) => $e['message'],
            is_array($e) => implode(' ', array_filter($e, 'is_string')),
            default => '',
        };
    }
}
