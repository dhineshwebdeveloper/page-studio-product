<?php

namespace App\Ai;

class Gemini extends AiProvider
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta';

    public function name(): string
    {
        return 'Gemini';
    }

    public function keyUrl(): string
    {
        return 'https://aistudio.google.com/apikey';
    }

    public function models(string $key): array
    {
        $all = $this->send(fn () => $this->http(30)->withHeader('x-goog-api-key', $key)->get(self::BASE.'/models', ['pageSize' => 1000]))->json('models') ?? [];

        return collect($all)
            ->filter(fn ($m) => in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true))
            ->map(fn ($m) => preg_replace('#^models/#', '', $m['name']))
            ->filter(fn ($id) => str_starts_with($id, 'gemini-') && ! preg_match('/image|tts|audio|live|embedding|robotics|computer-use/', $id))
            ->sortDesc(SORT_NATURAL)->values()->all();
    }

    public function write(string $key, string $model, string $system, string $user, array $images = []): AiText
    {
        $res = $this->send(fn () => $this->http()->withHeader('x-goog-api-key', $key)->post(self::BASE.'/models/'.rawurlencode($model).':generateContent', [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [...array_map(fn ($i) => ['inlineData' => ['mimeType' => $i['mime'], 'data' => $i['data']]], $images), ['text' => $user]]]],
            'generationConfig' => ['responseMimeType' => 'application/json'],
        ]));
        if ($blocked = $res->json('promptFeedback.blockReason')) {
            throw new AiException("Gemini refused to write this page ($blocked).");
        }
        $text = collect($res->json('candidates.0.content.parts') ?? [])->reject(fn ($p) => $p['thought'] ?? false)->pluck('text')->implode('');

        $end = (string) $res->json('candidates.0.finishReason');
        if ($end === 'MAX_TOKENS') {
            throw new AiException('Gemini stopped before the page was finished: the answer was too long for this model. Choose another model.');
        }
        if ($text === '' && ! in_array($end, ['', 'STOP'], true)) {
            throw new AiException("Gemini refused to write this page ($end).");
        }

        return new AiText($text, (int) $res->json('usageMetadata.promptTokenCount'),
            (int) $res->json('usageMetadata.candidatesTokenCount') + (int) $res->json('usageMetadata.thoughtsTokenCount'));
    }
}
