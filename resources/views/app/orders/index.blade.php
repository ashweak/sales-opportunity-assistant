@extends('layouts.app')
@section('title', 'Orders')
@section('content')
<div class="mb-4"><h1 class="h1">Orders</h1><p class="muted">Pickup requests from offer pages. Completion (collected) and payment are tracked separately.</p></div>
<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
    <nav class="flex flex-wrap gap-2" aria-label="Order tabs">
        @foreach(['action' => 'Needs action', 'completed' => 'Completed', 'unpaid' => 'Completed, unpaid', 'closed' => 'Declined / cancelled / expired', 'all' => 'All'] as $k => $l)
            <a href="{{ route('app.orders.index', ['tab' => $k]) }}" class="btn btn-sm" @if($tab === $k) aria-current="page" style="border-color:#4f46e5;color:#4338ca" @endif>{{ $l }}</a>
        @endforeach
    </nav>
    <form method="get" class="flex gap-2"><input type="hidden" name="tab" value="{{ $tab }}"><label class="sr-only" for="q">Search</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="Reference or name"><button class="btn">Search</button></form>
</div>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Reference</th><th>Customer</th><th>Offer</th><th class="text-right">Total</th><th>Status</th><th>Deadline</th></tr></thead>
        <tbody>
        @forelse($orders as $o)
            <tr>
                <td><a class="font-medium text-indigo-700 underline" href="{{ route('app.orders.show', $o) }}">{{ $o->reference }}</a><br><span class="text-xs text-gray-500">{{ $b->local($o->created_at, 'M j g:i A') }}</span></td>
                <td>{{ $o->customer_name }}</td>
                <td>{{ $o->offer?->title }} × {{ $o->quantity }}</td>
                <td class="text-right tabular-nums">@money($o->total)</td>
                <td>@include('partials.order-status', ['order' => $o])</td>
                <td class="whitespace-nowrap text-xs text-gray-600">
                    @if($o->status === 'pending') Confirm by {{ $b->local($o->pending_expires_at, 'M j g:i A') }}
                    @elseif(in_array($o->status, ['confirmed', 'preparing', 'ready'])) Pickup by {{ $b->local($o->pickup_deadline, 'M j g:i A') }}@if($o->assignee)<br>Assigned: {{ $o->assignee->name }}@endif
                    @endif
                </td>
            </tr>
        @empty <tr><td colspan="6" class="py-8 text-center text-gray-500">No orders here.</td></tr> @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $orders->links() }}</div>
@endsection
