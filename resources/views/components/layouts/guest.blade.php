@props(['title' => null, 'side' => null])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
<div class="auth">
    <section class="auth-side">
        <a href="{{ url('/') }}" class="brand" style="padding:0"><x-mark /> <span>Intelligent<small>Page Studio</small></span></a>
        <div class="story">
            @if ($side)
                {{ $side }}
            @else
                <h2>SEO pages your team can stand behind.</h2>
                <p>Every page is written from your own data, checked against your rules and read by a person before it goes live.</p>
                <div class="flow">
                    <div><b>Your data</b><span>Rows from a Google Sheet or CSV: one row, one page.</span></div>
                    <div><b>AI writes</b><span>Your own OpenAI or Gemini key, your page type's prompt.</span></div>
                    <div><b>Checks</b><span>No invented facts, no near-copies, your banned words.</span></div>
                    <div><b>You review</b><span>Correct, reject or move to live on your website.</span></div>
                </div>
            @endif
        </div>
    </section>
    <main class="auth-sheet">
        <div style="width:100%;max-width:380px;margin:0 auto">{{ $slot }}</div>
    </main>
</div>
@livewireScripts
</body>
</html>
