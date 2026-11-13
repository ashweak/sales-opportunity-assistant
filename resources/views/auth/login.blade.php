@extends('layouts.guest')
@section('title', 'Sign in')
@section('content')
<div class="card card-pad">
    <h1 class="h1 mb-4">Sign in</h1>
    <form method="post" action="{{ route('login') }}" class="space-y-4" data-once>
        @csrf
        <div>
            <label class="label" for="email">Email</label>
            <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" autofocus>
        </div>
        <div>
            <label class="label" for="password">Password</label>
            <input class="input" id="password" type="password" name="password" required autocomplete="current-password">
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
        <button class="btn btn-primary w-full" type="submit">Sign in</button>
    </form>
    <p class="muted mt-4">New here? <a class="font-medium text-indigo-700 underline" href="{{ route('register') }}">Create an account</a></p>
</div>
@endsection
