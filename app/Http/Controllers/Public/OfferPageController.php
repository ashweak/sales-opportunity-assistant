<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\CampaignEvent;
use App\Models\Offer;
use App\Models\StockBalance;
use App\Services\OrderService;
use App\Support\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Customer-facing pages. Only the approved version's public fields are rendered:
 * never costs, stock movements, notes, customer lists or reports.
 */
class OfferPageController extends Controller
{
    const SOURCES = ['facebook', 'qr', 'messenger', 'instagram', 'other', 'direct'];

    public function show(Request $r, string $token)
    {
        $offer = $this->find($token);
        $v = $offer->currentVersion;
        $b = $offer->business;
        $src = in_array($r->query('src'), self::SOURCES, true) ? $r->query('src') : 'direct';

        // Approximate page counts: one per session per offer, obvious bots excluded.
        $seenKey = 'seen_offer_'.$offer->id;
        if (! $r->session()->has($seenKey) && ! preg_match('/bot|crawl|spider|preview|facebookexternalhit|slurp/i', (string) $r->userAgent())) {
            $r->session()->put($seenKey, true);
            CampaignEvent::create(['business_id' => $b->id, 'offer_id' => $offer->id, 'type' => 'view', 'source' => $src,
                'visitor_hash' => hash('sha256', $r->session()->getId().$offer->id)]);
        }

        $open = $offer->isOpenAt() && $b->canTakeRequests();
        $available = 0;
        if ($open) {
            $bal = StockBalance::withoutGlobalScopes()->where('business_id', $b->id)
                ->whereIn('product_id', collect($v->items)->pluck('product_id'))->get()->keyBy('product_id');
            $stockCap = collect($v->items)->map(fn ($i) => intdiv($bal->get($i['product_id'])?->available() ?? 0, $i['quantity']))->min();
            $available = max(0, min($stockCap, $v->unit_cap - $offer->committedUnits()));
        }
        $state = match (true) {
            $offer->status === 'paused' || ! $b->canTakeRequests() => 'paused',
            in_array($offer->status, ['ended', 'archived'], true) || now()->gte($v->ends_at) => 'ended',
            now()->lt($v->starts_at) => 'upcoming',
            $available < 1 => 'unavailable',
            default => 'open',
        };

        return view('public.offer', [
            'offer' => $offer, 'v' => $v, 'b' => $b, 'state' => $state, 'available' => $available,
            'src' => $src, 'submissionKey' => Str::uuid()->toString(),
        ]);
    }

    public function submit(Request $r, string $token)
    {
        $offer = $this->find($token);
        // Honeypot: bots fill hidden fields → silently show the form again.
        if (filled($r->input('website'))) {
            return back();
        }
        $d = $r->validate([
            'quantity' => 'required|integer|min:1|max:10',
            'customer_name' => 'required|string|min:2|max:80',
            'customer_contact' => ['required', 'string', 'max:80', 'regex:/^(\+?\d[\d\s\-]{6,18}|[^@\s]+@[^@\s]+\.[^@\s]+)$/'],
            'promo_consent' => 'nullable|boolean',
            'submission_key' => 'required|uuid',
            'src' => 'nullable|in:'.implode(',', self::SOURCES),
        ], ['customer_contact.regex' => 'Enter a mobile number or email address so the shop can reach you.']);

        // Step 2 of the customer journey: review before the request is created.
        if (! $r->boolean('confirmed')) {
            return view('public.review', ['offer' => $offer, 'v' => $offer->currentVersion, 'b' => $offer->business, 'd' => $d]);
        }

        // Progressive limit: too many open requests from the same contact for this offer.
        $open = \App\Models\Order::withoutGlobalScopes()->where('offer_id', $offer->id)->where('customer_contact', $d['customer_contact'])
            ->where('status', 'pending')->count();
        if ($open >= 2) {
            return back()->withInput()->with('error', 'You already have pending requests for this offer. Please wait for the shop to confirm them.');
        }

        try {
            [$order, $plainToken] = OrderService::submit($offer, $d + ['source' => $d['src'] ?? 'direct']);
        } catch (RuleViolation $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($plainToken === null) {
            // Duplicate tap: the original request already exists. Its private link was shown then.
            $prev = $r->session()->get('receipt_'.$d['submission_key']);

            return $prev ? redirect()->route('public.receipt', $prev)
                : back()->with('error', 'This request was already submitted. Check the receipt page you were shown.');
        }
        $r->session()->put('receipt_'.$d['submission_key'], $plainToken);

        return redirect()->route('public.receipt', $plainToken)->with('just_submitted', true);
    }

    public function receipt(string $token)
    {
        $order = OrderService::findByToken($token);
        abort_unless($order, 404);
        $order->load('items');
        $b = $order->business;
        $v = \App\Models\OfferVersion::withoutGlobalScopes()->find($order->offer_version_id);

        return view('public.receipt', compact('order', 'b', 'v', 'token'));
    }

    private function find(string $token): Offer
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token), 404);
        $offer = Offer::withoutGlobalScopes()->where('public_token', $token)->with('currentVersion', 'business')->first();
        abort_unless($offer && $offer->currentVersion && $offer->status !== 'draft', 404);

        return $offer;
    }
}
