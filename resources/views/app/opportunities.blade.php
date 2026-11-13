@extends('layouts.app')
@section('title', 'Opportunities Today')
@section('content')
<div class="mb-4">
    <h1 class="h1">Opportunities Today</h1>
    <p class="muted">What could you sell today, and would the offer be worthwhile? Suggestions come from your approved pairings, category mappings and stock — never invented demand.</p>
</div>

<div class="card card-pad mb-5 text-sm">
    <p class="font-medium">Data used</p>
    <ul class="mt-1 space-y-1 text-gray-700">
        @if($history['complete'])
            <li><span class="badge badge-green">Complete</span> Sales recorded since {{ $history['started_on']->format('M j, Y') }}. Trend window: last {{ $history['window_days'] }} days.</li>
        @else
            <li><span class="badge badge-amber">Insufficient history</span>
                {{ $history['started_on'] ? $history['days_recorded'].' of '.$history['window_days'].' days of complete sales recorded.' : 'You have not confirmed when complete sales recording started (Settings → Data rules).' }}
                Slow-mover and bestseller claims are suppressed.</li>
        @endif
        <li>Margin floor {{ \App\Support\Money::pct($b->margin_floor_bps) }} · payment fee {{ \App\Support\Money::pct($b->payment_fee_bps) }} · packaging @money($b->packaging_cost) per bundle · default discount {{ \App\Support\Money::pct($b->default_discount_bps) }}</li>
    </ul>
</div>

@forelse($items as $op)
    @php $e = $op['eval']; @endphp
    <article class="card mb-4 overflow-hidden">
        <div class="flex flex-col gap-4 p-4 sm:flex-row sm:p-5">
            <div class="flex shrink-0 gap-2">
                @foreach($op['lines'] as $l)
                    <div class="grid h-16 w-16 place-items-center overflow-hidden rounded-lg bg-gray-100 text-center text-xs text-gray-600">
                        @if($l['product']->imageUrl())<img src="{{ $l['product']->imageUrl() }}" alt="{{ $l['product']->name }}" class="h-full w-full object-cover">
                        @else<span class="px-1">{{ \Illuminate\Support\Str::limit($l['product']->name, 18) }}</span>@endif
                    </div>
                @endforeach
            </div>
            <div class="min-w-0 flex-1">
                <h2 class="h2">{{ collect($op['lines'])->map(fn($l) => ($l['quantity'] > 1 ? $l['quantity'].'× ' : '').$l['product']->name)->implode(' + ') }}</h2>
                <p class="text-xs text-gray-500">{{ $op['basis'] }}</p>
                <ul class="mt-2 list-disc space-y-0.5 pl-5 text-sm text-gray-700">
                    @foreach($op['reasons'] as $r)<li>{{ $r }}</li>@endforeach
                </ul>
                <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-4">
                    <div><dt class="text-gray-500">Regular total</dt><dd>@money($e['list_total'])</dd></div>
                    <div><dt class="text-gray-500">Proposed price</dt><dd class="font-semibold">{{ $e['price'] !== null ? \App\Support\Money::format($e['price']) : '—' }}</dd></div>
                    @cap('view_costs')
                        <div><dt class="text-gray-500">Minimum price</dt><dd>{{ $e['min_price'] !== null ? \App\Support\Money::format($e['min_price']) : '—' }}</dd></div>
                        <div><dt class="text-gray-500">Est. contribution / bundle</dt><dd>{{ $e['contribution'] !== null ? \App\Support\Money::format($e['contribution']) : '—' }} @if($e['margin_bps'] !== null)<span class="text-gray-500">({{ \App\Support\Money::pct($e['margin_bps']) }})</span>@endif</dd></div>
                    @endcap
                    <div><dt class="text-gray-500">Bundles possible</dt><dd>{{ $e['capacity'] }}</dd></div>
                    <div class="col-span-2 sm:col-span-3"><dt class="text-gray-500">Stock freshness</dt>
                        <dd>@if($e['stale_stock'])<span class="badge badge-amber">Needs confirmation</span> {{ implode(', ', $e['stale_stock']) }}@else<span class="badge badge-green">Confirmed</span> {{ $op['evidence']['freshness'] ? $op['evidence']['freshness']->diffForHumans() : '' }}@endif</dd></div>
                </dl>
                @if($e['missing_cost'])<p class="mt-2 text-sm text-red-700"><span class="badge badge-red">Cost missing</span> {{ implode(', ', $e['missing_cost']) }} — add costs before this can be published.</p>@endif
                <p class="mt-2 text-xs text-gray-500">Assumptions: costs as recorded, packaging per bundle, fee rate above; excludes tax and overhead. Contribution is an estimate, not profit.</p>
            </div>
        </div>
        @cap('draft_offers')
        <div class="flex flex-wrap items-center gap-2 border-t border-gray-100 bg-gray-50 px-4 py-3">
            <form method="post" action="{{ route('app.opportunities.review') }}">
                @csrf <input type="hidden" name="key" value="{{ $op['key'] }}"><input type="hidden" name="reason" value="{{ $op['basis'] }}">
                <button class="btn btn-primary">Review offer</button>
            </form>
            <form method="post" action="{{ route('app.opportunities.dismiss') }}" class="flex items-center gap-2">
                @csrf <input type="hidden" name="key" value="{{ $op['key'] }}">
                <label class="sr-only" for="dr-{{ $loop->index }}">Dismiss reason</label>
                <select id="dr-{{ $loop->index }}" name="reason" class="input w-auto py-1.5">
                    <option value="not_now">Not now</option><option value="not_compatible">Not compatible</option>
                    <option value="price_not_right">Price not right</option><option value="stock_wrong">Stock is wrong</option><option value="other">Other</option>
                </select>
                <button class="btn">Dismiss</button>
            </form>
        </div>
        @endcap
    </article>
@empty
    <div class="card card-pad text-sm text-gray-700">
        <p class="font-medium">No suggestions right now.</p>
        <p class="mt-1">Suggestions need active products with costs, free stock, and at least one approved pairing or category mapping. Quantity bundles appear for products with 4+ free units.</p>
        <div class="mt-3 flex flex-wrap gap-2"><a class="btn" href="{{ route('app.pairings') }}">Approve pairings</a><a class="btn" href="{{ route('app.offers.create') }}">Build an offer manually</a></div>
    </div>
@endforelse
@endsection
