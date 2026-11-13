@extends('layouts.public')
@section('title', 'Request '.$order->reference)
@section('content')
@php
    $M = fn($x) => \App\Support\Money::format($x);
    $msg = [
        'pending' => ['Request received — pending', 'The shop has not confirmed yet. They will confirm by '.$b->local($order->pending_expires_at).'. If not confirmed by then, the request expires.', 'badge-amber'],
        'confirmed' => ['Confirmed', 'Please pick up by '.$b->local($order->pickup_deadline).'.', 'badge-blue'],
        'preparing' => ['Being prepared', 'Please pick up by '.$b->local($order->pickup_deadline).'.', 'badge-blue'],
        'ready' => ['Ready for pickup', 'Please pick up by '.$b->local($order->pickup_deadline).'.', 'badge-indigo'],
        'completed' => ['Collected', 'Thank you!', 'badge-green'],
        'declined' => ['Declined by the shop', 'This request was not accepted.', 'badge-gray'],
        'cancelled' => ['Cancelled', 'This order was cancelled.', 'badge-gray'],
        'expired' => ['Expired', 'The shop did not confirm in time.', 'badge-gray'],
    ][$order->status];
@endphp
@if(session('just_submitted'))
    <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
        Your request was submitted but is <strong>not confirmed yet</strong>. Save or bookmark this page — it's your private receipt link.
    </div>
@endif
<article class="card p-4 sm:p-5">
    <p class="text-sm text-gray-600">{{ $b->name }}</p>
    <h1 class="mt-1 text-xl font-semibold">Request {{ $order->reference }}</h1>
    <p class="mt-2"><span class="badge {{ $msg[2] }}">{{ $msg[0] }}</span></p>
    <p class="mt-2 text-sm text-gray-700">{{ $msg[1] }}</p>

    <dl class="mt-4 space-y-1 text-sm">
        <div class="flex justify-between"><dt class="text-gray-600">Offer</dt><dd>{{ $v?->title }}</dd></div>
        <div class="flex justify-between"><dt class="text-gray-600">Bundles</dt><dd>{{ $order->quantity }} × {{ $M($order->unit_price) }}</dd></div>
        <div class="flex justify-between font-semibold"><dt>Total</dt><dd>{{ $M($order->total) }}</dd></div>
        <div class="flex justify-between"><dt class="text-gray-600">Submitted</dt><dd>{{ $b->local($order->created_at) }}</dd></div>
    </dl>
    <h2 class="mb-1 mt-4 text-sm font-semibold">Includes</h2>
    <ul class="text-sm text-gray-700">@foreach($order->items as $it)<li>{{ $it->quantity }} × {{ $it->name }}</li>@endforeach</ul>

    <div class="mt-4 rounded-lg bg-gray-50 p-3 text-sm">
        <p><span class="font-medium">Pickup:</span> {{ $b->pickup_address }}</p>
        <p class="mt-1 whitespace-pre-line text-gray-700">{{ $b->pickup_instructions }}</p>
        <p class="mt-2 text-gray-700">Pay the shop directly. Need to cancel or change something? Contact {{ $b->name }} and mention {{ $order->reference }}.</p>
    </div>
    <button type="button" class="btn mt-4 w-full" data-copy-text="{{ route('public.receipt', $token) }}">Copy receipt link</button>
</article>
@endsection
