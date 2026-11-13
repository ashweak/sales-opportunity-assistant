<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Models\OpportunityDismissal;
use App\Models\Product;
use App\Services\BundleEvaluator;
use App\Services\OfferService;
use App\Services\OpportunityService;
use App\Support\Audit;
use App\Support\RuleViolation;
use App\Support\Tenant;
use Illuminate\Http\Request;

class OpportunityController extends Controller
{
    public function index()
    {
        $b = Tenant::business();
        $items = OpportunityService::forBusiness($b);
        $history = OpportunityService::history($b);

        return view('app.opportunities', compact('b', 'items', 'history'));
    }

    public function dismiss(Request $r)
    {
        $data = $r->validate(['key' => 'required|string|max:100', 'reason' => 'required|in:not_compatible,not_now,price_not_right,stock_wrong,other']);
        OpportunityDismissal::create([
            'candidate_key' => $data['key'], 'reason' => $data['reason'], 'user_id' => $r->user()->id,
            'until' => now()->addDays($data['reason'] === 'not_compatible' ? 365 : 14),
        ]);
        Audit::log('opportunity.dismissed', null, $data);

        return back()->with('success', 'Suggestion dismissed.');
    }

    /** Create a draft offer from a suggestion and open the editor. */
    public function review(Request $r)
    {
        $b = Tenant::business();
        $lines = OpportunityService::parseKey((string) $r->validate(['key' => 'required|string|max:100'])['key']);
        $products = Product::whereIn('id', $lines->pluck('product_id'))->get()->keyBy('id');
        if ($products->count() !== $lines->count()) {
            throw new RuleViolation('That suggestion is no longer available.');
        }
        $eval = BundleEvaluator::evaluate($b, $lines->map(fn ($l) => ['product' => $products[$l['product_id']], 'quantity' => $l['quantity']])->all());
        $title = $lines->map(fn ($l) => ($l['quantity'] > 1 ? $l['quantity'].'× ' : '').$products[$l['product_id']]->name)->implode(' + ');
        $tz = $b->timezone;
        $offer = Offer::create([
            'title' => mb_substr($title.' Bundle', 0, 120),
            'price' => $eval['price'] ?? $eval['list_total'],
            'starts_at' => now(), 'ends_at' => now($tz)->addDays(7)->endOfDay()->utc(),
            'unit_cap' => max(1, min(10, $eval['capacity'])),
            'opportunity_reason' => mb_substr((string) $r->input('reason'), 0, 250),
            'created_by' => $r->user()->id,
        ]);
        OfferService::syncItems($offer, $lines->all());
        Audit::log('offer.drafted', $offer, ['from' => 'opportunity']);

        return redirect()->route('app.offers.show', $offer)->with('success', 'Draft created. Review the numbers and caption, then publish.');
    }
}
