@extends('layouts.public')
@section('title', 'Review request')
@section('content')
@php $M = fn($x) => \App\Support\Money::format($x); @endphp
<article class="card p-4 sm:p-5">
    <p class="text-sm text-gray-600">{{ $b->name }}</p>
    <h1 class="mt-1 text-xl font-semibold">Review your request</h1>
    <dl class="mt-4 space-y-1.5 text-sm">
        <div class="flex justify-between gap-3"><dt class="text-gray-600">Offer</dt><dd class="text-right">{{ $v->title }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-gray-600">Includes (per bundle)</dt><dd class="text-right">{{ collect($v->items)->map(fn($i) => $i['quantity'].'× '.$i['name'])->implode(', ') }}</dd></div>
        <div class="flex justify-between"><dt class="text-gray-600">Quantity</dt><dd>{{ $d['quantity'] }}</dd></div>
        <div class="flex justify-between font-semibold"><dt>Total to pay the shop</dt><dd>{{ $M($v->price * $d['quantity']) }}</dd></div>
        <div class="flex justify-between"><dt class="text-gray-600">Name</dt><dd>{{ $d['customer_name'] }}</dd></div>
        <div class="flex justify-between"><dt class="text-gray-600">Contact</dt><dd>{{ $d['customer_contact'] }}</dd></div>
        <div class="flex justify-between"><dt class="text-gray-600">Pickup at</dt><dd class="text-right">{{ $b->pickup_address }}</dd></div>
    </dl>
    <p class="mt-3 text-xs text-gray-500">This is a pickup request. Stock is held for you while the shop reviews it (up to {{ $b->pending_hours }} hours).</p>
    <form method="post" action="{{ route('public.submit', $offer->public_token) }}" class="mt-4 space-y-2" data-once>
        @csrf
        @foreach(['quantity', 'customer_name', 'customer_contact', 'submission_key', 'src'] as $f)
            <input type="hidden" name="{{ $f }}" value="{{ $d[$f] ?? '' }}">
        @endforeach
        @if(! empty($d['promo_consent']))<input type="hidden" name="promo_consent" value="1">@endif
        <input type="hidden" name="confirmed" value="1">
        <button class="btn btn-primary w-full">Submit request</button>
    </form>
    <a href="{{ route('public.offer', $offer->public_token) }}" class="btn mt-2 w-full">Change details</a>
</article>
@endsection
