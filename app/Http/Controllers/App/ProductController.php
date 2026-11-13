<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\OfferService;
use App\Services\StockService;
use App\Support\Audit;
use App\Support\Money;
use App\Support\RuleViolation;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $r)
    {
        $q = Product::with('stock')->orderBy('name');
        if ($s = $r->string('q')->trim()->value()) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('sku', 'like', "%$s%")->orWhere('category', 'like', "%$s%"));
        }
        if ($r->input('filter') === 'missing_cost') {
            $q->whereNull('cost');
        }
        if ($r->input('filter') === 'inactive') {
            $q->where('active', false);
        } elseif ($r->input('filter') !== 'all') {
            $q->where('active', true);
        }

        return view('app.products.index', ['products' => $q->paginate(25)->withQueryString(), 'b' => Tenant::business()]);
    }

    public function create()
    {
        return view('app.products.form', ['product' => new Product(['active' => true]), 'categories' => $this->categories()]);
    }

    public function store(Request $r)
    {
        $b = Tenant::business();
        if (Product::count() >= $b->planLimits()['products']) {
            throw new RuleViolation('Your plan product limit is reached.');
        }
        $data = $this->validated($r);
        $opening = (int) $r->validate(['opening_stock' => 'nullable|integer|min:0|max:100000'])['opening_stock'];
        $p = Product::create($data + ['cost_updated_at' => $data['cost'] !== null ? now() : null]);
        StockService::ensureBalance($p);
        if ($opening > 0) {
            StockService::post($p, 'opening', $opening, 'Opening stock');
        }
        Audit::log('product.created', $p, ['sku' => $p->sku]);

        return redirect()->route('app.products.index')->with('success', "Added {$p->name}.");
    }

    public function edit(Product $product)
    {
        return view('app.products.form', ['product' => $product, 'categories' => $this->categories()]);
    }

    public function update(Request $r, Product $product)
    {
        $data = $this->validated($r, $product);
        $costChanged = $data['cost'] !== $product->cost;
        $product->fill($data);
        if ($costChanged) {
            $product->cost_updated_at = $data['cost'] !== null ? now() : null;
        }
        $product->save();
        Audit::log('product.updated', $product, ['cost_changed' => $costChanged]);
        $msg = "Saved {$product->name}.";
        if ($costChanged && ($paused = OfferService::reviewAfterCostChange(Tenant::business(), $product->id))) {
            $msg .= ' '.count($paused).' published offer(s) were paused because the new cost breaks the margin floor.';
        }

        return redirect()->route('app.products.index')->with('success', $msg);
    }

    public function confirmCost(Product $product)
    {
        if (! $product->hasCost()) {
            throw new RuleViolation('Enter a cost first.');
        }
        $product->update(['cost_updated_at' => now()]);
        Audit::log('product.cost_confirmed', $product);

        return back()->with('success', "Cost for {$product->name} confirmed as current.");
    }

    private function validated(Request $r, ?Product $p = null): array
    {
        $bid = Tenant::id();
        $v = $r->validate([
            'sku' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-]+$/', Rule::unique('products')->where('business_id', $bid)->ignore($p?->id)],
            'name' => ['required', 'string', 'max:120', 'not_regex:/^[=+\-@]/'],
            'category' => ['nullable', 'string', 'max:60', 'not_regex:/^[=+\-@]/'],
            'price' => 'required|string|max:15',
            'cost' => 'nullable|string|max:15',
            'priority' => 'nullable|integer|min:0|max:3',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:max_width=4000,max_height=4000',
        ]);
        $price = Money::parse($v['price']);
        $cost = filled($v['cost'] ?? null) ? Money::parse($v['cost']) : null;
        if ($price === null || $price <= 0) {
            throw new RuleViolation('Enter a valid price, like 150 or 150.50.');
        }
        if (filled($v['cost'] ?? null) && $cost === null) {
            throw new RuleViolation('Enter a valid cost, like 90 or 90.25, or leave it blank.');
        }
        $out = [
            'sku' => $v['sku'], 'name' => $v['name'], 'category' => $v['category'] ?? null,
            'price' => $price, 'cost' => $cost, 'priority' => (int) ($v['priority'] ?? 0),
            'active' => $r->boolean('active'),
        ];
        if ($r->hasFile('image')) {
            // Re-encode is not available without extensions; store under a random name, never execute.
            $out['image_path'] = $r->file('image')->store("products/{$bid}", 'public');
        }

        return $out;
    }

    private function categories()
    {
        return Product::whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
    }
}
