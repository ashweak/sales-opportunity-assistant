<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\CategoryPair;
use App\Models\CompatiblePair;
use App\Models\Product;
use App\Support\Audit;
use App\Support\RuleViolation;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PairingController extends Controller
{
    public function index()
    {
        return view('app.pairings', [
            'pairs' => CompatiblePair::with('productA', 'productB')->latest()->get(),
            'categoryPairs' => CategoryPair::orderBy('category_a')->get(),
            'products' => Product::where('active', true)->orderBy('name')->get(),
            'categories' => Product::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }

    public function store(Request $r)
    {
        $bid = Tenant::id();
        $exists = Rule::exists('products', 'id')->where('business_id', $bid);
        $d = $r->validate(['product_a_id' => ['required', 'integer', $exists], 'product_b_id' => ['required', 'integer', $exists, 'different:product_a_id']]);
        [$a, $b] = [min($d['product_a_id'], $d['product_b_id']), max($d['product_a_id'], $d['product_b_id'])];
        $pair = CompatiblePair::firstOrCreate(['business_id' => $bid, 'product_a_id' => $a, 'product_b_id' => $b]);
        Audit::log('pairing.added', $pair);

        return back()->with('success', 'Pairing approved.');
    }

    public function destroy(CompatiblePair $pair)
    {
        $pair->delete();
        Audit::log('pairing.removed', $pair);

        return back()->with('success', 'Pairing removed.');
    }

    public function storeCategory(Request $r)
    {
        $d = $r->validate(['category_a' => 'required|string|max:60', 'category_b' => 'required|string|max:60']);
        $cats = [trim($d['category_a']), trim($d['category_b'])];
        sort($cats);
        if (! Product::where('category', $cats[0])->exists() || ! Product::where('category', $cats[1])->exists()) {
            throw new RuleViolation('Use categories that exist in your catalog.');
        }
        $cp = CategoryPair::firstOrCreate(['business_id' => Tenant::id(), 'category_a' => $cats[0], 'category_b' => $cats[1]]);
        Audit::log('category_pair.added', $cp);

        return back()->with('success', 'Category mapping saved.');
    }

    public function destroyCategory(CategoryPair $categoryPair)
    {
        $categoryPair->delete();

        return back()->with('success', 'Category mapping removed.');
    }
}
