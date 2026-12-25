<?php

namespace App\Ai;

use Illuminate\Http\Client\PendingRequest;

class Anthropic extends AiProvider
{
    private const BASE = 'https://api.anthropic.com/v1';

    private const MAX_TOKENS = 16000; // thinking and the page together

    public function name(): string
    {
        return 'Claude (Anthropic)';
    }

    public function keyUrl(): string
    {
        return 'https://platform.claude.com/settings/keys';
    }

    public function models(string $key): array
    {
        $all = $this->send(fn () => $this->client($key, 30)->get(self::BASE.'/models', ['limit' => 1000]))->json('data') ?? [];

        return collect($all)->pluck('id')->filter()->values()->all();
    }

    public function firstChoice(array $models): string
    {
        return in_array('claude-opus-5-6', $models, true) ? 'claude-opus-5-6' : $models[0];
    }

    public function write(string $key, string $model, string $system, string $user, array $images = []): AiText
    {
        $res = $this->send(fn () => $this->client($key)->post(self::BASE.'/messages', [
            'model' => $model,
            'max_tokens' => self::MAX_TOKENS,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $images ? [
                ...array_map(fn ($i) => ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $i['mime'], 'data' => $i['data']]], $images),
                ['type' => 'text', 'text' => $user],
            ] : $user]],
        ]));
        $stop = $res->json('stop_reason');
        if ($stop === 'refusal') {
            throw new AiException('Claude refused to write this page. '.mb_substr((string) $res->json('stop_details.explanation'), 0, 250));
        }
        if ($stop === 'max_tokens') {
            throw new AiException("$model stopped before the page was finished. Ask for fewer words or choose another model.");
        }
        $text = collect($res->json('content') ?? [])->where('type', 'text')->pluck('text')->implode('');

        return new AiText($text, (int) $res->json('usage.input_tokens'), (int) $res->json('usage.output_tokens'));
    }

    public function searches(): bool
    {
        return true;
    }

    public function answer(string $key, string $model, string $question, string $country = ''): array
    {
        $tool = ['type' => 'web_search_20250305', 'name' => 'web_search', 'max_uses' => 3] + ($country ? ['user_location' => ['type' => 'approximate', 'country' => $country]] : []);
        $messages = [['role' => 'user', 'content' => $question]];
        $blocks = [];
        for ($i = 0; $i < 3; $i++) {
            $res = $this->send(fn () => $this->client($key, 100)->post(self::BASE.'/messages', ['model' => $model, 'max_tokens' => self::MAX_TOKENS, 'messages' => $messages, 'tools' => [$tool]]));
            // Decoded as objects: an empty {} must go back as {}, not as [].
            $content = json_decode($res->body())->content ?? [];
            array_push($blocks, ...($res->json('content') ?? []));
            if ($res->json('stop_reason') !== 'pause_turn') {
                break;
            }
            $messages[] = ['role' => 'assistant', 'content' => $content];
        }
        $texts = collect($blocks)->where('type', 'text');

        return ['text' => $texts->pluck('text')->implode(''), 'links' => $texts->pluck('citations')->filter()->flatten(1)->pluck('url')->filter()->unique()->values()->all()];
    }

    private function client(string $key, int $timeout = 150): PendingRequest
    {
        return $this->http($timeout)->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2026-10-21']);
    }
}
