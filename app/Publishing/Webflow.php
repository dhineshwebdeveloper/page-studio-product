<?php

namespace App\Publishing;

use App\Models\Page;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Publishes into one CMS collection of a Webflow site. Its template page decides how a page looks. */
class Webflow extends Publisher implements EditsPages
{
    /** @return array<string, string> collection id => name, everything this token can reach */
    public function collections(): array
    {
        $all = [];
        foreach ($this->call(fn ($h) => $h->get($this->url('/sites')))->json('sites') ?? [] as $site) {
            foreach ($this->call(fn ($h) => $h->get($this->url("/sites/{$site['id']}/collections")))->json('collections') ?? [] as $c) {
                $all["{$site['id']}/{$c['id']}"] = $site['displayName'].', '.$c['displayName'];
            }
        }

        return $all;
    }

    public function check(): void
    {
        [$siteId, $id] = explode('/', (string) ($this->site->settings['collection'] ?? '/')) + [1 => ''];
        $c = $this->call(fn ($h) => $h->get($this->url("/collections/$id")))->json();
        $fields = collect($c['fields'] ?? [])->where('isEditable', true);
        ['body' => $body, 'title' => $title, 'description' => $description, 'schema' => $schema] = self::fields($c);
        if (! $body) {
            throw new PublishException('This collection needs a Rich text field for the page text. Add one in Webflow, then try again.');
        }
        $known = ['name', 'slug', $body, $title, $description, $schema];
        if ($other = $fields->where('isRequired', true)->whereNotIn('slug', $known)->pluck('displayName')->implode(', ')) {
            throw new PublishException("These fields are required in Webflow, but we cannot fill them: $other. Make them optional.");
        }
        $site = collect($this->call(fn ($h) => $h->get($this->url('/sites')))->json('sites') ?? [])->firstWhere('id', $siteId);
        $domain = $site['customDomains'][0]['url'] ?? ($site['shortName'] ?? '').'.webflow.io';
        $this->site->fill([
            'name' => mb_substr(($site['displayName'] ?? 'Webflow').', '.$c['displayName'], 0, 120),
            'url' => 'https://'.preg_replace('#^https?://#', '', $domain).'/'.$c['slug'],
            'settings' => ['collection' => "$siteId/$id", 'body' => $body, 'title' => $title, 'description' => $description, 'schema' => $schema],
        ]);
    }

    /** The fields we can use, found by their names. @return array{body: ?string, title: ?string, description: ?string, schema: ?string} */
    private static function fields(array $collection): array
    {
        $fields = collect($collection['fields'] ?? [])->where('isEditable', true);
        $find = fn (string $words) => $fields->where('type', 'PlainText')->first(fn ($f) => preg_match("/$words/", $f['slug']))['slug'] ?? null;

        return ['body' => $fields->firstWhere('type', 'RichText')['slug'] ?? null, 'title' => $find('(meta|seo).*title|title.*(meta|seo)'), 'description' => $find('(meta|seo).*desc'), 'schema' => $find('schema|structured')];
    }

    public function publish(Page $page, array $content): array
    {
        $s = $this->site->settings;
        $id = explode('/', $s['collection'])[1];
        $slug = str_replace('/', '-', trim($page->url_path, '/'));
        $data = ['isArchived' => false, 'isDraft' => false, 'fieldData' => array_filter([
            'name' => $page->title, 'slug' => $slug, $s['body'] => PageHtml::body($page, $content, $page->workspace->name),
            $s['title'] ?? '' => $content['meta_title'], $s['description'] ?? '' => $content['meta_description'], $s['schema'] ?? '' => PageHtml::schemaJson($page, $content),
        ], fn ($k) => $k !== '', ARRAY_FILTER_USE_KEY)];

        $item = $page->remote_id ? rawurlencode($page->remote_id) : null;
        if ($item) {
            $r = $this->call(fn ($h) => $h->patch($this->url("/collections/$id/items/$item/live"), $data), [404, 409]);
            if ($r->status() === 409) { // It was taken offline: change the draft, then publish that.
                $r = $this->call(fn ($h) => $h->patch($this->url("/collections/$id/items/$item"), $data), [404]);
                if ($r->successful()) {
                    $this->call(fn ($h) => $h->post($this->url("/collections/$id/items/publish"), ['itemIds' => [$page->remote_id]]));
                }
            }
            if ($r->status() === 404) {
                $item = null; // Deleted in Webflow.
            }
        }
        if (! $item) {
            // An earlier try may have made the item without us hearing of it. The same name at the same address is that one.
            $there = $this->call(fn ($h) => $h->get($this->url("/collections/$id/items"), ['slug' => $slug, 'limit' => 1]), [404])->json('items.0');
            if ($there && ($there['fieldData']['slug'] ?? '') === $slug) {
                if (($there['fieldData']['name'] ?? '') !== $page->title) {
                    throw new PublishException("Webflow already has another item at /$slug. It was not changed.");
                }
                $r = $this->call(fn ($h) => $h->patch($this->url("/collections/$id/items/".rawurlencode($there['id'])), $data));
                $this->call(fn ($h) => $h->post($this->url("/collections/$id/items/publish"), ['itemIds' => [$there['id']]]));

                return ['id' => (string) $there['id'], 'url' => "{$this->site->url}/$slug"];
            }
            $r = $this->call(fn ($h) => $h->post($this->url("/collections/$id/items/live"), $data));
        }

        return ['id' => (string) ($r->json('id') ?? $page->remote_id), 'url' => "{$this->site->url}/$slug"];
    }

