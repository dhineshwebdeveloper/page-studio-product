<?php

namespace App\Publishing;

use App\Models\Page;
use Illuminate\Support\Facades\Http;

/** Publishes as pages of a Shopify store, signed in as an app the store made for itself. */
class Shopify extends Publisher implements EditsPages
{
    private const VERSION = '2026-10';

    private ?string $token = null;

    /** The store's own address at Shopify, or null when it is not one. */
    public static function store(string $typed): ?string
    {
        $host = strtolower(preg_replace('#^https?://|/.*$#', '', trim($typed)));
        $host = str_contains($host, '.') ? $host : "$host.myshopify.com";

        return preg_match('/^[a-z0-9][a-z0-9-]{0,60}\.myshopify\.com$/', $host) ? "https://$host" : null;
    }

    public function check(): void
    {
        $d = $this->ask('{ shop { name primaryDomain { url } } currentAppInstallation { accessScopes { handle } } }');
        $may = array_column($d['currentAppInstallation']['accessScopes'] ?? [], 'handle');
        if (! array_intersect(['write_content', 'write_online_store_pages'], $may)) {
            throw new PublishException('This app may not change pages. Give it the scope write_online_store_pages, then install it again.');
        }
        $this->site->fill(['name' => mb_substr($d['shop']['name'], 0, 120), 'settings' => ['domain' => rtrim($d['shop']['primaryDomain']['url'], '/')]]);
    }

    public function publish(Page $page, array $content): array
    {
        $handle = str_replace('/', '-', trim($page->url_path, '/'));
        $text = fn (string $space, string $key, string $value) => ['namespace' => $space, 'key' => $key, 'type' => 'single_line_text_field', 'value' => $value];
        $input = [
            'title' => $page->title, 'handle' => $handle, 'isPublished' => true,
            'body' => PageHtml::body($page, $content, $page->workspace->name),
            'metafields' => [$text('global', 'title_tag', $content['meta_title']), $text('global', 'description_tag', $content['meta_description']), $text('page_studio', 'page_id', $page->public_id)],
        ];

        // Look first: an earlier try may have worked without us hearing of it, or someone else has this address.
        $mine = $this->mine($page);
        $there = $this->ask('query($q: String!) { pages(first: 10, query: $q) { nodes { id handle } } }', ['q' => "handle:$handle"])['pages']['nodes'];
        foreach ($there as $other) {
            if ($other['handle'] === $handle && $other['id'] !== $mine) {
                if ($mine || $this->ownerOf($other['id']) !== $page->public_id) {
                    throw new PublishException("The store already has another page at /pages/$handle. It was not changed.");
                }
                $mine = $other['id'];
            }
        }
        $plain = $input['body'];
        $input['body'] .= "\n".PageHtml::schemaTag($page, $content);
        $done = $mine
            ? $this->ask('mutation($id: ID!, $page: PageUpdateInput!) { r: pageUpdate(id: $id, page: $page) { page { id handle body } userErrors { message } } }', ['id' => $mine, 'page' => $input])
            : $this->ask('mutation($page: PageCreateInput!) { r: pageCreate(page: $page) { page { id handle body } userErrors { message } } }', ['page' => $input]);
        // Should the store take the script tag away, its content would stand in the page as text. Then the page goes without it.
        $kept = (string) ($done['r']['page']['body'] ?? '');
        if (str_contains($kept, 'schema.org') && ! str_contains($kept, 'application/ld+json')) {
            $this->ask('mutation($id: ID!, $page: PageUpdateInput!) { r: pageUpdate(id: $id, page: $page) { page { id } userErrors { message } } }', ['id' => $done['r']['page']['id'], 'page' => ['body' => $plain]]);
        }

        return ['id' => $done['r']['page']['id'], 'url' => $this->site->settings['domain'].'/pages/'.$done['r']['page']['handle']];
    }

    // ---------- pages that were not made here

