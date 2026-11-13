@extends('layouts.guest')
@section('title', 'Set up your business')
@section('content')
<div class="card card-pad">
    <h1 class="h1 mb-1">Set up your business</h1>
    <p class="muted mb-4">One branch, prices in PHP. You can change these later in Settings.</p>
    <form method="post" action="{{ route('onboarding') }}" class="space-y-4" data-once>
        @csrf
        <div><label class="label" for="name">Business name</label><input class="input" id="name" name="name" value="{{ old('name') }}" required maxlength="120"></div>
        <div>
            <label class="label" for="timezone">Timezone</label>
            <select class="input" id="timezone" name="timezone">
                @foreach($timezones as $tz)<option @selected(old('timezone', 'Asia/Manila') === $tz)>{{ $tz }}</option>@endforeach
            </select>
        </div>
        <div><label class="label" for="pickup_address">Pickup address <span class="font-normal text-gray-500">(optional now)</span></label><input class="input" id="pickup_address" name="pickup_address" value="{{ old('pickup_address') }}"></div>
        <div><label class="label" for="pickup_instructions">Pickup instructions <span class="font-normal text-gray-500">(hours, landmarks, how to pay)</span></label><textarea class="input" id="pickup_instructions" name="pickup_instructions" rows="3">{{ old('pickup_instructions') }}</textarea></div>
        <button class="btn btn-primary w-full">Create business</button>
    </form>
    <form method="post" action="{{ route('logout') }}" class="mt-3">@csrf<button class="text-sm text-gray-600 underline">Sign out</button></form>
</div>
@endsection
