<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\CategoryPair;
use App\Models\CompatiblePair;
use App\Models\Membership;
use App\Models\Offer;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\OfferService;
use App\Services\OrderService;
use App\Services\StockService;
use App\Support\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Fictional demo data only (plan §13/§15). All names, prices and orders are invented.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $pw = 'demo-pass-123';
        $owner = User::create(['name' => 'Rosa Demo (Owner)', 'email' => 'owner@demo.test', 'password' => $pw]);
        $manager = User::create(['name' => 'Miguel Demo (Manager)', 'email' => 'manager@demo.test', 'password' => $pw]);
        $staff = User::create(['name' => 'Joy Demo (Staff)', 'email' => 'staff@demo.test', 'password' => $pw]);
        $admin = User::create(['name' => 'Platform Admin', 'email' => 'admin@demo.test', 'password' => $pw]);
        $admin->forceFill(['is_platform_admin' => true])->save();

        $b = Business::create([
            'name' => 'Tindahan ni Rosa (Demo)', 'timezone' => 'Asia/Manila', 'mode' => 'test',
            'pickup_address' => 'Unit 3, Sampaguita St., Brgy. Demo, Quezon City',
            'pickup_instructions' => "Open 10 AM – 7 PM, Mon–Sat. Look for the yellow awning.\nPay in cash or GCash at pickup.",
            'packaging_cost' => 1500, 'payment_fee_bps' => 0, 'margin_floor_bps' => 2000,
            'sales_capture_started_on' => now('Asia/Manila')->subDays(40)->toDateString(),
        ]);
        foreach ([[$owner, 'owner'], [$manager, 'manager'], [$staff, 'staff']] as [$u, $role]) {
            Membership::create(['business_id' => $b->id, 'user_id' => $u->id, 'role' => $role]);
            $u->forceFill(['current_business_id' => $b->id])->save();
        }
        Tenant::set($b, 'owner');
        Auth::setUser($owner);

        $catalog = [
            // sku, name, category, price, cost, opening, sold in last 30 days
            ['MUG-WHT', 'Ceramic Mug — White', 'Mugs', 18000, 9000, 30, 14],
            ['MUG-BLU', 'Ceramic Mug — Blue Glaze', 'Mugs', 22000, 11500, 18, 1],
            ['TEA-CAL', 'Calamansi Tea (10 bags)', 'Tea', 12000, 5500, 40, 9],
            ['TEA-GIN', 'Ginger Salabat (10 bags)', 'Tea', 13000, 6000, 25, 0],
            ['NB-A5', 'A5 Dotted Notebook', 'Stationery', 15000, 7000, 35, 11],
            ['PEN-GEL', 'Gel Pen Set (3)', 'Stationery', 9500, 4000, 50, 2],
            ['STK-PH', 'Sticker Pack — PH Icons', 'Stationery', 6000, 2000, 60, 18],
            ['CND-SMP', 'Sampaguita Soy Candle', 'Home', 28000, 13000, 12, 1],
            ['TWL-HND', 'Cotton Hand Towel', 'Home', 16000, 8500, 20, 3],
            ['BAG-TOT', 'Canvas Tote Bag', 'Accessories', 25000, 12000, 15, 2],
            ['KC-JPN', 'Jeepney Keychain', 'Accessories', 7500, 3000, 45, 6],
            ['GFT-BOX', 'Kraft Gift Box', 'Gifts', 5000, null, 30, 0], // cost intentionally missing
        ];
        $p = [];
        foreach ($catalog as [$sku, $name, $cat, $price, $cost, $open, $sold]) {
            $prod = Product::create(['sku' => $sku, 'name' => $name, 'category' => $cat, 'price' => $price, 'cost' => $cost,
                'cost_updated_at' => $cost ? now()->subDays(10) : null, 'active' => true, 'priority' => in_array($sku, ['CND-SMP', 'TEA-GIN']) ? 2 : 0]);
            StockService::ensureBalance($prod);
            $m = StockService::post($prod, 'opening', $open + $sold, 'Opening count');
            StockMovement::whereKey($m->id)->update(['created_at' => now()->subDays(40)]);
            // spread recorded external sales over the last 30 days
            for ($i = 0; $i < $sold; $i++) {
                $s = StockService::post($prod, 'external_sale', 1, 'Walk-in');
                StockMovement::whereKey($s->id)->update(['created_at' => now()->subDays(random_int(1, 29))->subMinutes(random_int(0, 600))]);
            }
            $p[$sku] = $prod;
        }
        StockService::confirm(array_map(fn ($x) => $x->id, $p), $b->id);

        foreach ([['MUG-BLU', 'TEA-GIN'], ['MUG-WHT', 'TEA-CAL'], ['CND-SMP', 'TWL-HND'], ['NB-A5', 'PEN-GEL']] as [$a, $c]) {
            CompatiblePair::create(['product_a_id' => min($p[$a]->id, $p[$c]->id), 'product_b_id' => max($p[$a]->id, $p[$c]->id)]);
        }
        CategoryPair::create(['category_a' => 'Accessories', 'category_b' => 'Stationery']);

        // A published offer with orders in several states
        $offer = Offer::create([
            'title' => 'Merienda Mug Set', 'price' => 34000, 'starts_at' => now()->subDays(5),
            'ends_at' => now('Asia/Manila')->addDays(9)->endOfDay()->utc(), 'unit_cap' => 15, 'created_by' => $owner->id,
        ]);
        OfferService::syncItems($offer, [['product_id' => $p['MUG-WHT']->id, 'quantity' => 1], ['product_id' => $p['TEA-CAL']->id, 'quantity' => 1]]);
        $offer->update(['price' => 27000, 'caption' => "Merienda Mug Set\n\nGet Ceramic Mug — White + Calamansi Tea (10 bags) for ₱270.00 (regularly ₱300.00).\nPickup at Tindahan ni Rosa. Tap the link to request — we'll confirm your order."]);
        OfferService::publish($offer, $owner);

        $customers = [['Ana Santos', '0917 555 0101', 'facebook'], ['Ben Reyes', '0918 555 0102', 'qr'], ['Carla Cruz', 'carla@example.com', 'facebook'],
            ['Dino Lim', '0919 555 0104', 'messenger'], ['Ella Tan', '0920 555 0105', 'facebook']];
        $orders = [];
        foreach ($customers as $i => [$n, $c, $src]) {
            [$o] = OrderService::submit($offer->fresh(), ['submission_key' => (string) Str::uuid(), 'customer_name' => $n, 'customer_contact' => $c,
                'quantity' => $i === 1 ? 2 : 1, 'source' => $src]);
            $orders[] = $o;
        }
        // Ana: completed & paid; Ben: completed, part-paid; Carla: confirmed awaiting pickup; Dino: declined; Ella: pending
        foreach ([0, 1, 2] as $i) {
            OrderService::confirm($orders[$i], now()->addDays(2), $i === 2 ? $staff->id : null);
        }
        OrderService::complete($orders[0]);
        OrderService::recordPayment($orders[0]->fresh(), 'payment', 27000, 'GCash', 'Ref 1234 (demo)');
        OrderService::complete($orders[1]);
        OrderService::recordPayment($orders[1]->fresh(), 'payment', 27000, 'Cash', null);
        OrderService::decline($orders[3], 'Customer asked to cancel via chat');

        foreach (range(1, 23) as $i) {
            \App\Models\CampaignEvent::create(['offer_id' => $offer->id, 'type' => 'view', 'source' => ['facebook', 'qr', 'messenger'][$i % 3]]);
        }

        Tenant::set(null);
        $this->command?->info("Demo ready. Sign in: owner@demo.test / {$pw} (also manager@, staff@, admin@demo.test)");
    }
}
