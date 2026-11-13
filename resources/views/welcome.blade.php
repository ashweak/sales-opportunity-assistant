<!DOCTYPE html>
<html lang="en" class="bg-white">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="text-gray-900 antialiased">
<header class="mx-auto flex max-w-5xl items-center justify-between px-4 py-5">
    <div class="flex items-center gap-2">
        <span class="grid h-9 w-9 place-items-center rounded-lg bg-indigo-600 text-sm font-bold text-white" aria-hidden="true">SO</span>
        <span class="font-semibold">{{ config('app.name') }}</span>
    </div>
    <nav class="flex gap-2"><a class="btn" href="{{ route('login') }}">Sign in</a><a class="btn btn-primary" href="{{ route('register') }}">Try the demo</a></nav>
</header>
<main class="mx-auto max-w-5xl px-4 pb-16">
    <section class="py-10 sm:py-16">
        <p class="badge badge-indigo mb-4">For small Philippine retailers</p>
        <h1 class="max-w-3xl text-3xl font-semibold tracking-tight sm:text-5xl">Turn your existing products into offers you can measure.</h1>
        <p class="mt-4 max-w-2xl text-lg text-gray-600">See which bundles you could sell today, check the margin before you post, share a pickup link or QR code, and track what actually got collected.</p>
        <div class="mt-6 flex flex-wrap gap-3"><a class="btn btn-primary" href="{{ route('register') }}">Start in test mode</a><a class="btn" href="{{ route('login') }}">I have an account</a></div>
    </section>
    <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach([
            ['1. Spot the opportunity', 'Rule-based bundle suggestions from your own pairings and stock — with the evidence shown.'],
            ['2. Check the numbers', 'Minimum price, contribution and margin are calculated before anything is published.'],
            ['3. Publish & share', 'Owner-approved offer page, link, QR code and a caption in English, Tagalog or Taglish.'],
            ['4. Track real results', 'Reserved stock, pickups, payments and returns feed a report of attributed sales.'],
        ] as [$h, $p])
            <div class="card card-pad"><h2 class="h2">{{ $h }}</h2><p class="muted mt-1">{{ $p }}</p></div>
        @endforeach
    </section>
    <p class="mt-10 text-xs text-gray-500">Prototype. Results depend on your products and data; increased income is not guaranteed. Customers pay the shop directly.</p>
</main>
</body>
</html>