    public function takeOffline(Page $page): void
    {
        if ($page->remote_id) {
            $id = explode('/', $this->site->settings['collection'])[1];
            $this->call(fn ($h) => $h->delete($this->url("/collections/$id/items/".rawurlencode($page->remote_id).'/live')), [404, 409]);
        }
    }

    // ---------- pages that were not made here

    /** Texts can be changed in a collection, where the address is /collection/item. Fixed pages have only their search title open to us. */
    public function supports(string $what, string $url): bool
    {
        return $what === 'snippet' || count(self::parts($url)) === 2;
    }

    /** @return list<string> */
    private static function parts(string $url): array
    {
        return array_values(array_filter(explode('/', rawurldecode((string) parse_url($url, PHP_URL_PATH))), 'strlen'));
    }

    private function siteId(): string
    {
        return explode('/', $this->site->settings['collection'])[0];
    }

    /** A live item of any collection of this website. @return ?array{collection: string, id: string, data: array, fields: array} */
    private function item(string $url): ?array
    {
        $parts = self::parts($url);
        if (count($parts) !== 2) {
            return null;
        }
        $c = collect($this->call(fn ($h) => $h->get($this->url("/sites/{$this->siteId()}/collections")))->json('collections') ?? [])->firstWhere('slug', $parts[0]);
        if (! $c) {
            return null;
        }
        $live = $this->call(fn ($h) => $h->get($this->url("/collections/{$c['id']}/items/live"), ['slug' => $parts[1], 'limit' => 5]))->json('items') ?? [];
        $item = collect($live)->first(fn ($i) => ($i['fieldData']['slug'] ?? '') === $parts[1]);
        if (! $item) {
            return null;
        }
        $draft = $this->call(fn ($h) => $h->get($this->url("/collections/{$c['id']}/items/{$item['id']}")))->json();
        if (($draft['fieldData'] ?? []) != $item['fieldData']) {
            throw new PublishException('This item has changes in Webflow that are not published yet. Publish or discard them there first.');
        }

        return ['collection' => $c['id'], 'id' => $item['id'], 'data' => $item['fieldData'], 'fields' => self::fields($this->call(fn ($h) => $h->get($this->url("/collections/{$c['id']}")))->json())];
    }

    /** @return array the fields as Webflow keeps them now */
    private function saveItem(array $item, array $data): array
    {
        return $this->call(fn ($h) => $h->patch($this->url("/collections/{$item['collection']}/items/{$item['id']}/live"), ['isArchived' => false, 'isDraft' => false, 'fieldData' => $data]))->json('fieldData') ?? [];
    }

    /** A fixed page, made in the Designer. */
    private function fixedPage(string $url): array
    {
        $path = '/'.implode('/', self::parts($url));
        for ($offset = 0; $offset < 1000; $offset += 100) {
            $r = $this->call(fn ($h) => $h->get($this->url("/sites/{$this->siteId()}/pages"), ['limit' => 100, 'offset' => $offset]))->json();
            foreach ($r['pages'] ?? [] as $p) {
                if (empty($p['collectionId']) && empty($p['draft']) && empty($p['archived']) && '/'.trim((string) ($p['publishedPath'] ?? ''), '/') === $path) {
                    return $p;
                }
            }
            if ($offset + 100 >= ($r['pagination']['total'] ?? 0)) {
                break;
            }
        }
        throw new PublishException('Webflow has no page at this address that we could change.');
    }

    /** Publishing a page also publishes what others changed on it, so that must not be waiting. @return array the website */
    private function readyToPublish(array $page): array
    {
        $site = $this->call(fn ($h) => $h->get($this->url("/sites/{$this->siteId()}")))->json();
        if (empty($site['lastPublished']) || empty($page['lastUpdated']) || strtotime($page['lastUpdated']) > strtotime($site['lastPublished'])) {
            throw new PublishException('This page has changes in Webflow that are not published yet. Publish the website there first.');
        }

        return $site;
    }

