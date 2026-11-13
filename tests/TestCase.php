<?php

namespace Tests;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Services\OfferService;
use App\Services\StockService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function withoutViteAssets(): void
    {
        $this->withoutVite();
    }

    protected function makeBusiness(array $attrs = []): array
    {
        $owner = User::create(['name' => 'Owner', 'email' => Str::random(8).'@t.test', 'password' => 'secret-pass-1']);
        $b = Business::create($attrs + [
            'name' => 'Shop '.Str::random(4), 'pickup_address' => 'Addr', 'pickup_instructions' => 'Instr',
            'packaging_cost' => 2000, 'margin_floor_bps' => 2000,
        ]);
        Membership::create(['business_id' => $b->id, 'user_id' => $owner->id, 'role' => 'owner']);
        Tenant::set($b, 'owner');
        Auth::setUser($owner);

        return [$b, $owner];
    }

    protected function addMember(Business $b, string $role): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => Str::random(8).'@t.test', 'password' => 'secret-pass-1']);
        Membership::create(['business_id' => $b->id, 'user_id' => $u->id, 'role' => $role]);

        return $u;
    }

    protected function product(string $sku, int $price, ?int $cost, int $stock): Product
    {
        $p = Product::create(['sku' => $sku, 'name' => $sku, 'category' => 'Cat', 'price' => $price, 'cost' => $cost,
            'cost_updated_at' => $cost !== null ? now() : null, 'active' => true]);
        StockService::ensureBalance($p);
        if ($stock > 0) {
            StockService::post($p, 'opening', $stock);
        }

        return $p;
    }

    /** Published offer A(cost 120)+B(cost 100), price 350, cap 10 */
    protected function publishedOffer(Business $b, User $owner, int $stockA = 5, int $stockB = 5, int $cap = 10): array
    {
        $a = $this->product('A'.Str::random(3), 20000, 12000, $stockA);
        $c = $this->product('B'.Str::random(3), 20000, 10000, $stockB);
        $offer = Offer::create(['title' => 'Bundle', 'price' => 35000, 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(3), 'unit_cap' => $cap]);
        OfferService::syncItems($offer, [['product_id' => $a->id, 'quantity' => 1], ['product_id' => $c->id, 'quantity' => 1]]);
        OfferService::publish($offer, $owner);

        return [$offer->fresh(), $a, $c];
    }

    protected function submitData(array $over = []): array
    {
        return $over + ['submission_key' => (string) Str::uuid(), 'customer_name' => 'Cust', 'customer_contact' => '09171234567', 'quantity' => 1];
    }
}
