<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockBalance;
use App\Services\ReportService;
use App\Support\Tenant;
use Illuminate\Http\Request;

class OverviewController extends Controller
{
    public function index()
    {
        $b = Tenant::business();
        $pending = Order::where('status', 'pending')->with('offer')->orderBy('pending_expires_at')->limit(8)->get();
        $awaiting = Order::whereIn('status', ['confirmed', 'preparing', 'ready'])->orderBy('pickup_deadline')->limit(8)->get();
        $staleCutoff = now()->subHours($b->stock_freshness_hours);
        $productCount = Product::where('active', true)->count();
        $lowStock = StockBalance::with('product')->whereHas('product', fn ($q) => $q->where('active', true))
            ->whereRaw('on_hand - reserved <= 2')->limit(6)->get();
        $staleStock = StockBalance::whereHas('product', fn ($q) => $q->where('active', true))
            ->where(fn ($q) => $q->whereNull('confirmed_at')->orWhere('confirmed_at', '<', $staleCutoff))->count();
        $missingCost = Product::where('active', true)->whereNull('cost')->count();
        $live = Offer::where('status', 'published')->count();
        [$from, $to, $lf, $lt] = ReportService::period($b, null, null);
        $summary = Tenant::can('view_costs') ? ReportService::summary($b, $from, $to) : null;

        $setup = [
            ['Add products with prices and costs', $productCount > 0 && $missingCost === 0, route('app.products.index')],
            ['Record opening stock and confirm counts', $productCount > 0 && $staleStock === 0, route('app.stock.index')],
            ['Set pickup address and instructions', $b->hasPickupPolicy(), route('app.settings')],
            ['Approve at least one product pairing', \App\Models\CompatiblePair::exists() || \App\Models\CategoryPair::exists(), route('app.pairings')],
            ['Publish a first offer (test mode)', Offer::whereNotNull('current_version_id')->exists(), route('app.opportunities')],
        ];

        return view('app.overview', compact('b', 'pending', 'awaiting', 'lowStock', 'staleStock', 'missingCost', 'live', 'summary', 'lf', 'lt', 'setup'));
    }

    public function switch(Request $r, Business $business)
    {
        abort_unless($r->user()->businesses()->whereKey($business->id)->exists(), 404);
        $r->user()->forceFill(['current_business_id' => $business->id])->save();

        return redirect()->route('app.overview');
    }
}
