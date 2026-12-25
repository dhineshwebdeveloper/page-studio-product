<?php

use App\Ai\AiException;
use App\Ai\AiProvider;
use App\Livewire\Settings\AiKeys;
use App\Models\AiConnection;
use App\Support\OutsideHttp;
use App\Support\UnsafeUrl;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(fn () => OutsideHttp::$resolver = fn () => ['93.184.216.34']);
afterEach(fn () => OutsideHttp::$resolver = null);

it('saves a key for every known provider', function (string $provider) {
    actAs(owner());
    Http::fake(['*' => Http::response(['data' => [['id' => $provider === 'openai' ? 'gpt-1' : 'writer-1'], ['id' => 'text-embedding-1', 'capabilities' => ['completion_chat' => false]]],
        'models' => [['name' => 'models/gemini-1', 'supportedGenerationMethods' => ['generateContent']]]])]);
    Livewire::test(AiKeys::class)->set('provider', $provider)->set('key', 'key-1234567890123456')->call('save')->assertHasNoErrors();
    expect(AiConnection::first()->provider)->toBe($provider);
})->with(fn () => array_diff(AiProvider::all(), ['custom']));

it('checks an OpenRouter key, because its model list is public', function () {
    Http::fake(['*/key' => Http::response(['error' => ['message' => 'no']], 401), '*/models' => Http::response(['data' => [['id' => 'a/b']]])]);
    expect(fn () => AiProvider::for('openrouter')->models('bad'))->toThrow(AiException::class, 'refused the key');
});

it('reads plain lists and error texts', function () {
    Http::fake(['api.together.xyz/*' => Http::response([['id' => 'm/chat', 'type' => 'chat'], ['id' => 'm/pic', 'type' => 'image']]),
        'api.x.ai/*' => Http::response(['code' => 'invalid-argument', 'error' => 'Incorrect API key provided.'], 400)]);
    expect(AiProvider::for('together')->models('k'))->toBe(['m/chat'])
        ->and(fn () => AiProvider::for('xai')->models('k'))->toThrow(AiException::class, 'refused the key');
});

it('talks to Claude in its own format', function () {
    Http::fake(['*/models*' => Http::response(['data' => [['id' => 'claude-fable-5-2'], ['id' => 'claude-opus-5-6']]]),
        '*/messages' => Http::sequence()->push(['stop_reason' => 'end_turn', 'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => '{"a":1}']], 'usage' => ['input_tokens' => 5, 'output_tokens' => 6]])->push(['stop_reason' => 'refusal', 'content' => []])]);
    $claude = AiProvider::for('anthropic');
    expect($claude->firstChoice($claude->models('k')))->toBe('claude-opus-5-6')
        ->and($claude->write('k', 'claude-opus-5-6', 's', 'u'))->text->toBe('{"a":1}')->tokensOut->toBe(6)
        ->and(fn () => $claude->write('k', 'claude-opus-5-6', 's', 'u'))->toThrow(AiException::class, 'refused');
    Http::assertSent(fn ($r) => $r->hasHeader('x-api-key', 'k') && $r->hasHeader('anthropic-version', '2026-10-21'));
});

it('adds custom services side by side, with or without a key', function () {
    actAs(owner());
    Http::fake(['ai.example.com/v1/models' => Http::response(['data' => [['id' => 'llama']]]), 'other.example.com/*' => Http::sequence()->push('no', 404)->push(['choices' => [['message' => ['content' => '{"ok":true}']]]])]);

    Livewire::test(AiKeys::class)->set('provider', 'custom')->set('label', 'Ours')->set('baseUrl', 'https://ai.example.com/v1/chat/completions')->call('save')->assertHasNoErrors()
        ->set('label', 'Other')->set('baseUrl', 'https://other.example.com/v1')->set('model', 'mini')->set('key', 'abc')->call('save')->assertHasNoErrors()
        ->assertSee('Ours')->assertSee('Other');

    $all = AiConnection::orderBy('id')->get();
    expect($all)->toHaveCount(2)->and($all[0]->base_url)->toBe('https://ai.example.com/v1')->and($all[0]->model)->toBe('llama')->and($all[1]->models)->toBe(['mini']);
    Livewire::test(AiKeys::class)->call('makeDefault', $all[1]->id);
    expect(AiConnection::active()->label)->toBe('Other');
    Livewire::test(AiKeys::class)->call('remove', $all[1]->id);
    expect(AiConnection::active()->label)->toBe('Ours')->and(AiConnection::active()->is_default)->toBeTrue();
});

it('never opens addresses inside our own network', function (string $url, array $ips) {
    config(['studio.allow_private_hosts' => false]);
    OutsideHttp::$resolver = fn () => $ips;
    expect(fn () => OutsideHttp::to($url))->toThrow(UnsafeUrl::class);
})->with([
    ['http://example.com', ['93.184.216.34']], ['https://user:pw@example.com', ['93.184.216.34']], ['ftp://example.com', ['93.184.216.34']],
    ['https://localhost', ['127.0.0.1']], ['https://inside.example.com', ['10.0.0.5']], ['https://meta.example.com', ['169.254.169.254']],
    ['https://shared.example.com', ['100.64.0.1']], ['https://mixed.example.com', ['93.184.216.34', '192.168.1.1']], ['https://zero.example.com', ['0.0.0.0']], ['https://none.example.com', []],
]);

it('goes on without JSON mode when a model has none', function () {
    Http::fakeSequence()->push(['error' => ['message' => 'response_format is not supported']], 400)->push(['choices' => [['message' => ['content' => '{}']]]]);
    expect(AiProvider::for('groq')->write('k', 'm', 's', 'u')->text)->toBe('{}');
});
