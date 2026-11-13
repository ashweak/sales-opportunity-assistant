@extends('layouts.app')
@section('title', 'Account security')
@section('content')
<h1 class="h1 mb-5">Account security</h1>
<div class="grid gap-6 lg:grid-cols-2">
    <section class="card card-pad">
        <h2 class="h2 mb-2">Two-step verification</h2>
        @if($user->hasMfa())
            <p class="text-sm"><span class="badge badge-green">On</span> since {{ $user->mfa_enabled_at->format('M j, Y') }}</p>
            <form method="post" action="{{ route('app.security.mfa.disable') }}" class="mt-4 space-y-2">
                @csrf
                <label class="label" for="pw">Confirm password to turn off</label><input class="input" id="pw" type="password" name="password" required autocomplete="current-password">
                <button class="btn btn-danger">Turn off</button>
            </form>
        @else
            <p class="muted mb-3">Required for owners before live use. Scan with an authenticator app (Google Authenticator, Microsoft Authenticator, 2FAS…).</p>
            <div class="flex flex-wrap items-start gap-4">
                <div class="h-44 w-44 rounded-lg border border-gray-200 p-1" data-qr="{{ $uri }}" data-qr-label="Authenticator setup QR code"></div>
                <div class="text-sm"><p class="text-gray-600">Or enter this key:</p><code class="break-all font-mono text-xs">{{ chunk_split($secret, 4, ' ') }}</code></div>
            </div>
            <form method="post" action="{{ route('app.security.mfa') }}" class="mt-4 flex flex-wrap items-end gap-2">
                @csrf
                <div><label class="label" for="code">6-digit code</label><input class="input w-40" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required></div>
                <button class="btn btn-primary">Turn on</button>
            </form>
        @endif
    </section>
    <section class="card card-pad">
        <h2 class="h2 mb-2">Sessions</h2>
        <ul class="mb-3 space-y-1 text-sm">
            @foreach($sessions as $s)
                <li>{{ \Illuminate\Support\Str::limit($s->user_agent, 60) }} · {{ \Carbon\Carbon::createFromTimestamp($s->last_activity)->diffForHumans() }} @if($s->id === session()->getId())<span class="badge badge-green">This device</span>@endif</li>
            @endforeach
        </ul>
        <form method="post" action="{{ route('app.security.sessions') }}" class="space-y-2">
            @csrf
            <label class="label" for="pw2">Confirm password</label><input class="input" id="pw2" type="password" name="password" required autocomplete="current-password">
            <button class="btn">Sign out all other sessions</button>
        </form>
    </section>
</div>
@endsection
