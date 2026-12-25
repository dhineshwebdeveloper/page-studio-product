<?php

namespace App\Ai;

class OpenAi extends CompatibleAi
{
    public function __construct()
    {
        parent::__construct('OpenAI', 'https://api.openai.com/v1', 'https://platform.openai.com/api-keys');
    }

    public function searches(): bool
    {
        return true;
    }

    public function answer(string $key, string $model, string $question, string $country = ''): array
    {
        $tool = ['type' => 'web_search'] + ($country ? ['user_location' => ['type' => 'approximate', 'country' => $country]] : []);
        $res = $this->send(fn () => $this->client($key, 100)->post($this->base.'/responses', ['model' => $model, 'input' => $question, 'tools' => [$tool]]));
        $parts = collect($res->json('output') ?? [])->where('type', 'message')->pluck('content')->filter()->flatten(1)->where('type', 'output_text');

        return ['text' => $parts->pluck('text')->implode("\n"), 'links' => $parts->pluck('annotations')->filter()->flatten(1)->where('type', 'url_citation')->pluck('url')->filter()->unique()->values()->all()];
    }

    /** The list also holds speech, image and search models, which cannot write a page. */
    protected function writes(array $model): bool
    {
        return parent::writes($model) && preg_match('/^(gpt-|o\d|chatgpt-)/', $model['id']) && ! preg_match('/search|instruct|codex|live/', $model['id']);
    }
}