    /** What an address shows. Translated addresses (/fr/…) and the home page are kept elsewhere at Shopify. @return ?array{0: string, 1: string, 2?: string} kind, handle, blog */
    private static function target(string $url): ?array
    {
        $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));

        return match (true) {
            (bool) preg_match('#^/(?:collections/[^/]+/)?products/([^/]+)/?$#', $path, $m) => ['product', $m[1]],
            (bool) preg_match('#^/collections/([^/]+)/?$#', $path, $m) && $m[1] !== 'all' => ['collection', $m[1]],
            (bool) preg_match('#^/pages/([^/]+)/?$#', $path, $m) => ['page', $m[1]],
            (bool) preg_match('#^/blogs/([^/]+)/([^/]+)/?$#', $path, $m) => ['article', $m[2], $m[1]],
            default => null,
        };
    }

    public function supports(string $what, string $url): bool
    {
        return self::target($url) !== null;
    }

    /** @return array{kind: string, id: string, html: string, title: array, description: array} title and description: value, and the type Shopify keeps it as */
    private function find(string $url): array
    {
        [$kind, $handle, $blog] = (self::target($url) ?? throw new PublishException('Shopify lets apps change products, collections, pages and blog posts only. Change this one in the store itself.')) + [2 => null];
        $meta = 'title: metafield(namespace: "global", key: "title_tag") { value type } description: metafield(namespace: "global", key: "description_tag") { value type }';
        if ($kind === 'product' || $kind === 'collection') {
            $type = ucfirst($kind);
            $it = $this->ask("query(\$by: {$type}IdentifierInput!) { it: {$kind}ByIdentifier(identifier: \$by) { id descriptionHtml seo { title description } } }", ['by' => ['handle' => $handle]])['it'] ?? null;
            $found = $it ? ['id' => $it['id'], 'html' => (string) $it['descriptionHtml'], 'title' => ['value' => (string) ($it['seo']['title'] ?? '')], 'description' => ['value' => (string) ($it['seo']['description'] ?? '')]] : null;
        } else {
            $q = ['q' => 'handle:"'.addcslashes($handle, '"\\').'"'];
            $all = $kind === 'page'
                ? $this->ask("query(\$q: String!) { all: pages(first: 10, query: \$q) { nodes { id handle body $meta } } }", $q)['all']['nodes']
                : $this->ask("query(\$q: String!) { all: articles(first: 25, query: \$q) { nodes { id handle body blog { handle } $meta } } }", $q)['all']['nodes'];
            $it = collect($all)->first(fn ($n) => $n['handle'] === $handle && ($blog === null || ($n['blog']['handle'] ?? '') === $blog));
            $found = $it ? ['id' => $it['id'], 'html' => (string) $it['body'], 'title' => $it['title'] ?? ['value' => ''], 'description' => $it['description'] ?? ['value' => '']] : null;
        }

        return ['kind' => $kind] + ($found ?? throw new PublishException('Shopify did not find what stands at this address.'));
    }

    /** @param  array<string, mixed>  $input */
    private function change(string $kind, string $id, array $input): array
    {
        [$type, $html] = ['product' => ['Product', 'descriptionHtml'], 'collection' => ['Collection', 'descriptionHtml'], 'page' => ['Page', 'html: body'], 'article' => ['Article', 'html: body']][$kind];

        return in_array($kind, ['product', 'collection'], true)
            ? $this->ask("mutation(\$it: {$type}UpdateInput!) { r: {$kind}Update({$kind}: \$it) { it: {$kind} { id html: $html } userErrors { message } } }", ['it' => ['id' => $id] + $input])
            : $this->ask("mutation(\$id: ID!, \$it: {$type}UpdateInput!) { r: {$kind}Update(id: \$id, {$kind}: \$it) { it: {$kind} { id $html } userErrors { message } } }", ['id' => $id, 'it' => $input]);
    }

    public function checkSnippet(string $url): void
    {
        $this->find($url);
    }

    public function setSnippet(string $url, string $title, string $description): array
    {
        $it = $this->find($url);
        if (in_array($it['kind'], ['product', 'collection'], true)) {
            $this->change($it['kind'], $it['id'], ['seo' => ['title' => $title, 'description' => $description]]);
        } else {
            $new = ['title_tag' => [$title, $it['title']], 'description_tag' => [$description, $it['description']]];
            $set = array_filter($new, fn ($v) => $v[0] !== '');
            if ($set) {
                $this->change($it['kind'], $it['id'], ['metafields' => collect($set)->map(fn ($v, $key) => ['namespace' => 'global', 'key' => $key, 'type' => $v[1]['type'] ?? 'single_line_text_field', 'value' => $v[0]])->values()->all()]);
            }
            if ($gone = array_keys(array_filter($new, fn ($v) => $v[0] === '' && $v[1]['value'] !== ''))) {
                $this->ask('mutation($all: [MetafieldIdentifierInput!]!) { r: metafieldsDelete(metafields: $all) { userErrors { message } } }', ['all' => array_map(fn ($key) => ['ownerId' => $it['id'], 'namespace' => 'global', 'key' => $key], $gone)]);
            }
        }

        return ['title' => $it['title']['value'], 'description' => $it['description']['value']];
    }

    public function editLinks(string $url, array $edits, bool $check = false): array
    {
        $it = $this->find($url);
        [$new, $done] = HtmlEdits::links($it['html'], $edits, (string) parse_url($this->site->settings['domain'], PHP_URL_HOST));

        return ['done' => $done, 'kept' => $done && ! $check ? ['html' => $it['html'], 'after' => md5($this->saveHtml($it, $new))] : null];
    }

    public function undoLinks(string $url, ?array $kept): void
    {
        $it = $this->find($url);
        if (! $kept || md5($it['html']) !== $kept['after']) {
            throw new PublishException('The text was changed again since. Change the link back in Shopify.');
        }
        $this->saveHtml($it, $kept['html']);
    }

    /** @return string the text as the store keeps it now */
    private function saveHtml(array $it, string $html): string
    {
        return (string) $this->change($it['kind'], $it['id'], [in_array($it['kind'], ['product', 'collection'], true) ? 'descriptionHtml' : 'body' => $html])['r']['it']['html'];
    }

    public function describeImages(string $url, array $images, bool $check = false): array
    {
        $it = $this->find($url);
        [$new, $done] = HtmlEdits::alts($it['html'], $images);
        $files = [];
        foreach ($this->media($it) as $m) {
            foreach ($images as $i => $image) {
                if (trim((string) $m['alt']) === '' && HtmlEdits::imageKey((string) ($m['image']['url'] ?? '')) === HtmlEdits::imageKey($image['src'])) {
                    $files[] = ['id' => $m['id'], 'alt' => $image['alt']];
                    $done[] = $i;
                }
            }
        }
        if (! $check) {
            if ($new !== $it['html']) {
                $this->saveHtml($it, $new);
            }
            $this->saveAlts($files);
        }

        return array_values(array_unique($done));
    }

    public function undoImages(string $url, array $images): void
    {
        $it = $this->find($url);
        $new = HtmlEdits::withoutAlts($it['html'], $images);
        if ($new !== $it['html']) {
            $this->saveHtml($it, $new);
        }
        $ours = collect($images)->keyBy(fn ($i) => HtmlEdits::imageKey($i['src']));
        $this->saveAlts(collect($this->media($it))->filter(fn ($m) => ($ours[HtmlEdits::imageKey((string) ($m['image']['url'] ?? ''))]['alt'] ?? null) === $m['alt'])->map(fn ($m) => ['id' => $m['id'], 'alt' => ''])->values()->all());
    }

    /** The photos of a product. */
    private function media(array $it): array
    {
        return $it['kind'] !== 'product' ? [] : array_values(array_filter($this->ask('query($id: ID!) { product(id: $id) { media(first: 50) { nodes { ... on MediaImage { id alt image { url } } } } } }', ['id' => $it['id']])['product']['media']['nodes'] ?? []));
    }

    /** @param  list<array{id: string, alt: string}>  $files */
    private function saveAlts(array $files): void
    {
        if ($files) {
            $this->ask('mutation($files: [FileUpdateInput!]!) { r: fileUpdate(files: $files) { userErrors { message } } }', ['files' => $files]);
        }
    }

    public function takeOffline(Page $page): void
    {
        if ($mine = $this->mine($page)) {
            $this->ask('mutation($id: ID!) { r: pageUpdate(id: $id, page: {isPublished: false}) { page { id } userErrors { message } } }', ['id' => $mine]);
        }
    }

    /** The Shopify id from last time, if that page still exists and is still ours. */
    private function mine(Page $page): ?string
    {
        return $page->remote_id && $this->ownerOf($page->remote_id) === $page->public_id ? $page->remote_id : null;
    }

    private function ownerOf(string $id): ?string
    {
        return $this->ask('query($id: ID!) { page(id: $id) { metafield(namespace: "page_studio", key: "page_id") { value } } }', ['id' => $id])['page']['metafield']['value'] ?? null;
    }

    private function ask(string $query, array $variables = []): array
    {
        $r = $this->send(fn () => Http::asJson()->acceptJson()->timeout(45)->withOptions(['allow_redirects' => false])->withHeaders(['X-Shopify-Access-Token' => $this->token()])
            ->post("{$this->site->url}/admin/api/".self::VERSION.'/graphql.json', ['query' => $query] + ($variables ? ['variables' => $variables] : [])));
        if (in_array($r->status(), [401, 403, 404], true)) {
            throw new PublishException('Shopify refused the sign-in. Check the store address and that the app is installed.');
        }
        if ($errors = $r->json('errors')) {
            $code = is_array($errors) ? ($errors[0]['extensions']['code'] ?? '') : '';
            $busy = $code === 'THROTTLED';
            if ($code === 'ACCESS_DENIED') {
                throw new PublishException('Your Shopify app may not do this yet. Give it the scopes write_online_store_pages, write_content, write_products and write_files, then install it again.');
            }
            $message = is_array($errors) ? ($errors[0]['message'] ?? 'an error') : (string) $errors;
            throw new PublishException($busy ? 'Shopify is busy with this store.' : 'Shopify answered: '.mb_substr($message, 0, 300), $busy);
        }
        $data = $r->json('data');
        if (! is_array($data)) {
            throw new PublishException("Shopify answered with error {$r->status()}.");
        }
        if ($problems = $data['r']['userErrors'] ?? []) {
            throw new PublishException('Shopify answered: '.mb_substr(implode(' ', array_column($problems, 'message')), 0, 300));
        }

        return $data;
    }

    /** Older apps have a fixed token (shpat_…). New ones trade their client id and secret for one that lasts a day. */
    private function token(): string
    {
        if (str_starts_with($this->site->secret, 'shpat_')) {
            return $this->site->secret;
        }

        return $this->token ??= (function () {
            $r = $this->send(fn () => Http::asForm()->acceptJson()->timeout(30)->withOptions(['allow_redirects' => false])->post("{$this->site->url}/admin/oauth/access_token", [
                'grant_type' => 'client_credentials', 'client_id' => $this->site->username, 'client_secret' => $this->site->secret,
            ]));
            if (! $r->successful() || ! is_string($r->json('access_token'))) {
                throw new PublishException('Shopify refused the client ID or secret. The app must be installed on this store, and both must belong to the same Shopify organization.');
            }

            return $r->json('access_token');
        })();
    }
}
