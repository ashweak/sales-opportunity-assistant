<!DOCTYPE html>
<html lang="en" class="h-full bg-gray-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full text-gray-900 antialiased">
@php
    $nav = [
        ['Overview', 'app.overview', 'app.overview', 'M3 12l9-9 9 9M5 10v10h14V10'],
        ['Opportunities Today', 'app.opportunities', 'app.opportunities*', 'M12 3v3m0 12v3m9-9h-3M6 12H3m15.4-6.4-2.1 2.1M7.7 16.3l-2.1 2.1m12.8 0-2.1-2.1M7.7 7.7 5.6 5.6'],
        ['Products', 'app.products.index', 'app.products*|app.import*|app.pairings*', 'M20 7 12 3 4 7v10l8 4 8-4V7zM4 7l8 4 8-4M12 11v10'],
        ['Stock', 'app.stock.index', 'app.stock*', 'M3 7h18M3 12h18M3 17h18'],
        ['Offers', 'app.offers.index', 'app.offers*', 'M7 7h.01M3 11l8.5 8.5a2 2 0 0 0 2.8 0l5.2-5.2a2 2 0 0 0 0-2.8L11 3H3v8z'],
        ['Orders', 'app.orders.index', 'app.orders*', 'M6 2h12l2 5H4l2-5zM4 7h16v13a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7zm5 4h6'],
    ];
    if (\App\Support\Tenant::can('view_costs')) $nav[] = ['Reports', 'app.reports', 'app.reports*', 'M4 20V10m6 10V4m6 16v-7m4 7H2'];
    if (\App\Support\Tenant::can('team')) $nav[] = ['Team', 'app.team', 'app.team*', 'M17 20v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2M10 10a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm11 10v-2a4 4 0 0 0-3-3.9M16 2.1a4 4 0 0 1 0 7.8'];
    if (\App\Support\Tenant::can('settings')) $nav[] = ['Settings', 'app.settings', 'app.settings*|app.activity*', 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm7.4-3a7.4 7.4 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7.6 7.6 0 0 0-2-1.2L14.5 3h-5l-.4 2.6a7.6 7.6 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7.4 7.4 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7.6 7.6 0 0 0 2 1.2l.4 2.6h5l.4-2.6a7.6 7.6 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2z'];
@endphp

@php
    $renderNav = function () use ($nav) {
        $html = '';
        foreach ($nav as [$label, $route, $pattern, $icon]) {
            $active = collect(explode('|', $pattern))->contains(fn ($p) => request()->routeIs($p));
            $html .= '<a href="'.e(route($route)).'" class="nav-link"'.($active ? ' aria-current="page"' : '').'>'
                .'<svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="'.$icon.'"/></svg>'
                .e($label).'</a>';
        }
        return $html;
    };
@endphp

<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded focus:bg-white focus:p-2">Skip to content</a>

{{-- Mobile drawer --}}
<div id="drawer" data-open="false" class="fixed inset-0 z-40 lg:hidden" role="dialog" aria-modal="true" aria-label="Navigation">
    <div class="absolute inset-0 bg-gray-900/40" data-drawer-close></div>
    <nav class="relative flex h-full w-72 max-w-[85%] flex-col gap-1 overflow-y-auto bg-white p-4 shadow-xl">
        <div class="mb-3 flex items-center justify-between">
            <span class="font-semibold">{{ $tenant->name }}</span>
            <button type="button" class="btn btn-sm" data-drawer-close>Close</button>
        </div>
        {!! $renderNav() !!}
    </nav>
</div>

<div class="flex min-h-full">
    <aside class="hidden w-64 shrink-0 border-r border-gray-200 bg-white lg:flex lg:flex-col">
        <div class="border-b border-gray-200 px-4 py-4">
            <div class="flex items-center gap-2">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-indigo-600 text-sm font-bold text-white" aria-hidden="true">SO</span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold">{{ $tenant->name }}</p>
                    <p class="text-xs text-gray-500">{{ ucfirst($role) }} · {{ $tenant->isLive() ? 'Live' : 'Test mode' }}</p>
                </div>
            </div>
            @if(isset($myBusinesses) && $myBusinesses->count() > 1)
                <form method="post" class="mt-3" onsubmit="this.action=this.querySelector('select').value">
                    @csrf
                    <label class="sr-only" for="biz">Switch business</label>
                    <select id="biz" class="input" onchange="this.form.requestSubmit()">
                        @foreach($myBusinesses as $mb)
                            <option value="{{ route('app.switch', $mb) }}" @selected($mb->id === $tenant->id)>{{ $mb->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>
        <nav class="flex flex-1 flex-col gap-1 p-3" aria-label="Main">{!! $renderNav() !!}</nav>
        <div class="border-t border-gray-200 p-3 text-sm">
            <a href="{{ route('app.security') }}" class="nav-link">Account security</a>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="nav-link w-full">Sign out</button></form>
        </div>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-30 flex items-center gap-3 border-b border-gray-200 bg-white/95 px-4 py-3 backdrop-blur lg:hidden">
            <button id="drawer-open" type="button" class="btn btn-sm" aria-controls="drawer" aria-expanded="false">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                Menu
            </button>
            <span class="truncate text-sm font-semibold">{{ $tenant->name }}</span>
        </header>

        @if($role === 'support')
            <div class="flex flex-wrap items-center gap-3 bg-amber-100 px-4 py-2 text-sm text-amber-900">
                <strong>Support access (read-only, logged).</strong>
                <form method="post" action="{{ route('admin.support.exit') }}">@csrf<button class="underline">Exit support view</button></form>
            </div>
        @endif
        @if(! $tenant->isLive())
            <div class="bg-indigo-50 px-4 py-2 text-xs text-indigo-900">Test mode — use fictional data only. Live use requires the launch gate in Settings.</div>
        @endif
        @if(! $tenant->accepting_orders)
            <div class="bg-red-50 px-4 py-2 text-sm text-red-800">Public requests are paused for all offers.</div>
        @endif

        <main id="main" class="mx-auto w-full max-w-6xl flex-1 px-4 py-5 sm:px-6 lg:py-8">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
