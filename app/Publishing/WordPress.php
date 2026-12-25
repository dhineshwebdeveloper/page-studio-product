<?php

namespace App\Publishing;

use App\Models\Page;
use App\Support\OutsideHttp;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** Publishes through our own plugin (resources/wordpress/page-studio-connector), signed in with an application password. */
class WordPress extends Publisher implements EditsPages
{
    public function supports(string $what, string $url): bool
    {
        return true; // The plugin tells for each address.
    }

    public function check(): void
    {
        $r = $this->call(fn ($http) => $http->get($this->api('/status')));
        if (! $r->json('can_publish')) {
            throw new PublishException('This WordPress user may not publish pages. Use an Editor or Administrator.');
        }
        if (! $r->json('pretty_links')) {
            throw new PublishException('WordPress uses plain links, so page addresses cannot work. In WordPress open Settings, Permalinks and choose "Post name".');
        }
    }

    public function publish(Page $page, array $content): array
    {
        $r = $this->call(fn ($http) => $http->post($this->api('/pages'), [
            'id' => $page->public_id,
            'path' => $page->url_path,
            'title' => $page->title,
            'html' => PageHtml::body($page, $content, $page->workspace->name),
            'meta_title' => $content['meta_title'],
            'meta_description' => $content['meta_description'],
            'schema' => PageHtml::schema($page, $content),
        ]));

        return ['id' => (string) $r->json('post_id'), 'url' => $r->json('url')];
    }

    public function takeOffline(Page $page): void
    {
        $this->call(fn ($http) => $http->post($this->api('/pages/offline'), ['id' => $page->public_id]));
    }

    public function setSnippet(string $url, string $title, string $description): array
    {
        $r = $this->snippet(['url' => $url, 'title' => $title, 'description' => $description]);

        return ['title' => (string) $r->json('before.title'), 'description' => (string) $r->json('before.description')];
    }

    public function checkSnippet(string $url): void
    {
        $this->snippet(['url' => $url, 'check' => true]);
    }

    public function editLinks(string $url, array $edits, bool $check = false): array
    {
        // The plugin keeps the old text itself.
        $r = $this->newer('/links', ['url' => $url, 'edits' => $edits, 'check' => $check]);

        return ['done' => array_map('intval', $r->json('done') ?? []), 'kept' => $r->json('after') ? ['after' => (string) $r->json('after')] : null];
    }

    public function undoLinks(string $url, ?array $kept): void
    {
        $this->newer('/links/undo', ['url' => $url] + ($kept ?? []));
    }

    public function describeImages(string $url, array $images, bool $check = false): array
    {
        return array_map('intval', $this->newer('/images', ['url' => $url, 'images' => $images, 'check' => $check])->json('done') ?? []);
    }

    public function undoImages(string $url, array $images): void
    {
        $this->newer('/images', ['url' => $url, 'images' => $images, 'undo' => true]);
    }

    /** Who the company is, in the head of the home page. @param  ?array  $schema  null takes it away */
    public function setCompany(?array $schema, bool $check = false): void
    {
        $this->newer('/company', ['schema' => $schema, 'check' => $check]);
    }

    private function snippet(array $data): Response
    {
        return $this->newer('/snippet', $data);
    }

    /** Routes that older versions of the plugin do not have. */
    private function newer(string $path, array $data): Response
    {
        try {
            return $this->call(fn ($http) => $http->post($this->api($path), $data));
        } catch (PublishException $e) {
            throw str_contains($e->getMessage(), 'plugin was not found') ? new PublishException('Update the Page Studio Connector plugin on your website: download it again under Websites. Then try again.') : $e;
        }
    }

    private function api(string $path): string
    {
        return $this->site->url.'/wp-json/page-studio/v1'.$path;
    }

    private function call(callable $do): Response
    {
        $r = $this->send(fn () => $do($this->http()));
        if ($r->successful() && is_array($r->json())) {
            return $r;
        }
        $code = (string) $r->json('code');
        throw new PublishException(match (true) {
            $code === 'rest_no_route' || $r->status() === 404 || $r->successful() => 'The Page Studio Connector plugin was not found on this website. Install and activate it, then try again.',
            $r->status() === 401 => 'WordPress refused the user name or application password.',
            $r->status() === 403 => 'WordPress or a security plugin blocked the request: '.mb_substr(strip_tags((string) $r->json('message')), 0, 200),
            default => 'WordPress answered: '.(mb_substr(strip_tags((string) $r->json('message')), 0, 300) ?: "error {$r->status()}"),
        });
    }

    private function http(): PendingRequest
    {
        return OutsideHttp::to($this->site->url)->acceptJson()->timeout(45)->withBasicAuth((string) $this->site->username, $this->site->secret);
    }
}
