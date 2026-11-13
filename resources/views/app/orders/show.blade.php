@extends('layouts.app')
@section('title', 'Order '.$order->reference)
@section('content')
@php
    $M = fn($v) => \App\Support\Money::format($v);
    $tz = $b->timezone;
    $defaultPickup = now($tz)->addDays($b->pickup_days)->setTime(18, 0)->format('Y-m-d\TH:i');
    $canConfirm = \App\Support\Tenant::can('confirm_orders');
    $canFulfil = \App\Support\Tenant::can('fulfil');
@endphp
<a href="{{ route('app.orders.index') }}" class="text-sm text-indigo-700 underline">← Orders</a>
<div class="mb-5 mt-2 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="h1">{{ $order->reference }}</h1>
        <p class="mt-1 flex flex-wrap gap-2">@include('partials.order-status', ['order' => $order])</p>
    </div>
    <p class="text-right text-sm text-gray-600">Submitted {{ $b->local($order->created_at) }}<br>Source: {{ $order->source }}</p>
</div>

<div class="grid gap-6 lg:grid-cols-[1.3fr_1fr]">
    <div class="space-y-6">
        <section class="card card-pad">
            <h2 class="h2 mb-3">Request</h2>
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-gray-500">Customer</dt><dd class="font-medium">{{ $order->customer_name }}</dd></div>
                <div><dt class="text-gray-500">Contact</dt><dd class="font-medium">{{ $order->customer_contact }}</dd></div>
                <div><dt class="text-gray-500">Offer</dt><dd>{{ $order->offer?->title }} (v{{ $order->version?->version ?? '?' }})</dd></div>
                <div><dt class="text-gray-500">Bundles</dt><dd>{{ $order->quantity }} × {{ $M($order->unit_price) }} = <strong>{{ $M($order->total) }}</strong></dd></div>
                <div><dt class="text-gray-500">Promotional consent</dt><dd>{{ $order->promo_consent ? 'Yes (optional, separate from this order)' : 'No' }}</dd></div>
                @if($order->status === 'pending')<div><dt class="text-gray-500">Confirm by</dt><dd>{{ $b->local($order->pending_expires_at) }}</dd></div>@endif
                @if($order->pickup_deadline)<div><dt class="text-gray-500">Pickup deadline</dt><dd>{{ $b->local($order->pickup_deadline) }}</dd></div>@endif
                @if($order->assignee)<div><dt class="text-gray-500">Assigned to</dt><dd>{{ $order->assignee->name }}</dd></div>@endif
                @if($order->close_reason)<div class="col-span-2"><dt class="text-gray-500">Reason</dt><dd>{{ $order->close_reason }}</dd></div>@endif
            </dl>
            <h3 class="mb-1 mt-4 text-sm font-semibold">Items to prepare</h3>
            <ul class="space-y-1 text-sm">@foreach($order->items as $it)<li>{{ $it->quantity }} × {{ $it->name }} <span class="text-gray-500">({{ $it->sku }})</span>@if($it->restocked)<span class="badge badge-gray">{{ $it->restocked }} restocked</span>@endif</li>@endforeach</ul>
        </section>

        {{-- Actions --}}
        <section class="card card-pad space-y-4">
            <h2 class="h2">Next step</h2>
            @if($order->status === 'pending' && $canConfirm)
                <form method="post" action="{{ route('app.orders.confirm', $order) }}" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end" data-once>
                    @csrf
                    <div><label class="label" for="pd">Pickup deadline ({{ $tz }})</label><input class="input" id="pd" type="datetime-local" name="pickup_deadline" value="{{ $defaultPickup }}" required></div>
                    <div><label class="label" for="as">Assign to</label><select class="input" id="as" name="assigned_to"><option value="">Unassigned</option>@foreach($staff as $m)<option value="{{ $m->user_id }}">{{ $m->user->name }} ({{ $m->role }})</option>@endforeach</select></div>
                    <button class="btn btn-primary">Confirm request</button>
                </form>
                <form method="post" action="{{ route('app.orders.decline', $order) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div class="flex-1"><label class="label" for="dr">Decline reason</label><input class="input" id="dr" name="reason" required maxlength="200" placeholder="e.g. Item damaged, cannot fulfil"></div>
                    <button class="btn btn-danger">Decline</button>
                </form>
            @elseif(in_array($order->status, ['confirmed', 'preparing', 'ready']))
                <div class="flex flex-wrap gap-2">
                    @if($canFulfil && $order->status === 'confirmed')
                        <form method="post" action="{{ route('app.orders.advance', $order) }}">@csrf<input type="hidden" name="to" value="preparing"><button class="btn">Mark preparing</button></form>
                    @endif
                    @if($canFulfil && in_array($order->status, ['confirmed', 'preparing']))
                        <form method="post" action="{{ route('app.orders.advance', $order) }}">@csrf<input type="hidden" name="to" value="ready"><button class="btn">Mark ready for pickup</button></form>
                    @endif
                    @if($canFulfil)
                        <form method="post" action="{{ route('app.orders.complete', $order) }}" data-once>@csrf<button class="btn btn-primary">Customer collected — complete</button></form>
                    @endif
                </div>
                @if($order->isPickupOverdue())<p class="text-sm text-red-800">Pickup deadline passed. Extend it or cancel with a reason — orders are never cancelled automatically.</p>@endif
                @if($canConfirm)
                <div class="grid gap-4 border-t border-gray-100 pt-4 sm:grid-cols-2">
                    <form method="post" action="{{ route('app.orders.extend', $order) }}" class="space-y-2">
                        @csrf
                        <label class="label" for="ed">Extend pickup to</label><input class="input" id="ed" type="datetime-local" name="pickup_deadline" value="{{ $defaultPickup }}" required>
                        <input class="input" name="reason" placeholder="Reason" required maxlength="200" aria-label="Extension reason">
                        <button class="btn">Extend</button>
                    </form>
                    <form method="post" action="{{ route('app.orders.cancel', $order) }}" class="space-y-2">
                        @csrf
                        <label class="label" for="cr">Cancel before handover</label><input class="input" id="cr" name="reason" placeholder="Reason (required)" required minlength="3" maxlength="200">
                        <button class="btn btn-danger">Cancel & release stock</button>
                    </form>
                    <form method="post" action="{{ route('app.orders.assign', $order) }}" class="flex items-end gap-2 sm:col-span-2">
                        @csrf
                        <div class="flex-1"><label class="label" for="as2">Assigned to</label><select class="input" id="as2" name="assigned_to"><option value="">Unassigned</option>@foreach($staff as $m)<option value="{{ $m->user_id }}" @selected($order->assigned_to === $m->user_id)>{{ $m->user->name }} ({{ $m->role }})</option>@endforeach</select></div>
                        <button class="btn">Save</button>
                    </form>
                </div>
                @endif
            @elseif($order->status === 'completed')
                <p class="text-sm text-gray-700">Collected {{ $b->local($order->completed_at) }}. Stock was deducted once.</p>
                @cap('stock_correct')
                <details class="rounded-lg border border-gray-200 p-3">
                    <summary class="cursor-pointer text-sm font-medium">Record a return or refund</summary>
                    <form method="post" action="{{ route('app.orders.return', $order) }}" class="mt-3 space-y-3 text-sm" data-once>
                        @csrf
                        <table class="table"><thead><tr><th>Item</th><th>Returned</th><th>Restock (inspected, resellable)</th></tr></thead><tbody>
                        @foreach($order->items as $it)
                            <tr><td>{{ $it->name }} (sold {{ $it->quantity }})</td>
                                <td><input class="input w-20" type="number" min="0" max="{{ $it->quantity }}" name="lines[{{ $it->id }}][returned]" value="0" aria-label="Returned {{ $it->name }}"></td>
                                <td><input class="input w-20" type="number" min="0" max="{{ $it->quantity }}" name="lines[{{ $it->id }}][restock]" value="0" aria-label="Restock {{ $it->name }}"></td></tr>
                        @endforeach
                        </tbody></table>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><label class="label" for="rf">Refund amount (₱)</label><input class="input" id="rf" name="refund" inputmode="decimal" value="0"></div>
                            <div><label class="label" for="nr">Non-recoverable cost (₱)</label><input class="input" id="nr" name="non_recoverable" inputmode="decimal" value="0"></div>
                        </div>
                        <div><label class="label" for="rn">Note</label><input class="input" id="rn" name="note" required maxlength="200"></div>
                        <button class="btn btn-primary">Record return</button>
                    </form>
                </details>
                @endcap
            @else
                <p class="text-sm text-gray-700">This request is {{ strtolower($order->statusLabel()) }}. Reserved stock was released.</p>
            @endif
        </section>
    </div>

    <div class="space-y-6">
        <section class="card card-pad">
            <h2 class="h2 mb-2">Payment</h2>
            <p class="text-sm">Status: <strong>{{ $order->paymentLabel() }}</strong> · Paid {{ $M($order->amount_paid) }} · Refunded {{ $M($order->amount_refunded) }}</p>
            <p class="mt-1 text-xs text-gray-500">Record only payments you verified in your own account. A screenshot alone is not verification.</p>
            @if($canConfirm && ! in_array($order->status, \App\Models\Order::CLOSED))
                <form method="post" action="{{ route('app.orders.payment', $order) }}" class="mt-3 grid grid-cols-2 gap-2" data-once>
                    @csrf
                    <div><label class="label" for="pk">Type</label><select class="input" id="pk" name="kind"><option value="payment">Verified payment</option><option value="refund">Refund</option></select></div>
                    <div><label class="label" for="pa">Amount (₱)</label><input class="input" id="pa" name="amount" inputmode="decimal" value="{{ \App\Support\Money::input(max(0, $order->total - $order->amount_paid)) }}" required></div>
                    <div><label class="label" for="pm">Method</label><select class="input" id="pm" name="method"><option>Cash</option><option>GCash</option><option>Maya</option><option>Bank transfer</option><option>Other</option></select></div>
                    <div><label class="label" for="pn">Note</label><input class="input" id="pn" name="note" maxlength="200" placeholder="Ref no."></div>
                    <button class="btn btn-primary col-span-2">Record</button>
                </form>
            @endif
            <ul class="mt-3 divide-y divide-gray-100 text-sm">
                @foreach($order->payments as $p)
                    <li class="py-1.5">{{ ucfirst($p->kind) }} {{ $M($p->amount) }} · {{ $p->method }} · {{ $b->local($p->created_at, 'M j g:i A') }} · {{ $p->user?->name }}@if($p->note)<br><span class="text-xs text-gray-500">{{ $p->note }}</span>@endif</li>
                @endforeach
            </ul>
        </section>
        <section class="card card-pad">
            <h2 class="h2 mb-2">History</h2>
            <ol class="space-y-2 text-sm">
                @foreach($order->events as $e)
                    <li><span class="font-medium">{{ \App\Models\Order::STATUS_LABELS[$e->to_status] ?? $e->to_status }}</span> · {{ $b->local($e->created_at, 'M j g:i A') }}{{ $e->user ? ' · '.$e->user->name : '' }}@if($e->note)<br><span class="text-gray-600">{{ $e->note }}</span>@endif</li>
                @endforeach
                @foreach($order->returns as $r)
                    <li><span class="font-medium">Return</span> · {{ $b->local($r->created_at, 'M j g:i A') }} · refund {{ $M($r->refund_amount) }}<br><span class="text-gray-600">{{ $r->note }}</span></li>
                @endforeach
            </ol>
        </section>
    </div>
</div>
@endsection
