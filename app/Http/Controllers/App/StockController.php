<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use App\Support\Audit;
use App\Support\RuleViolation;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StockController extends Controller
{
    public function index(Request $r)
    {
        $b = Tenant::business();
        $q = Product::with('stock')->where('active', true)->orderBy('name');
        if ($s = $r->string('q')->trim()->value()) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('sku', 'like', "%$s%"));
        }
        $products = $q->paginate(50)->withQueryString();
        $recent = StockMovement::with('product', 'user')->latest('id')->limit(15)->get();
        $staleCutoff = now()->subHours($b->stock_freshness_hours);

        return view('app.stock.index', compact('b', 'products', 'recent', 'staleCutoff'));
    }

    public function show(Product $product)
    {
        StockService::ensureBalance($product);

        return view('app.stock.show', [
            'product' => $product->load('stock'),
            'movements' => StockMovement::with('user', 'corrects')->where('product_id', $product->id)->latest('id')->paginate(30),
            'b' => Tenant::business(),
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('business_id', Tenant::id())],
            'type' => 'required|in:opening,receipt,external_sale',
            'quantity' => 'required|integer|min:1|max:100000',
            'reason' => 'nullable|string|max:200',
        ]);
        $p = Product::findOrFail($d['product_id']);
        StockService::post($p, $d['type'], (int) $d['quantity'], $d['reason'] ?? null);

        return back()->with('success', 'Recorded '.str_replace('_', ' ', $d['type'])." for {$p->name}.");
    }

    /** Linked correction for a posted movement — posted movements are never edited. */
    public function correct(Request $r, StockMovement $movement)
    {
        $d = $r->validate(['quantity' => 'required|integer|not_in:0|min:-100000|max:100000', 'reason' => 'required|string|min:3|max:200']);
        if (in_array($movement->type, ['fulfillment', 'return'], true)) {
            throw new RuleViolation('Order-linked movements are corrected through the order (cancel or return).');
        }
        StockService::post($movement->product, 'correction', (int) $d['quantity'], $d['reason'], $movement->id);

        return back()->with('success', 'Correction recorded and linked.');
    }

    public function confirm(Request $r)
    {
        $d = $r->validate(['product_ids' => 'required|array|min:1', 'product_ids.*' => 'integer']);
        $ids = Product::whereIn('id', $d['product_ids'])->pluck('id')->all();
        foreach (Product::whereIn('id', $ids)->get() as $p) {
            StockService::ensureBalance($p);
        }
        $n = StockService::confirm($ids, Tenant::id());
        Audit::log('stock.confirmed', null, ['count' => $n]);

        return back()->with('success', "Confirmed counts for {$n} product(s).");
    }
}
