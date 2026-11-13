<?php

namespace App\Services;

use App\Models\CampaignEvent;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusEvent;
use App\Models\PaymentRecord;
use App\Models\Reservation;
use App\Models\ReturnItem;
use App\Models\ReturnRecord;
use App\Models\StockMovement;
use App\Support\Audit;
use App\Support\RuleViolation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Order lifecycle and reservations (plan §8).
 * Pending → Confirmed → Preparing → Ready → Completed; Pending → Declined/Cancelled/Expired;
 * Confirmed/Preparing/Ready → Cancelled (with reason) before handover.
 */
class OrderService
{
    const TRANSITIONS = [
        'pending' => ['confirmed', 'declined', 'cancelled', 'expired'],
        'confirmed' => ['preparing', 'ready', 'completed', 'cancelled'],
        'preparing' => ['ready', 'completed', 'cancelled'],
        'ready' => ['completed', 'cancelled'],
    ];

    /**
     * Customer request submission. Idempotent per submission key.
     * Returns [Order, ?string plainToken] — token is null when an existing order was returned.
     */
    public static function submit(Offer $offer, array $data): array
    {
        $bid = $offer->business_id;
        $key = $data['submission_key'];

        if ($existing = Order::withoutGlobalScopes()->where('business_id', $bid)->where('submission_key', $key)->first()) {
            return [$existing, null];
        }

        $token = Str::random(48);
        try {
            $order = DB::transaction(function () use ($offer, $data, $bid, $key, $token) {
                /** @var Offer $o */
                $o = Offer::withoutGlobalScopes()->whereKey($offer->id)->lockForUpdate()->firstOrFail();
                $o->load('currentVersion', 'business');
                $b = $o->business;
                $v = $o->currentVersion;
                $qty = (int) $data['quantity'];

                if (! $b->canTakeRequests()) {
                    throw new RuleViolation('This shop is not accepting requests right now.');
                }
                if (! $o->isOpenAt(now())) {
                    throw new RuleViolation('This offer is not available right now.');
                }
                if ($qty < 1 || $qty > 10) {
                    throw new RuleViolation('Choose a quantity between 1 and 10.');
                }
                if ($o->committedUnits() + $qty > $v->unit_cap) {
                    $left = max(0, $v->unit_cap - $o->committedUnits());
                    throw new RuleViolation($left ? "Only {$left} bundle(s) left for this offer." : 'This offer has reached its limit.');
                }

                $items = collect($v->items);
                $balances = StockService::lockBalances($bid, $items->pluck('product_id')->all());
                foreach ($items as $it) {
                    $bal = $balances->get($it['product_id']);
                    $need = $it['quantity'] * $qty;
                    if (! $bal || $bal->available() < $need) {
                        throw new RuleViolation('Not enough stock for that quantity. Try a smaller quantity.');
                    }
                }

                $order = Order::create([
                    'business_id' => $bid, 'offer_id' => $o->id, 'offer_version_id' => $v->id,
                    'reference' => self::newReference($bid), 'submission_key' => $key,
                    'access_token_hash' => hash('sha256', $token),
                    'customer_name' => $data['customer_name'], 'customer_contact' => $data['customer_contact'],
                    'promo_consent' => (bool) ($data['promo_consent'] ?? false),
                    'source' => $data['source'] ?? 'direct', 'quantity' => $qty,
                    'unit_price' => $v->price, 'total' => $v->price * $qty,
                    'cost_total' => $v->cost_total * $qty, 'fixed_cost_total' => $v->fixed_cost * $qty,
                    'fee_bps' => $v->fee_bps, 'status' => 'pending', 'payment_status' => 'unpaid',
                    'pending_expires_at' => now()->addHours($b->pending_hours),
                ]);
                foreach ($items as $it) {
                    $need = $it['quantity'] * $qty;
                    OrderItem::create([
                        'business_id' => $bid, 'order_id' => $order->id, 'product_id' => $it['product_id'],
                        'sku' => $it['sku'], 'name' => $it['name'], 'per_bundle' => $it['quantity'],
                        'quantity' => $need, 'unit_price' => $it['unit_price'], 'unit_cost' => $it['unit_cost'],
                    ]);
                    Reservation::create(['business_id' => $bid, 'order_id' => $order->id, 'product_id' => $it['product_id'], 'quantity' => $need]);
                    $bal = $balances->get($it['product_id']);
                    $bal->reserved += $need;
                    $bal->save();
                }
                self::event($order, null, 'pending', 'Request submitted');
                CampaignEvent::create(['business_id' => $bid, 'offer_id' => $o->id, 'type' => 'submit', 'source' => $order->source]);

                return $order;
            }, 3);
        } catch (QueryException $e) {
            // Concurrent duplicate submission key: return the order that won.
            if ($existing = Order::withoutGlobalScopes()->where('business_id', $bid)->where('submission_key', $key)->first()) {
                return [$existing, null];
            }
            throw $e;
        }

        return [$order, $token];
    }

