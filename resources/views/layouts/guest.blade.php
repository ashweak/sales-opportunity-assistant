<!DOCTYPE html>
<html lang="en" class="h-full bg-gray-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full flex-col items-center justify-center px-4 py-10 text-gray-900 antialiased">
    <a href="{{ route('home') }}" class="mb-6 flex items-center gap-2">
        <span class="grid h-9 w-9 place-items-center rounded-lg bg-indigo-600 text-sm font-bold text-white" aria-hidden="true">SO</span>
        <span class="font-semibold">{{ config('app.name') }}</span>
    </a>
    <main class="w-full @yield('width', 'max-w-md')">
        @include('partials.flash')
        @yield('content')
    </main>
</body>
</html>
