@extends('layouts.public')
@section('title', $v->title.' · '.$b->name)
@section('content')
@php $M = fn($x) => \App\Support\Money::format($x); @endphp
<p class="mb-2 text-sm font-medium text-gray-600">{{ $b->name }}</p>
<article class="card overflow-hidden">
    <div class="flex gap-2 overflow-x-auto bg-gray-100 p-3">
        @foreach($v->items as $it)
            <figure class="w-28 shrink-0 text-center">
                <div class="grid h-28 w-28 place-items-center overflow-hidden rounded-lg bg-white text-xs text-gray-500">
                    @if(! empty($it['image']))<img src="{{ asset('storage/'.$it['image']) }}" alt="{{ $it['name'] }}" class="h-full w-full object-cover">@else{{ $it['name'] }}@endif
                </div>
                <figcaption class="mt-1 text-xs">{{ $it['quantity'] }} × {{ $it['name'] }}</figcaption>
            </figure>
        @endforeach
    </div>
    <div class="p-4 sm:p-5">
        <h1 class="text-xl font-semibold">{{ $v->title }}</h1>
        <ul class="mt-2 space-y-0.5 text-sm text-gray-700">@foreach($v->items as $it)<li>{{ $it['quantity'] }} × {{ $it['name'] }}</li>@endforeach</ul>
        <p class="mt-3 text-3xl font-semibold text-indigo-700">{{ $M($v->price) }} <span class="text-sm font-normal text-gray-600">per bundle</span></p>
        @if($v->list_total > $v->price)<p class="text-sm text-gray-500">Regular total {{ $M($v->list_total) }}</p>@endif
        @if($v->caption)<p class="mt-3 whitespace-pre-line text-sm text-gray-800">{{ $v->caption }}</p>@endif

        <dl class="mt-4 space-y-1 rounded-lg bg-gray-50 p-3 text-sm">
            <div><dt class="inline font-medium">Valid:</dt> <dd class="inline">{{ $b->local($v->starts_at, 'M j, g:i A') }} – {{ $b->local($v->ends_at, 'M j, g:i A') }}</dd></div>
            <div><dt class="inline font-medium">Pickup:</dt> <dd class="inline">{{ $b->pickup_address }}</dd></div>
            <div><dt class="sr-only">Instructions</dt><dd class="whitespace-pre-line text-gray-700">{{ $b->pickup_instructions }}@if($v->pickup_note)

{{ $v->pickup_note }}@endif</dd></div>
            <div><dt class="inline font-medium">Payment:</dt> <dd class="inline">Pay the shop directly as instructed. This page does not take payments.</dd></div>
        </dl>
    </div>
</article>

<section class="card mt-4 p-4 sm:p-5" aria-labelledby="req-h">
    @if($state === 'open')
        <h2 id="req-h" class="h2">Request for pickup</h2>
        <p class="mb-3 text-sm text-gray-600">{{ $available }} bundle(s) available. The shop confirms your request within {{ $b->pending_hours }} hours.</p>
        @include('partials.flash')
        <form method="post" action="{{ route('public.submit', $offer->public_token) }}" class="space-y-3" data-once>
            @csrf
            <input type="hidden" name="submission_key" value="{{ old('submission_key', $submissionKey) }}">
            <input type="hidden" name="src" value="{{ $src }}">
            <div class="absolute -left-[9999px]" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
            <div><label class="label" for="qty">Quantity</label>
                <select class="input" id="qty" name="quantity">@for($i = 1; $i <= min(10, $available); $i++)<option value="{{ $i }}" @selected(old('quantity') == $i)>{{ $i }} — {{ $M($v->price * $i) }}</option>@endfor</select></div>
            <div><label class="label" for="cn">Your name</label><input class="input" id="cn" name="customer_name" value="{{ old('customer_name') }}" required maxlength="80" autocomplete="name"></div>
            <div><label class="label" for="cc">Mobile number or email</label><input class="input" id="cc" name="customer_contact" value="{{ old('customer_contact') }}" required maxlength="80" autocomplete="tel" aria-describedby="cc-h">
                <p id="cc-h" class="mt-1 text-xs text-gray-500">Used only to arrange this pickup.</p></div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="promo_consent" value="1" class="mt-1" @checked(old('promo_consent'))> <span>Optional: the shop may contact me about future offers.</span></label>
            <p class="text-xs text-gray-500">By submitting you request a pickup order. It is pending until the shop confirms it.</p>
            <button class="btn btn-primary w-full" type="submit">Review &amp; submit request</button>
        </form>
    @else
        <h2 id="req-h" class="h2">{{ ['paused' => 'Requests are paused', 'ended' => 'This offer has ended', 'upcoming' => 'This offer has not started yet', 'unavailable' => 'Currently unavailable'][$state] }}</h2>
        <p class="mt-1 text-sm text-gray-600">
            @if($state === 'upcoming') It opens {{ $b->local($v->starts_at) }}.
            @elseif($state === 'unavailable') All available bundles have been requested.
            @else Please contact {{ $b->name }} directly. @endif
        </p>
    @endif
</section>
@endsection
