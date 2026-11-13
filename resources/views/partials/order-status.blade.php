@php
    $cls = match($order->status) {
        'pending' => 'badge-amber', 'confirmed', 'preparing' => 'badge-blue', 'ready' => 'badge-indigo',
        'completed' => 'badge-green', default => 'badge-gray',
    };
    $pcls = match($order->payment_status) { 'paid' => 'badge-green', 'unpaid' => 'badge-red', default => 'badge-amber' };
@endphp
<span class="badge {{ $cls }}">{{ $order->statusLabel() }}</span>
@if(($withPayment ?? true) && $order->status !== 'pending' && ! in_array($order->status, \App\Models\Order::CLOSED))
    <span class="badge {{ $pcls }}">{{ $order->paymentLabel() }}</span>
@endif
@if($order->isPickupOverdue())
    <span class="badge badge-red">Pickup overdue</span>
@endif
