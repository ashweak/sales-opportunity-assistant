<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\OrderService;
use App\Support\Csv;
use App\Support\Tenant;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_cannot_reach_another_business_records(): void
    {
        [$b1, $owner1] = $this->makeBusiness();
        [$offer1, $p1] = $this->publishedOffer($b1, $owner1);
        [$order1] = OrderService::submit($offer1, $this->submitData());
        [$b2, $owner2] = $this->makeBusiness();
        Tenant::set(null);
        Auth::logout();

        $this->actingAs($owner2);
        foreach (["/app/orders/{$order1->id}", "/app/offers/{$offer1->id}", "/app/products/{$p1->id}/edit", "/app/stock/{$p1->id}"] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post("/app/orders/{$order1->id}/confirm", ['pickup_deadline' => now()->addDay()->toDateTimeString()])->assertNotFound();
        $this->post('/app/stock/movement', ['product_id' => $p1->id, 'type' => 'receipt', 'quantity' => 5])->assertSessionHasErrors('product_id');
        $this->get('/app/export/orders')->assertOk()->assertDontSee('Cust');
        $this->assertSame('pending', Order::withoutGlobalScopes()->find($order1->id)->status);
    }

    public function test_role_matrix_on_sensitive_actions(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer] = $this->publishedOffer($b, $owner);
        [$order] = OrderService::submit($offer, $this->submitData());
        $manager = $this->addMember($b, 'manager');
        $staff = $this->addMember($b, 'staff');
        Tenant::set(null);

        $this->actingAs($staff);
        $this->get('/app/reports')->assertForbidden();
        $this->get('/app/settings')->assertForbidden();
        $this->post("/app/offers/{$offer->id}/publish", ['approve' => 1])->assertForbidden();
        $this->post("/app/orders/{$order->id}/confirm", ['pickup_deadline' => now()->addDay()])->assertForbidden();
        $this->get('/app/export/orders')->assertForbidden();
        $this->get("/app/orders/{$order->id}")->assertForbidden(); // not assigned
        $this->get('/app/products')->assertOk()->assertDontSee('120.00');

        $this->actingAs($manager);
        $this->post("/app/offers/{$offer->id}/publish", ['approve' => 1])->assertForbidden();
        $this->post('/app/settings/pricing', ['margin_floor' => 5, 'payment_fee' => 0, 'packaging_cost' => 0, 'default_discount' => 10, 'reason' => 'cheaper'])->assertForbidden();
        $this->get('/app/export/all')->assertForbidden();
        $this->get('/app/reports')->assertOk();
        $this->post("/app/orders/{$order->id}/confirm", ['pickup_deadline' => now()->addDay()->format('Y-m-d H:i'), 'assigned_to' => $staff->id])->assertRedirect();
        $this->assertSame('confirmed', $order->fresh()->status);

        $this->actingAs($staff);
        $this->get("/app/orders/{$order->id}")->assertOk();
        $this->post("/app/orders/{$order->id}/complete")->assertRedirect();
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_public_page_never_exposes_costs_and_flow_works(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer] = $this->publishedOffer($b, $owner);
        Tenant::set(null);
        Auth::logout();

        $page = $this->get('/s/'.$offer->public_token)->assertOk();
        $page->assertSee('₱350.00')->assertDontSee('₱120.00')->assertDontSee('₱100.00')->assertDontSee('₱220.00')->assertDontSee('contribution');

        $data = $this->submitData();
        $this->post('/s/'.$offer->public_token, $data)->assertOk()->assertSee('Review your request');
        $this->assertSame(0, Order::withoutGlobalScopes()->count());
        $res = $this->post('/s/'.$offer->public_token, $data + ['confirmed' => 1]);
        $res->assertRedirect();
        $receipt = $res->headers->get('Location');
        $this->assertStringNotContainsString('09171234567', $receipt);
        $this->get($receipt)->assertOk()->assertSee('pending')->assertDontSee('₱220.00');
        // duplicate tap → same order
        $this->post('/s/'.$offer->public_token, $data + ['confirmed' => 1])->assertRedirect($receipt);
        $this->assertSame(1, Order::withoutGlobalScopes()->count());
    }

    public function test_receipt_token_guessing_and_reference_do_not_grant_access(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer] = $this->publishedOffer($b, $owner);
        [$order, $token] = OrderService::submit($offer, $this->submitData());
        $this->get('/r/'.$order->reference)->assertNotFound();
        $this->get('/r/'.str_repeat('a', 48))->assertNotFound();
        $this->get('/r/'.$token)->assertOk();
        $this->assertNotSame($token, $order->access_token_hash);
        $this->get('/s/'.str_repeat('a', 32))->assertNotFound();
    }

    public function test_draft_offer_is_not_public(): void
    {
        [$b] = $this->makeBusiness();
        $offer = \App\Models\Offer::create(['title' => 'Draft', 'price' => 100, 'unit_cap' => 1]);
        $this->get('/s/'.$offer->public_token)->assertNotFound();
    }

    public function test_csv_export_neutralises_formulas(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Csv::cell('=HYPERLINK("x")'));
        $this->assertSame("'@SUM(1)", Csv::cell('@SUM(1)'));
        $this->assertSame('-5', Csv::cell('-5'));
        $this->assertSame('Mug', Csv::cell('Mug'));
    }

    public function test_csv_import_preview_validation_and_confirm(): void
    {
        [$b, $owner] = $this->makeBusiness();
        Tenant::set(null);
        $this->actingAs($owner);
        $csv = "sku,name,category,price,cost,opening_stock\nOK-1,Good,Cat,150,70,10\nBAD 2,,Cat,abc,,x\nOK-1,Dup,Cat,10,5,1\nF-1,=cmd(),Cat,10,5,1\n";
        $file = UploadedFile::fake()->createWithContent('p.csv', $csv);
        $res = $this->post('/app/import', ['file' => $file]);
        $import = \App\Models\Import::withoutGlobalScopes()->latest('id')->first();
        $res->assertRedirect("/app/import/{$import->id}");
        $this->assertCount(3, $import->errors);
        $this->post("/app/import/{$import->id}/confirm")->assertSessionHas('error');
        $this->assertSame(0, \App\Models\Product::withoutGlobalScopes()->count());

        $good = UploadedFile::fake()->createWithContent('g.csv', "sku,name,price,cost,opening_stock\nOK-1,Good,150,70,10\n");
        $this->post('/app/import', ['file' => $good]);
        $import = \App\Models\Import::withoutGlobalScopes()->latest('id')->first();
        $this->post("/app/import/{$import->id}/confirm")->assertRedirect('/app/products');
        $p = \App\Models\Product::withoutGlobalScopes()->where('sku', 'OK-1')->first();
        $this->assertSame(15000, $p->price);
        $this->assertSame(10, $p->stock->on_hand);
    }

    public function test_unsafe_upload_rejected(): void
    {
        [$b, $owner] = $this->makeBusiness();
        Tenant::set(null);
        $this->actingAs($owner);
        $php = UploadedFile::fake()->createWithContent('x.php.jpg', '<?php echo 1;');
        $this->post('/app/products', ['sku' => 'S1', 'name' => 'N', 'price' => '10', 'image' => $php, 'active' => 1])->assertSessionHasErrors('image');
    }

    public function test_mfa_challenge_required_when_enabled(): void
    {
        [$b, $owner] = $this->makeBusiness();
        $secret = Totp::secret();
        $owner->forceFill(['mfa_secret' => $secret, 'mfa_enabled_at' => now()])->save();
        Tenant::set(null);
        Auth::logout();
        $this->post('/login', ['email' => $owner->email, 'password' => 'secret-pass-1'])->assertRedirect('/mfa');
        $this->get('/app')->assertRedirect('/mfa');
        $this->post('/mfa', ['code' => '000000'])->assertSessionHas('error');
        $this->post('/mfa', ['code' => Totp::code($secret)])->assertRedirect();
        $this->get('/app')->assertOk();
    }

    public function test_totp_matches_rfc6238_vector(): void
    {
        // RFC 6238 SHA1 test secret "12345678901234567890" at T=59 → 94287082 (last 6: 287082)
        $this->assertSame('287082', Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59));
    }

    public function test_order_submission_is_throttled(): void
    {
        [$b, $owner] = $this->makeBusiness();
        [$offer] = $this->publishedOffer($b, $owner, 50, 50, 100);
        Tenant::set(null);
        Auth::logout();
        $codes = [];
        for ($i = 0; $i < 7; $i++) {
            $codes[] = $this->post('/s/'.$offer->public_token, $this->submitData())->status();
        }
        $this->assertContains(429, $codes);
    }

    public function test_support_access_requires_owner_grant(): void
    {
        [$b, $owner] = $this->makeBusiness();
        $admin = \App\Models\User::create(['name' => 'A', 'email' => 'adm@t.test', 'password' => 'secret-pass-1']);
        $admin->forceFill(['is_platform_admin' => true])->save();
        Tenant::set(null);
        $this->actingAs($admin);
        $this->post("/admin/support/{$b->id}")->assertForbidden();
        \App\Models\SupportGrant::create(['business_id' => $b->id, 'granted_by' => $owner->id, 'reason' => 'help', 'expires_at' => now()->addHour()]);
        $this->post("/admin/support/{$b->id}")->assertRedirect('/app');
        $this->get('/app/products')->assertOk();
        $this->get('/app/products/create')->assertForbidden(); // read-only
        $this->assertTrue(\App\Models\AuditLog::where('action', 'support.entered')->exists());
    }
}
