<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Services\OfferService;
use App\Services\OrderService;
use App\Services\StockService;
use App\Support\RuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private function bal($p): StockBalance
    {
        return StockBalance::withoutGlobalScopes()->where('product_id', $p->id)->first();
    }

    public function test_submit_reserves_and_complete_deducts_once(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer, $a, $c] = $this->publishedOffer($b, $owner, 5, 5);

        [$order, $token] = OrderService::submit($offer, $this->submitData(['quantity' => 2]));
        $this->assertNotNull($token);
        $this->assertSame(2, $this->bal($a)->reserved);
        $this->assertSame(5, $this->bal($a)->on_hand);
        $this->assertSame(70000, $order->total);

        OrderService::confirm($order, now()->addDay());
        OrderService::complete($order);
        OrderService::complete($order); // repeat must not deduct again
        $this->assertSame(3, $this->bal($a)->on_hand);
        $this->assertSame(0, $this->bal($a)->reserved);
        $this->assertSame(1, StockMovement::where('type', 'fulfillment')->where('product_id', $a->id)->count());
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_duplicate_submission_key_returns_same_order(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer, $a] = $this->publishedOffer($b, $owner);
        $data = $this->submitData();
        [$o1] = OrderService::submit($offer, $data);
        [$o2, $t2] = OrderService::submit($offer, $data);
        $this->assertSame($o1->id, $o2->id);
        $this->assertNull($t2);
        $this->assertSame(1, Order::count());
        $this->assertSame(1, $this->bal($a)->reserved);
    }

    public function test_last_bundle_cannot_be_requested_twice(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer] = $this->publishedOffer($b, $owner, 1, 5);
        OrderService::submit($offer, $this->submitData());
        $this->expectException(RuleViolation::class);
        OrderService::submit($offer, $this->submitData());
    }

    public function test_campaigns_sharing_a_component_use_one_ledger(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$o1, $a] = $this->publishedOffer($b, $owner, 2, 5);
        $x = $this->product('X1', 10000, 4000, 5);
        $o2 = \App\Models\Offer::create(['title' => 'Two', 'price' => 30000, 'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(), 'unit_cap' => 10]);
        OfferService::syncItems($o2, [['product_id' => $a->id, 'quantity' => 1], ['product_id' => $x->id, 'quantity' => 1]]);
        OfferService::publish($o2, $owner);

        OrderService::submit($o1->fresh(), $this->submitData());
        OrderService::submit($o2->fresh(), $this->submitData());
        $this->assertSame(2, $this->bal($a)->reserved);
        $this->expectException(RuleViolation::class);
        OrderService::submit($o2->fresh(), $this->submitData());
    }

    public function test_unit_cap_limits_requests(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer] = $this->publishedOffer($b, $owner, 10, 10, 2);
        OrderService::submit($offer, $this->submitData(['quantity' => 2]));
        $this->expectExceptionMessage('reached its limit');
        OrderService::submit($offer, $this->submitData());
    }

    public function test_external_sale_cannot_take_reserved_units_and_no_negative_stock(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer, $a] = $this->publishedOffer($b, $owner, 2, 5);
        OrderService::submit($offer, $this->submitData(['quantity' => 2]));
        try {
            StockService::post($a, 'external_sale', 1);
            $this->fail('expected violation');
        } catch (RuleViolation $e) {
            $this->assertStringContainsString('reserved', $e->getMessage());
        }
        $p = $this->product('Z', 1000, 500, 1);
        $this->expectException(RuleViolation::class);
        StockService::post($p, 'external_sale', 2);
    }

    public function test_expired_pending_releases_stock_and_paused_offer_blocks_new_requests(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer, $a] = $this->publishedOffer($b, $owner);
        [$order] = OrderService::submit($offer, $this->submitData());
        $order->update(['pending_expires_at' => now()->subMinute()]);
        $this->assertSame(1, OrderService::expireDue());
        $this->assertSame('expired', $order->fresh()->status);
        $this->assertSame(0, $this->bal($a)->reserved);

        OfferService::pause($offer->fresh(), 'test');
        $this->expectExceptionMessage('not available');
        OrderService::submit($offer->fresh(), $this->submitData());
    }

    public function test_offer_expiry_enforced_at_request_time(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer] = $this->publishedOffer($b, $owner);
        $offer->currentVersion->update(['ends_at' => now()->subMinute()]); // scheduler has not run
        $this->expectExceptionMessage('not available');
        OrderService::submit($offer->fresh(), $this->submitData());
    }

    public function test_cancellation_releases_and_confirmed_requires_reason(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer, $a] = $this->publishedOffer($b, $owner);
        [$order] = OrderService::submit($offer, $this->submitData());
        OrderService::confirm($order, now()->addDay());
        try {
            OrderService::cancel($order, '');
            $this->fail();
        } catch (RuleViolation) {
        }
        OrderService::cancel($order, 'Customer no-show');
        $this->assertSame(0, $this->bal($a)->reserved);
        $this->assertSame(5, $this->bal($a)->on_hand);
    }

    public function test_return_restocks_only_inspected_units_and_payment_states(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer, $a, $c] = $this->publishedOffer($b, $owner);
        [$order] = OrderService::submit($offer, $this->submitData(['quantity' => 2]));
        OrderService::confirm($order, now()->addDay());
        OrderService::complete($order);
        OrderService::recordPayment($order, 'payment', 35000, 'Cash', null);
        $this->assertSame('part_paid', $order->fresh()->payment_status);
        OrderService::recordPayment($order, 'payment', 35000, 'Cash', null);
        $this->assertSame('paid', $order->fresh()->payment_status);

        $itemA = $order->items()->where('product_id', $a->id)->first();
        OrderService::recordReturn($order->fresh(), [$itemA->id => ['returned' => 2, 'restock' => 1]], 10000, 500, 'One damaged');
        $this->assertSame(4, $this->bal($a)->on_hand); // 5-2+1
        $this->assertSame('part_refunded', $order->fresh()->payment_status);
        $this->expectException(RuleViolation::class);
        OrderService::recordReturn($order->fresh(), [$itemA->id => ['returned' => 1, 'restock' => 0]], 0, 0, 'too many');
    }

    public function test_cost_change_pauses_offer_but_keeps_order_snapshot(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer, $a] = $this->publishedOffer($b, $owner);
        [$order] = OrderService::submit($offer, $this->submitData());
        $a->update(['cost' => 25000]);
        $paused = OfferService::reviewAfterCostChange($b, $a->id);
        $this->assertSame([$offer->id], $paused);
        $this->assertSame('paused', $offer->fresh()->status);
        $this->assertSame(22000, $order->fresh()->cost_total); // snapshot unchanged
        $this->assertSame(35000, $order->fresh()->unit_price);
    }

    public function test_publish_blocked_for_missing_cost_stale_stock_and_floor(): void
    {
        [$b, $owner] = $this->makeBusiness();
        $a = $this->product('NC', 20000, null, 5);
        $c = $this->product('OK', 20000, 10000, 5);
        $offer = \App\Models\Offer::create(['title' => 'T', 'price' => 12000, 'starts_at' => now(), 'ends_at' => now()->addDay(), 'unit_cap' => 5]);
        OfferService::syncItems($offer, [['product_id' => $a->id, 'quantity' => 1], ['product_id' => $c->id, 'quantity' => 1]]);
        $this->assertNotEmpty(collect(OfferService::publishProblems($offer))->filter(fn ($p) => str_contains($p, 'Cost missing')));

        $a->update(['cost' => 5000, 'cost_updated_at' => now()]);
        StockBalance::where('product_id', $c->id)->update(['confirmed_at' => now()->subDays(2)]);
        $probs = OfferService::publishProblems($offer->fresh());
        $this->assertTrue(collect($probs)->contains(fn ($p) => str_contains($p, 'not confirmed')));
        $this->assertTrue(collect($probs)->contains(fn ($p) => str_contains($p, 'below the minimum')));
    }

    public function test_only_owner_can_publish(): void
    {
        [$b, $owner] = $this->makeBusiness();
        $manager = $this->addMember($b, 'manager');
        $a = $this->product('A', 20000, 10000, 5);
        $offer = \App\Models\Offer::create(['title' => 'T', 'price' => 30000, 'starts_at' => now(), 'ends_at' => now()->addDay(), 'unit_cap' => 5]);
        OfferService::syncItems($offer, [['product_id' => $a->id, 'quantity' => 2]]);
        $this->expectExceptionMessage('Only the owner');
        OfferService::publish($offer, $manager);
    }

    public function test_price_change_creates_new_version_without_changing_submitted_orders(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer] = $this->publishedOffer($b, $owner);
        [$order] = OrderService::submit($offer, $this->submitData());
        $offer->update(['price' => 33000]);
        $v2 = OfferService::publish($offer->fresh(), $owner);
        $this->assertSame(2, $v2->version);
        $this->assertSame(35000, $order->fresh()->unit_price);
        [$o2] = OrderService::submit($offer->fresh(), $this->submitData());
        $this->assertSame(33000, $o2->unit_price);
    }
}
