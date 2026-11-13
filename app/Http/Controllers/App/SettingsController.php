<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\SupportGrant;
use App\Services\OfferService;
use App\Support\Audit;
use App\Support\Money;
use App\Support\RuleViolation;
use App\Support\Tenant;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index(Request $r)
    {
        $b = Tenant::business();

        return view('app.settings', [
            'b' => $b,
            'gate' => $this->liveGate($b, $r->user()),
            'grant' => $b->activeSupportGrant(),
            'timezones' => \DateTimeZone::listIdentifiers(\DateTimeZone::ASIA),
        ]);
    }

    public function business(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'timezone' => 'required|timezone:all']);
        Tenant::business()->update($d);
        Audit::log('settings.business', Tenant::business(), $d);

        return back()->with('success', 'Business details saved.');
    }

    public function pickup(Request $r)
    {
        $d = $r->validate([
            'pickup_address' => 'required|string|max:255', 'pickup_instructions' => 'required|string|max:1000',
            'pending_hours' => 'required|integer|min:1|max:168', 'pickup_days' => 'required|integer|min:1|max:30',
        ]);
        Tenant::business()->update($d);
        Audit::log('settings.pickup', Tenant::business());

        return back()->with('success', 'Pickup policy saved.');
    }

    public function data(Request $r)
    {
        $d = $r->validate([
            'stock_freshness_hours' => 'required|integer|min:1|max:168',
            'cost_review_days' => 'required|integer|min:7|max:365',
            'slow_window_days' => 'required|integer|min:7|max:180',
            'slow_max_units' => 'required|integer|min:0|max:100',
            'sales_capture_started_on' => 'nullable|date|before_or_equal:today',
        ]);
        Tenant::business()->update($d);
        Audit::log('settings.data_rules', Tenant::business(), $d);

        return back()->with('success', 'Data rules saved.');
    }

    /** Margin floor/fees: owner only, explicit reason, recorded. AI and staff cannot change it. */
    public function pricing(Request $r)
    {
        $b = Tenant::business();
        $d = $r->validate([
            'margin_floor' => 'required|numeric|min:0|max:90',
            'payment_fee' => 'required|numeric|min:0|max:20',
            'packaging_cost' => 'required|string|max:12',
            'default_discount' => 'required|numeric|min:0|max:50',
            'reason' => 'required|string|min:5|max:200',
        ]);
        $pack = Money::parse($d['packaging_cost']);
        if ($pack === null) {
            throw new RuleViolation('Enter a valid packaging cost.');
        }
        $new = [
            'margin_floor_bps' => (int) round($d['margin_floor'] * 100), 'payment_fee_bps' => (int) round($d['payment_fee'] * 100),
            'packaging_cost' => $pack, 'default_discount_bps' => (int) round($d['default_discount'] * 100),
        ];
        if ($new['margin_floor_bps'] + $new['payment_fee_bps'] >= 10000) {
            throw new RuleViolation('Margin floor plus payment fee must be below 100%.');
        }
        $old = $b->only(array_keys($new));
        $b->update($new);
        Audit::log('settings.margin_policy', $b, ['old' => $old, 'new' => $new, 'reason' => $d['reason']]);
        $paused = OfferService::reviewAfterCostChange($b->fresh());

        return back()->with('success', 'Pricing policy saved.'.($paused ? ' '.count($paused).' offer(s) paused for review.' : ''));
    }

    /** Public submission pause switch */
    public function intake(Request $r)
    {
        $b = Tenant::business();
        $b->update(['accepting_orders' => $r->boolean('accepting_orders')]);
        Audit::log('settings.intake', $b, ['accepting_orders' => $b->accepting_orders]);

        return back()->with('success', $b->accepting_orders ? 'Public requests are open.' : 'All public requests are paused. Existing orders are unaffected.');
    }

    public function live(Request $r)
    {
        $b = Tenant::business();
        if ($r->input('mode') === 'test') {
            $b->update(['mode' => 'test']);
            Audit::log('settings.mode', $b, ['mode' => 'test']);

            return back()->with('success', 'Back in test mode.');
        }
        $gate = $this->liveGate($b, $r->user());
        if (collect($gate)->contains(fn ($g) => ! $g['ok'])) {
            throw new RuleViolation('Complete every launch-gate item before going live.');
        }
        $r->validate(['ack' => 'accepted']);
        $b->update(['mode' => 'live']);
        Audit::log('settings.mode', $b, ['mode' => 'live']);

        return back()->with('success', 'Live mode activated.');
    }

    public function grantSupport(Request $r)
    {
        $d = $r->validate(['reason' => 'required|string|max:200', 'hours' => 'required|integer|min:1|max:72']);
        $g = SupportGrant::create(['granted_by' => $r->user()->id, 'reason' => $d['reason'], 'expires_at' => now()->addHours($d['hours'])]);
        Audit::log('support.granted', $g, $d);

        return back()->with('success', 'Support access granted until '.Tenant::business()->local($g->expires_at).'.');
    }

    public function revokeSupport()
    {
        SupportGrant::whereNull('revoked_at')->update(['revoked_at' => now()]);
        Audit::log('support.revoked');

        return back()->with('success', 'Support access revoked.');
    }

    public function closure(Request $r)
    {
        $r->validate(['confirm_name' => 'required|string', 'password' => 'required|current_password']);
        $b = Tenant::business();
        if ($r->input('confirm_name') !== $b->name) {
            throw new RuleViolation('Type the exact business name to confirm.');
        }
        $b->update(['status' => 'closing', 'closure_requested_at' => now(), 'accepting_orders' => false]);
        \App\Models\Offer::where('status', 'published')->update(['status' => 'paused', 'pause_reason' => 'Account closure requested']);
        Audit::log('business.closure_requested', $b);

        return back()->with('success', 'Closure scheduled. New requests stopped. Export your data; you can cancel within 30 days.');
    }

    public function cancelClosure()
    {
        $b = Tenant::business();
        $b->update(['status' => 'active', 'closure_requested_at' => null]);
        Audit::log('business.closure_cancelled', $b);

        return back()->with('success', 'Closure cancelled. Re-open requests and resume offers when ready.');
    }

    public function activity(Request $r)
    {
        return view('app.activity', ['logs' => AuditLog::with('user')->latest('id')->paginate(40), 'b' => Tenant::business()]);
    }

    private function liveGate($b, $user): array
    {
        $active = Product::where('active', true);
        $staleCutoff = now()->subHours($b->stock_freshness_hours);

        return [
            ['label' => 'Owner two-step verification is on', 'ok' => (bool) $user->hasMfa()],
            ['label' => 'Pickup address and instructions set', 'ok' => $b->hasPickupPolicy()],
            ['label' => 'At least one active product', 'ok' => (clone $active)->exists()],
            ['label' => 'Every active product has a cost', 'ok' => ! (clone $active)->whereNull('cost')->exists()],
            ['label' => 'Stock counts confirmed within '.$b->stock_freshness_hours.'h', 'ok' => ! StockBalance::whereHas('product', fn ($q) => $q->where('active', true))
                ->where(fn ($q) => $q->whereNull('confirmed_at')->orWhere('confirmed_at', '<', $staleCutoff))->exists()],
            ['label' => 'Business is not scheduled for closure', 'ok' => ! $b->isClosing()],
            ['label' => 'Operator confirms: budget, hosting/AI terms, data notice, retention, backup restore test, support hours (see README launch gate)', 'ok' => (bool) config('app.launch_gate_confirmed')],
        ];
    }
}
