@props(['title' => null])
@php
    $ws = $currentWorkspace ?? null;
    $role = app(\App\Support\CurrentWorkspace::class)->role();
    $user = auth()->user();
    $nav = [
        ['route' => 'dashboard', 'label' => 'Overview', 'icon' => 'home'],
        ['route' => 'pages', 'label' => 'Pages', 'icon' => 'pages'],
        ['route' => 'page-types', 'label' => 'Page types', 'icon' => 'types'],
        ['route' => 'data', 'label' => 'Data', 'icon' => 'data'],
        ['route' => 'sites', 'label' => 'Websites', 'icon' => 'sites'],
        ['route' => 'google', 'label' => 'Google results', 'icon' => 'search'],
        ['route' => 'seo', 'label' => 'SEO', 'icon' => 'review'],
    ];
    $workspaceNav = [
        ['route' => 'team', 'label' => 'Team', 'icon' => 'team'],
        ['route' => 'settings.ai', 'label' => 'AI keys', 'icon' => 'key'],
        ...(auth()->user()?->can('billing.manage') ? [['route' => 'billing', 'label' => 'Billing', 'icon' => 'card']] : []),
        ['route' => 'activity', 'label' => 'Activity', 'icon' => 'activity'],
        ['route' => 'settings.workspace', 'label' => 'Settings', 'icon' => 'settings'],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <meta name="theme-color" content="#f8eff0">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
<div class="app" x-data="{ nav: false }" @keydown.escape.window="nav = false">
    <div class="scrim" :class="{ open: nav }" @click="nav = false" aria-hidden="true"></div>
    <aside class="sidebar" :class="{ open: nav }" aria-label="Main">
        <div style="display:flex;align-items:center;justify-content:space-between">
            <a href="{{ route('dashboard') }}" class="brand"><x-mark /> <span>Intelligent<small>Page Studio</small></span></a>
            <button type="button" class="btn ghost menu-toggle" @click="nav = false" aria-label="Close menu"><x-icon name="close" style="width:18px;height:18px"/></button>
        </div>

        @if ($ws)
        <div class="switcher" x-data="{ open: false }" @click.outside="open = false">
            <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="true">
                <x-ws-avatar :workspace="$ws" />
                <span style="flex:1;min-width:0"><span class="ws-name" style="display:block">{{ $ws->name }}</span><span class="ws-role">{{ $role?->label() }}</span></span>
                <x-icon name="chevrons" style="width:14px;height:14px;color:var(--muted)"/>
            </button>
            <div class="menu" x-show="open" x-cloak x-transition.origin.top.duration.180ms>
                <div class="meta">Workspaces</div>
                @foreach ($userWorkspaces as $w)
                    <form method="POST" action="{{ route('workspaces.switch', $w) }}">@csrf
                        <button type="submit" @if($w->id === $ws->id) aria-current="true" @endif>
                            <x-ws-avatar :workspace="$w" />
                            <span style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $w->name }}</span>
                            @if ($w->id === $ws->id)<x-icon name="check" style="width:14px;height:14px;color:var(--accent)"/>@endif
                        </button>
                    </form>
                @endforeach
                <div class="sep"></div>
                <a href="{{ route('workspaces.create') }}"><x-icon name="plus" style="width:14px;height:14px"/> New workspace</a>
            </div>
        </div>
        @endif

        <nav style="display:grid;gap:2px">
            @foreach ($nav as $item)
                @if ($item['route'])
                    <a class="nav-item" href="{{ route($item['route']) }}" @if(request()->routeIs($item['route'], $item['route'].'.*')) aria-current="page" @endif><x-icon :name="$item['icon']"/>{{ $item['label'] }}</a>
                @else
                    <span class="nav-item" aria-disabled="true"><x-icon :name="$item['icon']"/>{{ $item['label'] }}<span class="soon">Soon</span></span>
                @endif
            @endforeach
            <div class="group-label">Workspace</div>
            @foreach ($workspaceNav as $item)
                <a class="nav-item" href="{{ route($item['route']) }}" @if(request()->routeIs($item['route'], $item['route'].'.*')) aria-current="page" @endif><x-icon :name="$item['icon']"/>{{ $item['label'] }}</a>
            @endforeach
        </nav>

        <div class="bottom">
            <a class="nav-item" href="{{ route('profile') }}" @if(request()->routeIs('profile')) aria-current="page" @endif><x-icon name="user"/>Your profile</a>
        </div>
    </aside>

    <header class="topbar">
        <div style="display:flex;align-items:center;gap:4px;min-width:0">
            <button type="button" class="btn ghost menu-toggle" @click="nav = true" aria-label="Open menu"><x-icon name="menu" style="width:18px;height:18px"/></button>
            <div class="crumbs">@if($ws)<span class="truncate" style="max-width:24ch;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $ws->name }}</span><span aria-hidden="true">/</span>@endif<b>{{ $title }}</b></div>
        </div>
        <div class="account" x-data="{ open: false }" @click.outside="open = false" style="position:relative">
            <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="true" aria-label="Account menu">
                <span class="hide-sm" style="color:var(--muted)">{{ $user->name }}</span><x-person :user="$user" :size="28"/>
            </button>
            <div class="menu right" x-show="open" x-cloak x-transition.origin.top.duration.180ms>
                <div class="meta">{{ $user->email }}</div>
                <a href="{{ route('profile') }}"><x-icon name="user" style="width:14px;height:14px"/> Your profile</a>
                <div class="sep"></div>
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit"><x-icon name="logout" style="width:14px;height:14px"/> Sign out</button></form>
            </div>
        </div>
    </header>

    <main class="sheet">
        <div class="canvas">
            @if ($ws && request()->routeIs('dashboard', 'pages', 'seo') && auth()->user()->can('workspace.manage') && ($off = \App\Support\Running::problem()))<p class="notice" role="status" style="margin-bottom:16px">{{ $off }}@if (app()->environment('local')) On this computer, open the start file of Page Studio again.@endif</p>@endif
            {{ $slot }}
        </div>
    </main>
</div>

<div x-data="{ msg: @js(session('status')), t: null }"
     x-init="if (msg) t = setTimeout(() => msg = null, 4000)"
     @notify.window="msg = $event.detail.message; clearTimeout(t); t = setTimeout(() => msg = null, 4000)">
    <div class="toast" role="status" x-show="msg" x-text="msg" x-cloak x-transition.origin.bottom.duration.300ms></div>
</div>
@livewireScripts
</body>
</html>
