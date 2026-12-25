<?php

namespace App\Ai;

use Illuminate\Http\Client\PendingRequest;

/** Any AI company that speaks OpenAI's format. */
class CompatibleAi extends AiProvider
{
    /** @var array<string, array{0: string, 1: string, 2: string, 3?: string}> name, API address, page to make a key, path that checks a key */
    public const KNOWN = [
        'openrouter' => ['OpenRouter', 'https://openrouter.ai/api/v1', 'https://openrouter.ai/keys', '/key'], // its model list is public
        'mistral' => ['Mistral', 'https://api.mistral.ai/v1', 'https://console.mistral.ai/api-keys'],
        'groq' => ['Groq', 'https://api.groq.com/openai/v1', 'https://console.groq.com/keys'],
        'deepseek' => ['DeepSeek', 'https://api.deepseek.com', 'https://platform.deepseek.com/api_keys'],
        'xai' => ['xAI (Grok)', 'https://api.x.ai/v1', 'https://console.x.ai'],
        'together' => ['Together AI', 'https://api.together.xyz/v1', 'https://api.together.ai/settings/api-keys'],
        'cerebras' => ['Cerebras', 'https://api.cerebras.ai/v1', 'https://cloud.cerebras.ai'],
    ];

    private const NOT_WRITERS = '/embed|whisper|tts|speech|audio|realtime|image|imagine|video|moderation|guard|rerank|ocr|transcri|flux|diffusion/i';

    public function __construct(protected string $name, protected string $base, protected string $keyUrl = '', private ?string $checkPath = null) {}

    public function name(): string
    {
        return $this->name;
    }

    public function keyUrl(): string
    {
        return $this->keyUrl;
    }

    public function models(string $key): array
    {
        if ($this->checkPath) {
            $this->send(fn () => $this->client($key, 30)->get($this->base.$this->checkPath));
        }
        $body = $this->send(fn () => $this->client($key, 30)->get($this->base.'/models'))->json();
        $all = collect(is_array($body) ? ($body['data'] ?? $body) : [])->filter(fn ($m) => is_array($m) && is_string($m['id'] ?? null) && $m['id'] !== '');

        return $all->filter(fn ($m) => $this->writes($m))->sortByDesc(fn ($m) => (int) ($m['created'] ?? 0))
            ->pluck('id')->map(fn ($id) => mb_substr($id, 0, 120))->unique()->values()->take(1000)->all();
    }

    /** Can this model write text? Companies say so in different ways, and some not at all. */
    protected function writes(array $model): bool
    {
        return ($model['capabilities']['completion_chat'] ?? true)
            && in_array('text', $model['architecture']['output_modalities'] ?? $model['output_modalities'] ?? ['text'], true)
            && in_array($model['type'] ?? 'chat', ['chat', 'language', 'code', 'base', 'fine-tuned', 'model'], true)
            && ! preg_match(self::NOT_WRITERS, $model['id']);
    }

    public function write(string $key, string $model, string $system, string $user, array $images = []): AiText
    {
        $body = [
            'model' => $model,
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $images ? [
                ['type' => 'text', 'text' => $user],
                ...array_map(fn ($i) => ['type' => 'image_url', 'image_url' => ['url' => "data:{$i['mime']};base64,{$i['data']}"]], $images),
            ] : $user]],
            'response_format' => ['type' => 'json_object'],
        ];
        try {
            $res = $this->send(fn () => $this->client($key)->post($this->base.'/chat/completions', $body));
        } catch (AiException $e) {
            // Some models have no JSON mode. The instructions ask for JSON as well, so go without it.
            if ($e->retryable || ! preg_match('/response_format|json/i', $e->getMessage())) {
                throw $e;
            }
            unset($body['response_format']);
            $res = $this->send(fn () => $this->client($key)->post($this->base.'/chat/completions', $body));
        }
        if (is_string($refusal = $res->json('choices.0.message.refusal')) && $refusal !== '') {
            throw new AiException("{$this->name} refused to write this page: ".mb_substr($refusal, 0, 250));
        }
        if ($res->json('choices.0.finish_reason') === 'length') {
            throw new AiException("$model stopped before the page was finished. Choose a model that can write longer texts.");
        }
        $text = $res->json('choices.0.message.content');
        // A few models send the text in parts.
        $text = is_array($text) ? collect($text)->where('type', 'text')->pluck('text')->implode('') : (string) $text;

        return new AiText($text, (int) $res->json('usage.prompt_tokens'), (int) $res->json('usage.completion_tokens'));
    }

    protected function client(string $key, int $timeout = 150): PendingRequest
    {
        return $this->http($timeout)->when($key !== '', fn ($h) => $h->withToken($key));
    }
}
