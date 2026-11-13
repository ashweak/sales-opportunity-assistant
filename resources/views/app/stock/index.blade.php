@extends('layouts.app')
@section('title', 'Stock')
@section('content')
<div class="mb-4"><h1 class="h1">Stock</h1><p class="muted">Free = on hand − reserved for orders. Record receipts and sales made outside offers so numbers stay true.</p></div>

@cap('catalog')
<form method="post" action="{{ route('app.stock.store') }}" class="card card-pad mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1.3fr_0.8fr_2fr_auto] lg:items-end" data-once>
    @csrf
    <div><label class="label" for="sp">Product</label>
        <select class="input" id="sp" name="product_id" required><option value="">Choose…</option>
            @foreach(\App\Models\Product::where('active', true)->orderBy('name')->get() as $p)<option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>{{ $p->name }} ({{ $p->sku }})</option>@endforeach
        </select></div>
    <div><label class="label" for="st">Type</label>
        <select class="input" id="st" name="type">
            <option value="receipt">Receipt (stock in)</option>
            <option value="external_sale">Sale outside offers</option>
            <option value="opening">Opening stock (once)</option>
        </select></div>
    <div><label class="label" for="sq">Quantity</label><input class="input" id="sq" name="quantity" type="number" min="1" required></div>
    <div><label class="label" for="sr">Note</label><input class="input" id="sr" name="reason" maxlength="200" placeholder="Supplier, receipt no., channel…"></div>
    <button class="btn btn-primary">Record</button>
</form>
@endcap

<form method="post" action="{{ route('app.stock.confirm') }}" id="confirm-form">@csrf</form>
<div class="mb-3 flex flex-wrap items-center justify-between gap-2">
    <form method="get" class="flex gap-2"><label class="sr-only" for="q">Search</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="Search"><button class="btn">Search</button></form>
    @cap('catalog')<button form="confirm-form" class="btn">Confirm counts for selected</button>@endcap
</div>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr>@cap('catalog')<th><span class="sr-only">Select</span></th>@endcap<th>Product</th><th class="text-right">On hand</th><th class="text-right">Reserved</th><th class="text-right">Free</th><th>Last confirmed</th><th></th></tr></thead>
        <tbody>
        @foreach($products as $p)
            @php $s = $p->stock; $stale = ! $s?->confirmed_at || $s->confirmed_at->lt($staleCutoff); @endphp
            <tr>
                @cap('catalog')<td><input type="checkbox" form="confirm-form" name="product_ids[]" value="{{ $p->id }}" aria-label="Select {{ $p->name }}" @checked($stale)></td>@endcap
                <td><span class="font-medium">{{ $p->name }}</span><br><span class="text-xs text-gray-500">{{ $p->sku }}</span></td>
                <td class="text-right tabular-nums">{{ $s->on_hand ?? 0 }}</td>
                <td class="text-right tabular-nums">{{ $s->reserved ?? 0 }}</td>
                <td class="text-right font-medium tabular-nums">{{ $s?->available() ?? 0 }}</td>
                <td>@if($stale)<span class="badge badge-amber">Needs confirmation</span>@else<span class="badge badge-green">OK</span>@endif
                    <span class="text-xs text-gray-500">{{ $s?->confirmed_at ? $b->local($s->confirmed_at, 'M j g:i A') : 'never' }}</span></td>
                <td><a class="btn btn-sm" href="{{ route('app.stock.show', $p) }}">History</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $products->links() }}</div>

<h2 class="h2 mb-2 mt-8">Recent movements</h2>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>When</th><th>Product</th><th>Type</th><th class="text-right">Change</th><th class="text-right">Balance</th><th>Note</th></tr></thead>
        <tbody>
        @forelse($recent as $m)
            <tr><td class="whitespace-nowrap">{{ $b->local($m->created_at, 'M j g:i A') }}</td><td>{{ $m->product?->name }}</td><td>{{ str_replace('_', ' ', $m->type) }}</td>
                <td class="text-right tabular-nums {{ $m->quantity < 0 ? 'text-red-700' : 'text-green-700' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ $m->quantity }}</td>
                <td class="text-right tabular-nums">{{ $m->balance_after }}</td><td class="text-gray-600">{{ $m->reason }}</td></tr>
        @empty <tr><td colspan="6" class="py-6 text-center text-gray-500">No movements yet.</td></tr> @endforelse
        </tbody>
    </table>
</div>
@endsection