    public static function findByToken(string $token): ?Order
    {
        if (strlen($token) !== 48) {
            return null;
        }

        return Order::withoutGlobalScopes()->where('access_token_hash', hash('sha256', $token))->first();
    }

    public static function confirm(Order $order, Carbon $pickupDeadline, ?int $assignTo = null): Order
    {
        if ($pickupDeadline->isPast()) {
            throw new RuleViolation('Choose a pickup deadline in the future.');
        }

        return self::transition($order, 'confirmed', 'Confirmed by merchant', function (Order $o) use ($pickupDeadline, $assignTo) {
            if ($o->pending_expires_at && $o->pending_expires_at->isPast()) {
                throw new RuleViolation('This request already expired. Its stock was released.');
            }
            $o->pickup_deadline = $pickupDeadline;
            $o->confirmed_at = now();
            $o->assigned_to = $assignTo;
        });
    }

    public static function advance(Order $order, string $to): Order
    {
        if (! in_array($to, ['preparing', 'ready'], true)) {
            throw new RuleViolation('Unsupported step.');
        }

        return self::transition($order, $to, null);
    }

    public static function extendPickup(Order $order, Carbon $deadline, string $reason): Order
    {
        if (! in_array($order->status, ['confirmed', 'preparing', 'ready'], true) || $deadline->isPast()) {
            throw new RuleViolation('Choose a future deadline for an order awaiting pickup.');
        }
        $order->update(['pickup_deadline' => $deadline]);
        self::event($order, $order->status, $order->status, 'Pickup deadline extended: '.$reason);

        return $order;
    }

