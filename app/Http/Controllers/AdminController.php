<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Platform administration: account health and limits only — no business content. */
class AdminController extends Controller
{
    public function index(Request $r)
    {
        $businesses = Business::orderBy('name')->get()->map(function (Business $b) {
            return [
                'b' => $b,
                'members' => DB::table('memberships')->where('business_id', $b->id)->count(),
                'products' => DB::table('products')->where('business_id', $b->id)->count(),
                'live_offers' => DB::table('offers')->where('business_id', $b->id)->where('status', 'published')->count(),
                'orders_30d' => DB::table('orders')->where('business_id', $b->id)->where('created_at', '>=', now()->subDays(30))->count(),
                'ai_month' => DB::table('ai_usage')->where('business_id', $b->id)->where('created_at', '>=', now()->startOfMonth())->count(),
                'grant' => $b->activeSupportGrant(),
            ];
        });

        return view('admin.index', ['rows' => $businesses, 'supporting' => $r->session()->get('support_business_id')]);
    }

    public function enterSupport(Request $r, Business $business)
    {
        abort_unless($business->activeSupportGrant(), 403, 'The owner has not granted support access.');
        $r->session()->put('support_business_id', $business->id);
        Audit::log('support.entered', $business, ['admin' => $r->user()->email], $business->id);

        return redirect()->route('app.overview');
    }

    public function exitSupport(Request $r)
    {
        $r->session()->forget('support_business_id');

        return redirect()->route('admin.index');
    }

    public function plan(Request $r, Business $business)
    {
        $plan = $r->validate(['plan' => 'required|in:'.implode(',', array_keys(config('plans')))])['plan'];
        $business->update(['plan' => $plan]);
        Audit::log('admin.plan_changed', $business, ['plan' => $plan], $business->id);

        return back()->with('success', 'Plan updated.');
    }
}
