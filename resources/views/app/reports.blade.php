@extends('layouts.app')
@section('title', 'Reports')
@section('content')
@php $M = fn($v) => \App\Support\Money::format($v); $s = $summary; @endphp
<div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="h1">Reports</h1><p class="muted">{{ $label }} ({{ $b->timezone }}) · cutoff {{ now($b->timezone)->format('M j, Y g:i A') }}</p></div>
    <form method="get" class="flex flex-wrap items-end gap-2">
        <div><label class="label" for="from">From</label><input class="input" type="date" id="from" name="from" value="{{ $lf->format('Y-m-d') }}"></div>
        <div><label class="label" for="to">To</label><input class="input" type="date" id="to" name="to" value="{{ $lt->format('Y-m-d') }}"></div>
        <button class="btn">Apply</button>
    </form>
</div>

<div class="card card-pad mb-6 text-sm text-gray-800"><p>{{ $narrative }}</p></div>

<div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="card card-pad"><p class="muted">Offer-linked net sales</p><p class="stat">{{ $M($s['net_sales']) }}</p><p class="text-xs text-gray-500">completed − refunds</p></div>
    <div class="card card-pad"><p class="muted">Est. contribution</p><p class="stat {{ $s['contribution'] < 0 ? 'text-red-700' : '' }}">{{ $M($s['contribution']) }}</p><p class="text-xs text-gray-500">before overhead & tax</p></div>
    <div class="card card-pad"><p class="muted">Cash collected</p><p class="stat">{{ $M($s['cash_collected']) }}</p><p class="text-xs text-gray-500">verified payments − refunds, by payment date</p></div>
    <div class="card card-pad"><p class="muted">Stock moved</p><p class="stat">{{ $s['units_moved'] }}</p><p class="text-xs text-gray-500">units fulfilled − restocked</p></div>
</div>

<div class="grid gap-6 lg:grid-cols-2">
    <section class="card card-pad">
        <h2 class="h2 mb-3">How contribution is calculated</h2>
        <dl class="space-y-1.5 text-sm">
            <div class="flex justify-between"><dt>Completed sales ({{ $s['completed_orders'] }} orders)</dt><dd class="tabular-nums">{{ $M($s['gross_sales']) }}</dd></div>
            <div class="flex justify-between"><dt>− Recorded refunds</dt><dd class="tabular-nums">{{ $M($s['refunds']) }}</dd></div>
            <div class="flex justify-between border-t border-gray-100 pt-1"><dt class="font-medium">= Net sales</dt><dd class="tabular-nums font-medium">{{ $M($s['net_sales']) }}</dd></div>
            <div class="flex justify-between"><dt>− Product cost consumed (after restocks)</dt><dd class="tabular-nums">{{ $M($s['consumed_cost']) }}</dd></div>
            <div class="flex justify-between"><dt>− Payment fees (estimated)</dt><dd class="tabular-nums">{{ $M($s['fees']) }}</dd></div>
            <div class="flex justify-between"><dt>− Packaging / fixed per bundle</dt><dd class="tabular-nums">{{ $M($s['fixed_costs']) }}</dd></div>
            <div class="flex justify-between"><dt>− Non-recoverable return costs</dt><dd class="tabular-nums">{{ $M($s['non_recoverable']) }}</dd></div>
            <div class="flex justify-between border-t border-gray-100 pt-1"><dt class="font-medium">= Estimated contribution</dt><dd class="tabular-nums font-medium">{{ $M($s['contribution']) }}</dd></div>
        </dl>
        <p class="mt-3 text-xs text-gray-500">Uses cost snapshots taken when each order was submitted. Not net profit. Attributed to offers, not proven incremental.</p>
    </section>
    <section class="card card-pad">
        <h2 class="h2 mb-3">Requests & activity</h2>
        <dl class="space-y-1.5 text-sm">
            <div class="flex justify-between"><dt>Requests submitted in period</dt><dd>{{ $s['submitted'] }}</dd></div>
            <div class="flex justify-between"><dt>…of which completed</dt><dd>{{ $s['cohort_completed'] }}</dd></div>
            <div class="flex justify-between"><dt>Request completion rate</dt><dd>{{ $s['completion_rate_bps'] !== null ? \App\Support\Money::pct($s['completion_rate_bps']) : '—' }}</dd></div>
            <div class="flex justify-between"><dt>Average completed order value</dt><dd>{{ $s['order_value'] !== null ? $M($s['order_value']) : '—' }}</dd></div>
            <div class="flex justify-between"><dt>Offer page visits (approx.)</dt><dd>{{ $s['page_views'] }}</dd></div>
        </dl>
        <p class="mt-3 text-xs text-gray-500">Visits are counted once per browser session; they are not unique people.</p>
        @if($s['unpaid_completed']->count())
            <h3 class="mb-1 mt-4 text-sm font-semibold text-red-800">Completed but not fully paid</h3>
            <ul class="text-sm">@foreach($s['unpaid_completed'] as $o)<li><a class="text-indigo-700 underline" href="{{ route('app.orders.show', $o) }}">{{ $o->reference }}</a> · {{ $M($o->total - $o->amount_paid) }} outstanding</li>@endforeach</ul>
        @endif
    </section>
</div>

<h2 class="h2 mb-2 mt-8">By offer</h2>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Offer</th><th class="text-right">Visits</th><th class="text-right">Requests</th><th class="text-right">Completed</th><th class="text-right">Net sales</th><th class="text-right">Est. contribution</th><th>Sources (visits / requests)</th></tr></thead>
        <tbody>
        @forelse($offers as $row)
            <tr>
                <td><a class="text-indigo-700 underline" href="{{ route('app.offers.show', $row['offer']) }}">{{ $row['offer']->title }}</a> @include('partials.offer-status', ['offer' => $row['offer']])</td>
                <td class="text-right">{{ $row['s']['page_views'] }}</td><td class="text-right">{{ $row['s']['submitted'] }}</td><td class="text-right">{{ $row['s']['completed_orders'] }}</td>
                <td class="text-right tabular-nums">{{ $M($row['s']['net_sales']) }}</td>
                <td class="text-right tabular-nums {{ $row['s']['contribution'] < 0 ? 'text-red-700' : '' }}">{{ $M($row['s']['contribution']) }}</td>
                <td class="text-xs text-gray-600">@foreach($row['sources'] as $src => $c){{ $src }}: {{ $c['view'] ?? 0 }}/{{ $c['submit'] ?? 0 }}@if(! $loop->last), @endif @endforeach</td>
            </tr>
        @empty <tr><td colspan="7" class="py-6 text-center text-gray-500">No offer activity in this period.</td></tr> @endforelse
        </tbody>
    </table>
</div>

@cap('export')
<div class="mt-6 flex flex-wrap gap-2">
    <a class="btn" href="{{ route('app.export', 'orders') }}">Export orders CSV</a>
    <a class="btn" href="{{ route('app.export', 'products') }}">Export products CSV</a>
    <a class="btn" href="{{ route('app.export', 'movements') }}">Export stock movements CSV</a>
</div>
@endcap
@endsection
