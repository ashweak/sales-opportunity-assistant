<!DOCTYPE html>
<html lang="en" class="bg-gray-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Offer')</title>
    <meta name="robots" content="noindex">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen text-gray-900 antialiased">
    @if(isset($b) && ! $b->isLive())
        <div class="bg-amber-100 px-4 py-2 text-center text-xs font-medium text-amber-900">Demo page — fictional shop. Requests here are not real orders.</div>
    @endif
    <main class="mx-auto w-full max-w-lg px-4 py-6">
        @yield('content')
    </main>
    <footer class="pb-8 text-center text-xs text-gray-500">Pickup request page · Payment is arranged directly with the shop.</footer>
</body>
</html>
