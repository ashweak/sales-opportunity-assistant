<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Order;
use App\Services\OrderService;
use App\Support\Money;
use App\Support\RuleViolation;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class OrderController extends Controller
{
    public function index(Request $r)
    {
        $tab = $r->input('tab', 'action');
        $q = Order::with('offer', 'assignee')->latest('id');
        $this->scopeForStaff($q);
        match ($tab) {
            'action' => $q->whereIn('status', ['pending', 'confirmed', 'preparing', 'ready']),
            'completed' => $q->where('status', 'completed'),
            'unpaid' => $q->where('status', 'completed')->whereIn('payment_status', ['unpaid', 'part_paid']),
            'closed' => $q->whereIn('status', Order::CLOSED),
            default => null,
        };
        if ($s = $r->string('q')->trim()->value()) {
            $q->where(fn ($w) => $w->where('reference', 'like', "%$s%")->orWhere('customer_name', 'like', "%$s%"));
        }

        return view('app.orders.index', ['orders' => $q->paginate(25)->withQueryString(), 'tab' => $tab, 'b' => Tenant::business()]);
    }

    public function show(Order $order)
    {
        $this->authorizeView($order);
        $order->load('items', 'events.user', 'payments.user', 'returns.items', 'offer', 'assignee');
        $staff = Membership::with('user')->get();

        return view('app.orders.show', ['order' => $order, 'b' => Tenant::business(), 'staff' => $staff]);
    }

    public function confirm(Request $r, Order $order)
    {
        $d = $r->validate(['pickup_deadline' => 'required|date', 'assigned_to' => 'nullable|integer']);
        OrderService::confirm($order, Carbon::parse($d['pickup_deadline'], Tenant::business()->timezone)->utc(), $this->validAssignee($d['assigned_to'] ?? null));

        return back()->with('success', 'Order confirmed. Tell the customer their pickup deadline.');
    }

    public function decline(Request $r, Order $order)
    {
        OrderService::decline($order, $r->validate(['reason' => 'required|string|max:200'])['reason']);

        return back()->with('success', 'Request declined; reserved stock released.');
    }

    public function cancel(Request $r, Order $order)
    {
        OrderService::cancel($order, $r->validate(['reason' => 'required|string|min:3|max:200'])['reason']);

        return back()->with('success', 'Order cancelled; reserved stock released.');
    }

    public function extend(Request $r, Order $order)
    {
        $d = $r->validate(['pickup_deadline' => 'required|date', 'reason' => 'required|string|max:200']);
        OrderService::extendPickup($order, Carbon::parse($d['pickup_deadline'], Tenant::business()->timezone)->utc(), $d['reason']);

        return back()->with('success', 'Pickup deadline extended.');
    }

    public function assign(Request $r, Order $order)
    {
        $order->update(['assigned_to' => $this->validAssignee($r->input('assigned_to'))]);

        return back()->with('success', 'Assignment updated.');
    }

    public function advance(Request $r, Order $order)
    {
        $this->authorizeView($order);
        OrderService::advance($order, $r->validate(['to' => 'required|in:preparing,ready'])['to']);

        return back()->with('success', 'Order updated.');
    }

    public function complete(Order $order)
    {
        $this->authorizeView($order);
        OrderService::complete($order);

        return back()->with('success', 'Marked as collected. Stock deducted. Record payment separately.');
    }

    public function payment(Request $r, Order $order)
    {
        $d = $r->validate(['kind' => 'required|in:payment,refund', 'amount' => 'required|string|max:15', 'method' => 'nullable|string|max:40', 'note' => 'nullable|string|max:200']);
        $amt = Money::parse($d['amount']);
        if ($amt === null) {
            throw new RuleViolation('Enter a valid amount.');
        }
        OrderService::recordPayment($order, $d['kind'], $amt, $d['method'] ?? null, $d['note'] ?? null);

        return back()->with('success', ucfirst($d['kind']).' recorded.');
    }

    public function returnItems(Request $r, Order $order)
    {
        $d = $r->validate([
            'lines' => 'array', 'lines.*.returned' => 'nullable|integer|min:0', 'lines.*.restock' => 'nullable|integer|min:0',
            'refund' => 'nullable|string|max:15', 'non_recoverable' => 'nullable|string|max:15', 'note' => 'required|string|max:200',
        ]);
        $refund = filled($d['refund'] ?? null) ? Money::parse($d['refund']) : 0;
        $nr = filled($d['non_recoverable'] ?? null) ? Money::parse($d['non_recoverable']) : 0;
        if ($refund === null || $nr === null) {
            throw new RuleViolation('Enter valid amounts.');
        }
        OrderService::recordReturn($order, $d['lines'] ?? [], $refund, $nr, $d['note']);

        return back()->with('success', 'Return recorded. Original order preserved.');
    }

    private function scopeForStaff($q): void
    {
        if (Tenant::role() === 'staff') {
            $q->where('assigned_to', auth()->id());
        }
    }

    private function authorizeView(Order $order): void
    {
        if (Tenant::role() === 'staff' && $order->assigned_to !== auth()->id()) {
            abort(403, 'This order is not assigned to you.');
        }
    }

    private function validAssignee($id): ?int
    {
        if (! $id) {
            return null;
        }

        return Membership::where('user_id', $id)->exists() ? (int) $id : throw new RuleViolation('Assign the order to a team member.');
    }
}
