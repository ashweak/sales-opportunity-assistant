<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Models\Product;
use App\Services\Ai\CaptionService;
use App\Services\OfferService;
use App\Support\Audit;
use App\Support\Money;
use App\Support\RuleViolation;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class OfferController extends Controller
{
    public function index(Request $r)
    {
        $status = $r->input('status');
        $offers = Offer::with('items.product', 'currentVersion')
            ->when($status, fn ($q) => $q->where('status', $status), fn ($q) => $q->where('status', '!=', 'archived'))
            ->latest('updated_at')->paginate(20)->withQueryString();

        return view('app.offers.index', compact('offers', 'status'));
    }

    public function create()
    {
        return view('app.offers.create', ['products' => Product::where('active', true)->orderBy('name')->get()]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['title' => 'required|string|max:120', 'lines' => 'required|array|max:3', 'lines.*.product_id' => 'nullable|integer', 'lines.*.quantity' => 'nullable|integer|min:0|max:20']);
        $b = Tenant::business();
        $offer = Offer::create([
            'title' => $d['title'], 'starts_at' => now(), 'ends_at' => now($b->timezone)->addDays(7)->endOfDay()->utc(),
            'unit_cap' => 10, 'created_by' => $r->user()->id,
        ]);
        try {
            OfferService::syncItems($offer, $d['lines']);
        } catch (RuleViolation $e) {
            $offer->delete();
            throw $e;
        }
        $e = OfferService::evaluate($offer, null);
        $offer->update(['price' => $e['price'] ?? $e['list_total']]);
        Audit::log('offer.drafted', $offer);

        return redirect()->route('app.offers.show', $offer)->with('success', 'Draft created.');
    }

    public function show(Offer $offer)
    {
        $b = Tenant::business();
        $offer->load('items.product.stock', 'currentVersion', 'versions.approver');
        $eval = OfferService::evaluate($offer);
        $problems = OfferService::publishProblems($offer);
        $committed = $offer->committedUnits();
        $orders = $offer->orders()->latest()->limit(10)->get();
        $products = Product::where('active', true)->orderBy('name')->get();
        $draftDiffers = $offer->currentVersion && $this->differs($offer);

        return view('app.offers.show', compact('b', 'offer', 'eval', 'problems', 'committed', 'orders', 'products', 'draftDiffers'));
    }

    public function update(Request $r, Offer $offer)
    {
        if (! $offer->isEditable()) {
            throw new RuleViolation('Archived offers cannot be edited.');
        }
        $b = Tenant::business();
        $d = $r->validate([
            'title' => 'required|string|max:120',
            'price' => 'required|string|max:15',
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after:starts_at',
            'unit_cap' => 'required|integer|min:1|max:1000',
            'caption' => 'nullable|string|max:2000',
            'pickup_note' => 'nullable|string|max:500',
            'lines' => 'sometimes|array|max:3',
            'lines.*.product_id' => 'nullable|integer',
            'lines.*.quantity' => 'nullable|integer|min:0|max:20',
        ]);
        $price = Money::parse($d['price']);
        if ($price === null || $price <= 0) {
            throw new RuleViolation('Enter a valid selling price.');
        }
        if (isset($d['lines'])) {
            OfferService::syncItems($offer, $d['lines']);
        }
        $offer->update([
            'title' => $d['title'], 'price' => $price,
            'starts_at' => Carbon::parse($d['starts_at'], $b->timezone)->utc(),
            'ends_at' => Carbon::parse($d['ends_at'], $b->timezone)->utc(),
            'unit_cap' => $d['unit_cap'], 'caption' => $d['caption'] ?? null, 'pickup_note' => $d['pickup_note'] ?? null,
        ]);
        Audit::log('offer.edited', $offer);
        $msg = in_array($offer->status, ['published', 'paused'], true)
            ? 'Changes saved as a draft. The public page keeps showing the approved version until the owner publishes again.'
            : 'Draft saved.';

        return redirect()->route('app.offers.show', $offer)->with('success', $msg);
    }

    public function publish(Request $r, Offer $offer)
    {
        $r->validate(['approve' => 'accepted']);
        $v = OfferService::publish($offer, $r->user());

        return redirect()->route('app.offers.show', $offer)->with('success', "Published version {$v->version}. Share the link or QR code.");
    }

    public function pause(Request $r, Offer $offer)
    {
        OfferService::pause($offer, $r->validate(['reason' => 'nullable|string|max:200'])['reason'] ?? 'Paused by owner');

        return back()->with('success', 'Offer paused. Existing orders are unaffected.');
    }

    public function end(Offer $offer)
    {
        OfferService::end($offer);

        return back()->with('success', 'Offer ended. Existing orders are unaffected.');
    }

    public function archive(Offer $offer)
    {
        OfferService::archive($offer);

        return redirect()->route('app.offers.index')->with('success', 'Offer archived.');
    }

    public function caption(Request $r, Offer $offer)
    {
        $lang = $r->validate(['language' => 'required|in:en,tl,taglish'])['language'];
        $res = CaptionService::draft($offer, $lang, $r->user()->id);

        return back()->with('caption_draft', $res['text'])->with('caption_provider', $res['provider'])
            ->with($res['note'] ? 'info' : 'success', $res['note'] ?? 'Caption drafted — edit it, then save.');
    }

    private function differs(Offer $o): bool
    {
        $v = $o->currentVersion;
        $items = collect($v->items)->map(fn ($i) => $i['product_id'].'x'.$i['quantity'])->sort()->values()->all();
        $now = $o->items->map(fn ($i) => $i->product_id.'x'.$i->quantity)->sort()->values()->all();

        return $items !== $now || $v->price !== $o->price || $v->title !== $o->title || $v->caption !== $o->caption
            || $v->unit_cap !== $o->unit_cap || ! $v->ends_at->eq($o->ends_at) || ! $v->starts_at->eq($o->starts_at)
            || $v->pickup_note !== $o->pickup_note;
    }
}
