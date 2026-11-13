@extends('layouts.app')
@section('title', 'Stock history')
@section('content')
<a href="{{ route('app.stock.index') }}" class="text-sm text-indigo-700 underline">← Stock</a>
<h1 class="h1 mb-1 mt-2">{{ $product->name }}</h1>
<p class="muted mb-4">{{ $product->sku }} · On hand {{ $product->stock->on_hand }} · Reserved {{ $product->stock->reserved }} · Free {{ $product->stock->available() }}</p>
<p class="mb-4 text-sm text-gray-600">Posted movements cannot be edited. To fix a mistake, add a linked correction with a reason.</p>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>#</th><th>When</th><th>Type</th><th class="text-right">Change</th><th class="text-right">Balance</th><th>Note</th><th>By</th>@cap('stock_correct')<th>Correct</th>@endcap</tr></thead>
        <tbody>
        @forelse($movements as $m)
            <tr>
                <td class="text-gray-500">{{ $m->id }}</td>
                <td class="whitespace-nowrap">{{ $b->local($m->created_at, 'M j, Y g:i A') }}</td>
                <td>{{ str_replace('_', ' ', $m->type) }}@if($m->corrects_movement_id)<br><span class="text-xs text-gray-500">corrects #{{ $m->corrects_movement_id }}</span>@endif</td>
                <td class="text-right tabular-nums {{ $m->quantity < 0 ? 'text-red-700' : 'text-green-700' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ $m->quantity }}</td>
                <td class="text-right tabular-nums">{{ $m->balance_after }}</td>
                <td class="text-gray-600">{{ $m->reason }}</td>
                <td class="text-gray-600">{{ $m->user?->name ?? 'Customer order' }}</td>
                @cap('stock_correct')
                <td>
                    @if(in_array($m->type, ['opening', 'receipt', 'external_sale', 'correction']))
                    <details>
                        <summary class="btn btn-sm cursor-pointer">Correct</summary>
                        <form method="post" action="{{ route('app.stock.correct', $m) }}" class="mt-2 flex w-64 flex-col gap-2">
                            @csrf
                            <label class="text-xs" for="cq{{ $m->id }}">Adjustment (+/−)</label><input class="input" id="cq{{ $m->id }}" name="quantity" type="number" required>
                            <label class="text-xs" for="cr{{ $m->id }}">Reason</label><input class="input" id="cr{{ $m->id }}" name="reason" required minlength="3" maxlength="200">
                            <button class="btn btn-sm btn-primary">Add correction</button>
                        </form>
                    </details>
                    @endif
                </td>
                @endcap
            </tr>
        @empty <tr><td colspan="8" class="py-6 text-center text-gray-500">No movements.</td></tr> @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $movements->links() }}</div>
@endsection
