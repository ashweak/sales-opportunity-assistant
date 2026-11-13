@extends('layouts.guest')
@section('title', 'Create account')
@section('content')
<div class="card card-pad">
    <h1 class="h1 mb-1">Create your account</h1>
    <p class="muted mb-4">You'll start in test mode with fictional data.</p>
    <form method="post" action="{{ route('register') }}" class="space-y-4" data-once>
        @csrf
        <div><label class="label" for="name">Your name</label><input class="input" id="name" name="name" value="{{ old('name') }}" required autocomplete="name"></div>
        <div><label class="label" for="email">Email</label><input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username"></div>
        <div><label class="label" for="password">Password</label><input class="input" id="password" type="password" name="password" required autocomplete="new-password" aria-describedby="pw-help"><p id="pw-help" class="mt-1 text-xs text-gray-500">At least 10 characters with letters and numbers.</p></div>
        <div><label class="label" for="password_confirmation">Confirm password</label><input class="input" id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"></div>
        <button class="btn btn-primary w-full" type="submit">Create account</button>
    </form>
    <p class="muted mt-4">Already registered? <a class="font-medium text-indigo-700 underline" href="{{ route('login') }}">Sign in</a></p>
</div>
@endsection
