<?php

namespace App\Ai;

use App\Support\UnsafeUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * One AI company. Those that speak OpenAI's format are one line in CompatibleAi::KNOWN;
 * any other needs a class of its own, listed in OWN_FORMAT.
 */
abstract class AiProvider
{
    /** @var array<string, class-string<self>> */
    private const OWN_FORMAT = ['openai' => OpenAi::class, 'anthropic' => Anthropic::class, 'gemini' => Gemini::class];

    /** @return list<string> everything a company can pick, 'custom' last */
    public static function all(): array
    {
        return [...array_keys(self::OWN_FORMAT), ...array_keys(CompatibleAi::KNOWN), 'custom'];
    }

    public static function for(string $provider, string $label = '', ?string $baseUrl = null): self
    {
        if ($class = self::OWN_FORMAT[$provider] ?? null) {
            return new $class;
        }
        if ($known = CompatibleAi::KNOWN[$provider] ?? null) {
            return new CompatibleAi(...$known);
        }
        if ($provider === 'custom') {
            return new CustomAi($label ?: 'Your own AI', (string) $baseUrl);
        }
        throw new \InvalidArgumentException("Unknown AI provider $provider.");
    }

    abstract public function name(): string;

    /** Where a customer makes a key. */
    abstract public function keyUrl(): string;

    /** Models this key can write text with. Also proves that the key works. @return list<string> */
    abstract public function models(string $key): array;

    /** The model to start with. The company can change it. @param  list<string>  $models */
    public function firstChoice(array $models): string
    {
        return $models[0];
    }

    /**
     * Ask for one JSON answer.
     *
     * @param  list<array{mime: string, data: string}>  $images  pictures the model looks at, base64
     */
    abstract public function write(string $key, string $model, string $system, string $user, array $images = []): AiText;

    /** Can its API search the web, so that we see what it tells people? */
    public function searches(): bool
    {
        return false;
    }

    /**
     * Ask as a customer would, with the web search of the AI. $country: two letters.
     *
     * @return array{text: string, links: list<string>} links: what the answer names as its sources
     */
    public function answer(string $key, string $model, string $question, string $country = ''): array
    {
        throw new AiException("{$this->name()} cannot search the web here.");
    }

    protected function http(int $timeout = 150): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(15)->timeout($timeout);
    }

    /** @param  callable(): Response  $call */
    protected function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (UnsafeUrl $e) {
            throw new AiException($e->getMessage());
        } catch (ConnectionException) {
            throw new AiException("{$this->name()} could not be reached or took too long.", true);
        }
        if ($response->successful()) {
            return $response;
        }

        // Most answer {"error": {"message": ...}}, some {"error": "..."} or {"message": "..."}.
        $error = $response->json('error');
        $detail = $error['message'] ?? (is_string($error) ? $error : null) ?? $response->json('message') ?? '';
        $detail = is_string($detail) ? mb_substr(trim($detail), 0, 250) : '';
        $status = $response->status();
        if ($status === 401 || $status === 403 || preg_match('/api key not valid|incorrect api key|invalid api key/i', $detail)) {
            throw new AiException("{$this->name()} refused the key. Check it under AI keys.");
        }
        if ($status === 402 || ($status === 429 && $response->json('error.code') === 'insufficient_quota') || str_contains($detail, 'credit balance is too low')) {
            throw new AiException("Your {$this->name()} account has no credit left. Add credit there, then write again.");
        }
        if ($status === 429) {
            throw new AiException("{$this->name()} is limiting how fast this key may write.", true);
        }
        if ($status >= 500 || $status === 408) {
            throw new AiException("{$this->name()} has a problem right now ($status).", true);
        }

        if ($status >= 300 && $status < 400) {
            throw new AiException("{$this->name()} sends visitors to another address. Use the address of the API itself.");
        }

        throw new AiException("{$this->name()} did not accept the request ($status)".($detail !== '' ? ": $detail" : '.'));
    }
}
