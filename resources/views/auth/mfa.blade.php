@extends('layouts.guest')
@section('title', 'Verification code')
@section('content')
<div class="card card-pad">
    <h1 class="h1 mb-1">Enter your verification code</h1>
    <p class="muted mb-4">Open your authenticator app and enter the 6-digit code.</p>
    <form method="post" action="{{ route('mfa.challenge') }}" class="space-y-4">
        @csrf
        <div><label class="label" for="code">Code</label><input class="input text-center text-lg tracking-widest" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus></div>
        <button class="btn btn-primary w-full">Verify</button>
    </form>
    <form method="post" action="{{ route('logout') }}" class="mt-3">@csrf<button class="text-sm text-gray-600 underline">Sign out</button></form>
</div>
@endsection
