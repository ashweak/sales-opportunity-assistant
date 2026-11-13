@extends('layouts.app')
@section('title', 'Overview')
@section('content')
<div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="h1">Overview</h1>
        <p class="muted">{{ now($b->timezone)->format('l, M j') }} · {{ $b->timezone }}</p>
    </div>
    @cap('draft_offers')<a href="{{ route('app.opportunities') }}" class="btn btn-primary">What could I sell today?</a>@endcap
</div>

@if(collect($setup)->contains(fn($s) => ! $s[1]))
<section class="card card-pad mb-6" aria-labelledby="setup-h">
    <h2 id="setup-h" class="h2 mb-3">Getting started</h2>
    <ol class="space-y-2">
        @foreach($setup as [$label, $done, $url])
            <li class="flex items-center gap-3 text-sm">
                <span class="badge {{ $done ? 'badge-green' : 'badge-gray' }}">{{ $done ? 'Done' : 'To do' }}</span>
                <a href="{{ $url }}" class="{{ $done ? 'text-gray-500' : 'font-medium text-indigo-700 underline' }}">{{ $label }}</a>
            </li>
        @endforeach
    </ol>
</section>
@endif

<div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <a href="{{ route('app.orders.index') }}" class="card card-pad hover:border-indigo-300"><p class="muted">Pending requests</p><p class="stat">{{ $pending->count() }}</p></a>
    <a href="{{ route('app.orders.index') }}" class="card card-pad hover:border-indigo-300"><p class="muted">Awaiting pickup</p><p class="stat">{{ $awaiting->count() }}</p></a>
    <a href="{{ route('app.stock.index') }}" class="card card-pad hover:border-indigo-300"><p class="muted">Stock needing confirmation</p><p class="stat">{{ $staleStock }}</p></a>
    <a href="{{ route('app.offers.index', ['status' => 'published']) }}" class="card card-pad hover:border-indigo-300"><p class="muted">Live offers</p><p class="stat">{{ $live }}</p></a>
</div>

@if($summary)
<section class="card card-pad mb-6" aria-labelledby="money-h">
    <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="money-h" class="h2">This month's completed offer sales</h2>
        <p class="text-xs text-gray-500">{{ $lf->format('M j') }} – {{ $lt->format('M j, Y') }} · completed orders only · attributed, not incremental</p>
    </div>
    <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div><dt class="muted">Net sales</dt><dd class="stat">@money($summary['net_sales'])</dd></div>
        <div><dt class="muted">Est. contribution</dt><dd class="stat {{ $summary['contribution'] < 0 ? 'text-red-700' : '' }}">@money($summary['contribution'])</dd><dd class="text-xs text-gray-500">before overhead</dd></div>
        <div><dt class="muted">Completed orders</dt><dd class="stat">{{ $summary['completed_orders'] }}</dd></div>
        <div><dt class="muted">Cash collected</dt><dd class="stat">@money($summary['cash_collected'])</dd><dd class="text-xs text-gray-500">verified payments − refunds</dd></div>
    </dl>
    <a class="mt-3 inline-block text-sm text-indigo-700 underline" href="{{ route('app.reports') }}">Full report</a>
</section>
@endif

<div class="grid gap-6 lg:grid-cols-2">
    <section class="card" aria-labelledby="pending-h">
        <h2 id="pending-h" class="h2 border-b border-gray-100 px-4 py-3">Pending requests</h2>
        <ul class="divide-y divide-gray-100">
            @forelse($pending as $o)
                <li><a href="{{ route('app.orders.show', $o) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span><span class="font-medium">{{ $o->reference }}</span> · {{ $o->customer_name }}<br><span class="text-xs text-gray-500">{{ $o->offer?->title }} × {{ $o->quantity }}</span></span>
                    <span class="text-right text-xs text-gray-600">Confirm by<br>{{ $b->local($o->pending_expires_at, 'M j g:i A') }}</span>
                </a></li>
            @empty
                <li class="px-4 py-6 text-sm text-gray-500">No pending requests.</li>
            @endforelse
        </ul>
    </section>
    <section class="card" aria-labelledby="pickup-h">
        <h2 id="pickup-h" class="h2 border-b border-gray-100 px-4 py-3">Awaiting pickup</h2>
        <ul class="divide-y divide-gray-100">
            @forelse($awaiting as $o)
                <li><a href="{{ route('app.orders.show', $o) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span><span class="font-medium">{{ $o->reference }}</span> · {{ $o->customer_name }}<br>@include('partials.order-status', ['order' => $o])</span>
                    <span class="text-right text-xs text-gray-600">Pickup by<br>{{ $b->local($o->pickup_deadline, 'M j g:i A') }}</span>
                </a></li>
            @empty
                <li class="px-4 py-6 text-sm text-gray-500">Nothing awaiting pickup.</li>
            @endforelse
        </ul>
    </section>
</div>

@if($lowStock->count() || $missingCost)
<section class="card card-pad mt-6" aria-labelledby="warn-h">
    <h2 id="warn-h" class="h2 mb-2">Stock warnings</h2>
    @if($missingCost)<p class="text-sm"><span class="badge badge-red">Cost missing</span> {{ $missingCost }} active product(s) have no cost and cannot be used in offers. <a class="text-indigo-700 underline" href="{{ route('app.products.index', ['filter' => 'missing_cost']) }}">Fix</a></p>@endif
    <ul class="mt-2 space-y-1 text-sm">
        @foreach($lowStock as $s)
            <li><span class="badge badge-amber">Low</span> {{ $s->product->name }} — {{ $s->available() }} free ({{ $s->reserved }} reserved)</li>
        @endforeach
    </ul>
</section>
@endif
@endsection