    /** Collection: deduct on-hand, consume reservations, complete — atomically and only once. */
    public static function complete(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $o = Order::withoutGlobalScopes()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($o->status === 'completed') {
                return $o; // repeat completion never deducts again
            }
            if (! in_array('completed', self::TRANSITIONS[$o->status] ?? [], true)) {
                throw new RuleViolation('Only confirmed orders can be completed.');
            }
            $items = OrderItem::withoutGlobalScopes()->where('order_id', $o->id)->get();
            $balances = StockService::lockBalances($o->business_id, $items->pluck('product_id')->all());
            foreach ($items as $it) {
                $bal = $balances->get($it->product_id);
                if ($bal->on_hand < $it->quantity || $bal->reserved < $it->quantity) {
                    throw new RuleViolation("Stock record for {$it->name} does not cover this order. Reconcile stock first.");
                }
                $bal->on_hand -= $it->quantity;
                $bal->reserved -= $it->quantity;
                $bal->save();
                StockMovement::create([
                    'business_id' => $o->business_id, 'product_id' => $it->product_id, 'type' => 'fulfillment',
                    'quantity' => -$it->quantity, 'balance_after' => $bal->on_hand, 'order_id' => $o->id,
                    'reason' => 'Order '.$o->reference, 'user_id' => auth()->id(),
                ]);
            }
            Reservation::withoutGlobalScopes()->where('order_id', $o->id)->where('status', 'active')->update(['status' => 'consumed']);
            $from = $o->status;
            $o->update(['status' => 'completed', 'completed_at' => now()]);
            self::event($o, $from, 'completed', 'Collected by customer');
            Audit::log('order.completed', $o, [], $o->business_id);

            return $o;
        }, 3);
    }

    public static function decline(Order $order, string $reason): Order
    {
        return self::close($order, 'declined', $reason);
    }

    public static function cancel(Order $order, string $reason): Order
    {
        if (blank($reason)) {
            throw new RuleViolation('Enter a cancellation reason.');
        }

        return self::close($order, 'cancelled', $reason);
    }

    /** Expire pending requests past their approval deadline, releasing stock. */
    public static function expireDue(?int $businessId = null): int
    {
        $n = 0;
        Order::withoutGlobalScopes()->where('status', 'pending')->where('pending_expires_at', '<=', now())
            ->when($businessId, fn ($q) => $q->where('business_id', $businessId))
            ->pluck('id')->each(function ($id) use (&$n) {
                try {
                    self::close(Order::withoutGlobalScopes()->find($id), 'expired', 'Not confirmed before the deadline');
                    $n++;
                } catch (RuleViolation) {
                    // already moved on
                }
            });

        return $n;
    }

    public static function recordPayment(Order $order, string $kind, int $amount, ?string $method, ?string $note): Order
    {
        if ($amount <= 0) {
            throw new RuleViolation('Enter an amount greater than zero.');
        }

        return DB::transaction(function () use ($order, $kind, $amount, $method, $note) {
            $o = Order::withoutGlobalScopes()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($kind === 'payment') {
                if ($o->amount_paid + $amount > $o->total) {
                    throw new RuleViolation('Payments cannot exceed the order total of '.\App\Support\Money::format($o->total).'.');
                }
                $o->amount_paid += $amount;
            } else {
                if ($o->amount_refunded + $amount > $o->amount_paid) {
                    throw new RuleViolation('Refunds cannot exceed verified payments.');
                }
                $o->amount_refunded += $amount;
            }
            $o->payment_status = self::paymentStatus($o);
            $o->save();
            PaymentRecord::create([
                'business_id' => $o->business_id, 'order_id' => $o->id, 'kind' => $kind, 'amount' => $amount,
                'method' => $method, 'note' => $note, 'user_id' => auth()->id(),
            ]);
            Audit::log("order.$kind", $o, ['amount' => $amount, 'method' => $method], $o->business_id);

            return $o;
        });
    }

    /**
     * Post-collection return. $lines: [order_item_id => ['returned' => n, 'restock' => n]]
     * Only inspected resellable units return to stock; refund recorded separately.
     */
    public static function recordReturn(Order $order, array $lines, int $refund, int $nonRecoverable, string $note): ReturnRecord
    {
        if ($order->status !== 'completed') {
            throw new RuleViolation('Returns apply to completed orders only.');
        }
        if (blank($note)) {
            throw new RuleViolation('Describe the return.');
        }

        return DB::transaction(function () use ($order, $lines, $refund, $nonRecoverable, $note) {
            $o = Order::withoutGlobalScopes()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $items = OrderItem::withoutGlobalScopes()->where('order_id', $o->id)->get()->keyBy('id');
            $returnedSoFar = ReturnItem::query()->whereIn('order_item_id', $items->keys())
                ->selectRaw('order_item_id, SUM(quantity_returned) as q')->groupBy('order_item_id')->pluck('q', 'order_item_id');
            $any = false;
            foreach ($lines as $id => $l) {
                $it = $items->get($id);
                $ret = (int) ($l['returned'] ?? 0);
                $rs = (int) ($l['restock'] ?? 0);
                if (! $it || $ret < 0 || $rs < 0 || $rs > $ret) {
                    throw new RuleViolation('Restocked units cannot exceed returned units.');
                }
                if ($ret + (int) ($returnedSoFar[$id] ?? 0) > $it->quantity) {
                    throw new RuleViolation("You cannot return more {$it->name} than were sold.");
                }
                $any = $any || $ret > 0;
            }
            if (! $any && $refund === 0) {
                throw new RuleViolation('Enter returned quantities or a refund amount.');
            }
            if ($refund > 0) {
                if ($o->amount_refunded + $refund > $o->amount_paid) {
                    throw new RuleViolation('Refunds cannot exceed verified payments.');
                }
            }

            $r = ReturnRecord::create([
                'business_id' => $o->business_id, 'order_id' => $o->id, 'refund_amount' => $refund,
                'non_recoverable_cost' => $nonRecoverable, 'note' => $note, 'user_id' => auth()->id(),
            ]);
            $balances = StockService::lockBalances($o->business_id, $items->pluck('product_id')->all());
            foreach ($lines as $id => $l) {
                $it = $items->get($id);
                $ret = (int) ($l['returned'] ?? 0);
                $rs = (int) ($l['restock'] ?? 0);
                if ($ret === 0) {
                    continue;
                }
                ReturnItem::create(['return_id' => $r->id, 'order_item_id' => $id, 'quantity_returned' => $ret, 'quantity_restocked' => $rs]);
                if ($rs > 0) {
                    $bal = $balances->get($it->product_id);
                    $bal->on_hand += $rs;
                    $bal->save();
                    $it->increment('restocked', $rs);
                    StockMovement::create([
                        'business_id' => $o->business_id, 'product_id' => $it->product_id, 'type' => 'return',
                        'quantity' => $rs, 'balance_after' => $bal->on_hand, 'order_id' => $o->id,
                        'reason' => 'Return on '.$o->reference.': '.$note, 'user_id' => auth()->id(),
                    ]);
                }
            }
            if ($refund > 0) {
                $o->amount_refunded += $refund;
                $o->payment_status = self::paymentStatus($o);
                $o->save();
                PaymentRecord::create([
                    'business_id' => $o->business_id, 'order_id' => $o->id, 'kind' => 'refund', 'amount' => $refund,
                    'method' => null, 'note' => 'Return: '.$note, 'user_id' => auth()->id(),
                ]);
            }
            Audit::log('order.return', $o, ['refund' => $refund, 'lines' => $lines], $o->business_id);

            return $r;
        });
    }

    public static function paymentStatus(Order $o): string
    {
        if ($o->amount_refunded > 0) {
            return $o->amount_refunded >= $o->amount_paid ? 'refunded' : 'part_refunded';
        }
        if ($o->amount_paid <= 0) {
            return 'unpaid';
        }

        return $o->amount_paid >= $o->total ? 'paid' : 'part_paid';
    }

    // ---------------------------------------------------------------------

    private static function close(Order $order, string $to, string $reason): Order
    {
        return DB::transaction(function () use ($order, $to, $reason) {
            $o = Order::withoutGlobalScopes()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($to, self::TRANSITIONS[$o->status] ?? [], true)) {
                throw new RuleViolation('This order can no longer be '.$to.'.');
            }
            $res = Reservation::withoutGlobalScopes()->where('order_id', $o->id)->where('status', 'active')->get();
            $balances = StockService::lockBalances($o->business_id, $res->pluck('product_id')->all());
            foreach ($res as $r) {
                $bal = $balances->get($r->product_id);
                $bal->reserved = max(0, $bal->reserved - $r->quantity);
                $bal->save();
                $r->update(['status' => 'released']);
            }
            $from = $o->status;
            $o->update(['status' => $to, 'closed_at' => now(), 'close_reason' => $reason]);
            self::event($o, $from, $to, $reason);
            Audit::log("order.$to", $o, ['reason' => $reason], $o->business_id);

            return $o;
        }, 3);
    }

    private static function transition(Order $order, string $to, ?string $note, ?callable $mutate = null): Order
    {
        return DB::transaction(function () use ($order, $to, $note, $mutate) {
            $o = Order::withoutGlobalScopes()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($to, self::TRANSITIONS[$o->status] ?? [], true)) {
                throw new RuleViolation('This order cannot move to '.$to.' from '.$o->status.'.');
            }
            $from = $o->status;
            if ($mutate) {
                $mutate($o);
            }
            $o->status = $to;
            $o->save();
            self::event($o, $from, $to, $note);
            Audit::log("order.$to", $o, [], $o->business_id);

            return $o;
        });
    }

    private static function event(Order $o, ?string $from, string $to, ?string $note): void
    {
        OrderStatusEvent::create([
            'business_id' => $o->business_id, 'order_id' => $o->id, 'from_status' => $from,
            'to_status' => $to, 'note' => $note, 'user_id' => auth()->id(),
        ]);
    }

    private static function newReference(int $bid): string
    {
        do {
            $ref = 'SO-'.strtoupper(Str::random(6));
        } while (Order::withoutGlobalScopes()->where('business_id', $bid)->where('reference', $ref)->exists());

        return $ref;
    }
}
