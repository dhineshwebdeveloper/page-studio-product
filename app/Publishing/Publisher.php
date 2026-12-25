<?php

namespace App\Publishing;

use App\Models\Page;
use App\Models\Site;
use App\Support\UnsafeUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

/** Puts pages on one kind of website. To add a kind: write its class and list it in KINDS. */
abstract class Publisher
{
    /** @var array<string, class-string<self>> */
    public const KINDS = ['wordpress' => WordPress::class, 'webflow' => Webflow::class, 'shopify' => Shopify::class, 'webhook' => Webhook::class];

    final public function __construct(protected Site $site) {}

    /** @var array<string, string> */
    public const NAMES = ['wordpress' => 'WordPress', 'webflow' => 'Webflow', 'shopify' => 'Shopify', 'webhook' => 'Webhook'];

    public static function for(Site $site): self
    {
        $class = self::KINDS[$site->kind] ?? throw new \InvalidArgumentException("Unknown website kind {$site->kind}.");

        return new $class($site);
    }

    /** Prove that publishing will work. Throws PublishException when not. */
    abstract public function check(): void;

    /**
     * Create the page, or replace what an earlier call created. Must be safe to call twice.
     *
     * @return array{id: ?string, url: ?string}
     */
    abstract public function publish(Page $page, array $content): array;

    /** Visitors no longer see the page. */
    abstract public function takeOffline(Page $page): void;

    /** @param  callable(): Response  $call */
    protected function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (UnsafeUrl $e) {
            throw new PublishException($e->getMessage());
        } catch (ConnectionException) {
            throw new PublishException("{$this->site->name} could not be reached.", true);
        }
        if ($response->redirect()) {
            throw new PublishException('This address sends visitors on to '.mb_substr($response->header('Location'), 0, 200).'. Use that address, for example with or without www.');
        }
        if ($response->serverError() || $response->status() === 429) {
            throw new PublishException("{$this->site->name} has a problem right now ({$response->status()}).", true);
        }

        return $response;
    }
}
