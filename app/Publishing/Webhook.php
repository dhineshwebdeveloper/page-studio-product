<?php

namespace App\Publishing;

use App\Models\Page;
use App\Support\OutsideHttp;
use Illuminate\Http\Client\Response;

/**
 * Sends each page as signed JSON to an address of the company, for any system we have no publisher for.
 * Signature: HMAC-SHA256 of "{timestamp}.{body}" with the site's secret.
 */
class Webhook extends Publisher
{
    public function check(): void
    {
        $this->post(['event' => 'ping']);
    }

    public function publish(Page $page, array $content): array
    {
        $r = $this->post(['event' => 'page.published', 'page' => [
            'id' => $page->public_id,
            'revision' => $page->revision,
            'path' => $page->url_path,
            'title' => $page->title,
            'meta_title' => $content['meta_title'],
            'meta_description' => $content['meta_description'],
            'html' => PageHtml::body($page, $content, $page->workspace->name),
            'sections' => $content['sections'],
            'schema' => PageHtml::schema($page, $content),
        ]]);
        // The receiver may answer {"id": ..., "url": ...} to say where the page is.
        $url = $r->json('url');
        $id = $r->json('id');

        return [
            'id' => is_scalar($id) ? mb_substr((string) $id, 0, 100) : null,
            'url' => is_string($url) && preg_match('#^https?://[^\s"<>]{1,480}$#i', $url) ? $url : null,
        ];
    }

    public function takeOffline(Page $page): void
    {
        $this->post(['event' => 'page.offline', 'page' => ['id' => $page->public_id, 'path' => $page->url_path]]);
    }

    private function post(array $data): Response
    {
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $time = (string) now()->getTimestamp();
        $r = $this->send(fn () => OutsideHttp::to($this->site->url)->timeout(30)->withHeaders([
            'X-Page-Studio-Timestamp' => $time,
            'X-Page-Studio-Signature' => 'sha256='.hash_hmac('sha256', "$time.$body", $this->site->secret),
        ])->withBody($body, 'application/json')->post($this->site->url));
        if (! $r->successful()) {
            throw new PublishException("{$this->site->name} answered with error {$r->status()}.");
        }

        return $r;
    }
}