    public function checkSnippet(string $url): void
    {
        if ($item = $this->item($url)) {
            if (! $item['fields']['title'] || ! $item['fields']['description']) {
                throw new PublishException('This collection has no fields "Meta title" and "Meta description". Add them in Webflow and use them in the template\'s SEO settings.');
            }

            return;
        }
        $this->readyToPublish($this->fixedPage($url));
    }

    public function setSnippet(string $url, string $title, string $description): array
    {
        $this->checkSnippet($url);
        if ($item = $this->item($url)) {
            [$t, $d] = [$item['fields']['title'], $item['fields']['description']];
            $this->saveItem($item, [$t => $title, $d => $description]);

            return ['title' => (string) ($item['data'][$t] ?? ''), 'description' => (string) ($item['data'][$d] ?? '')];
        }
        $page = $this->fixedPage($url);
        $site = $this->readyToPublish($page);
        $this->call(fn ($h) => $h->put($this->url("/pages/{$page['id']}"), ['seo' => ['title' => $title, 'description' => $description]]));
        $domains = array_column($site['customDomains'] ?? [], 'id');
        $r = $this->call(fn ($h) => $h->post($this->url("/sites/{$this->siteId()}/publish"), ['pageId' => $page['id'], 'customDomains' => $domains, 'publishToWebflowSubdomain' => ! $domains]), [429]);
        if ($r->status() === 429) {
            throw new PublishException('Saved in Webflow, but not published: Webflow allows one publishing a minute. Publish the website there.');
        }

        return ['title' => (string) ($page['seo']['title'] ?? ''), 'description' => (string) ($page['seo']['description'] ?? '')];
    }

    /** The text of an item, when we can give it back unharmed. @return array{0: array, 1: string} */
    private function text(string $url): array
    {
        $item = $this->item($url) ?? throw new PublishException('Webflow lets apps change texts in CMS collections only. Change this page in the Designer.');
        $html = (string) ($item['data'][$item['fields']['body'] ?? ''] ?? '');
        if (preg_match('/<(script|iframe|style|form)\b|data-rt-embed/i', $html)) {
            throw new PublishException('This text holds an embed that could get lost on the way. Change it in Webflow.');
        }

        return [$item, $html];
    }

    public function editLinks(string $url, array $edits, bool $check = false): array
    {
        [$item, $html] = $this->text($url);
        [$new, $done] = HtmlEdits::links($html, $edits, (string) parse_url($this->site->url, PHP_URL_HOST));
        if (! $done || $check) {
            return ['done' => $done, 'kept' => null];
        }

        return ['done' => $done, 'kept' => ['html' => $html, 'after' => md5((string) ($this->saveItem($item, [$item['fields']['body'] => $new])[$item['fields']['body']] ?? $new))]];
    }

    public function undoLinks(string $url, ?array $kept): void
    {
        [$item, $html] = $this->text($url);
        if (! $kept || md5($html) !== $kept['after']) {
            throw new PublishException('The text was changed again since. Change the link back in Webflow.');
        }
        $this->saveItem($item, [$item['fields']['body'] => $kept['html']]);
    }

    public function describeImages(string $url, array $images, bool $check = false): array
    {
        [$item, $html] = $this->text($url);
        [$new, $done] = HtmlEdits::alts($html, $images);
        if ($done && ! $check) {
            $this->saveItem($item, [$item['fields']['body'] => $new]);
        }

        return $done;
    }

    public function undoImages(string $url, array $images): void
    {
        [$item, $html] = $this->text($url);
        $new = HtmlEdits::withoutAlts($html, $images);
        if ($new !== $html) {
            $this->saveItem($item, [$item['fields']['body'] => $new]);
        }
    }

    /** @param  list<int>  $allow  statuses the caller handles */
    private function call(callable $do, array $allow = []): Response
    {
        $r = $this->send(fn () => $do($this->http()));
        if ($r->successful() || in_array($r->status(), $allow, true)) {
            return $r;
        }
        $why = trim($r->json('message').' '.collect($r->json('details'))->map(fn ($d) => is_array($d) ? ($d['description'] ?? '') : (is_string($d) ? $d : ''))->implode(' '));
        throw new PublishException(match ($r->status()) {
            401 => 'Webflow refused this token.',
            403 => 'This token may not do that. It needs the permissions Sites and CMS, read and write, and Pages, read and write.',
            404 => 'Webflow did not find this collection any more.',
            default => 'Webflow answered: '.mb_substr($why ?: "error {$r->status()}", 0, 350),
        });
    }

    private function url(string $path): string
    {
        return config('studio.webflow_base').$path;
    }

    private function http(): PendingRequest
    {
        return Http::asJson()->acceptJson()->timeout(45)->withOptions(['allow_redirects' => false])->withToken($this->site->secret);
    }
}
