<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\OfferVersion;
use App\Models\Product;
use App\Models\User;
use App\Support\Audit;
use App\Support\RuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Offer lifecycle (plan §8): Draft → Published → Paused / Ended / Archived.
 * Publishing snapshots an immutable version; the public page only shows versions.
 */
class OfferService
{
    /** @param array<int,array{product_id:int,quantity:int}> $lines */
    public static function syncItems(Offer $offer, array $lines): void
    {
        $lines = array_values(array_filter($lines, fn ($l) => ! empty($l['product_id']) && (int) ($l['quantity'] ?? 0) > 0));
        $merged = [];
        foreach ($lines as $l) {
            $merged[(int) $l['product_id']] = ($merged[(int) $l['product_id']] ?? 0) + (int) $l['quantity'];
        }
        if (count($merged) < 1 || count($merged) > 3) {
            throw new RuleViolation('A bundle needs one to three different products.');
        }
        if (array_sum($merged) < 2) {
            throw new RuleViolation('A bundle needs at least two units in total (e.g. two products, or 2× one product).');
        }
        foreach ($merged as $q) {
            if ($q > 20) {
                throw new RuleViolation('Use at most 20 of one product per bundle.');
            }
        }
        $products = Product::withoutGlobalScopes()->where('business_id', $offer->business_id)
            ->whereIn('id', array_keys($merged))->where('active', true)->pluck('id')->all();
        if (count($products) !== count($merged)) {
            throw new RuleViolation('Choose active products from your own catalog.');
        }

        DB::transaction(function () use ($offer, $merged) {
            OfferItem::withoutGlobalScopes()->where('offer_id', $offer->id)->delete();
            foreach ($merged as $pid => $q) {
                OfferItem::create(['business_id' => $offer->business_id, 'offer_id' => $offer->id, 'product_id' => $pid, 'quantity' => $q]);
            }
        });
    }

    public static function evaluate(Offer $offer, ?int $price = null): array
    {
        $offer->load('items.product');

        return BundleEvaluator::evaluate($offer->business, BundleEvaluator::linesFor($offer->items), $price ?? $offer->price);
    }

    /** All blocking problems for publication. Empty = publishable. */
    public static function publishProblems(Offer $offer): array
    {
        $b = $offer->business;
        $offer->load('items.product');
        $p = [];
        if ($offer->items->isEmpty()) {
            return ['Add products to the bundle.'];
        }
        $e = self::evaluate($offer);
        foreach ($e['missing_cost'] as $n) {
            $p[] = "Cost missing for {$n}. Add the cost in Products.";
        }
        foreach ($e['stale_cost'] as $n) {
            $p[] = "Cost for {$n} needs review (older than {$b->cost_review_days} days). Confirm it in Products.";
        }
        foreach ($e['stale_stock'] as $n) {
            $p[] = "Stock for {$n} was not confirmed in the last {$b->stock_freshness_hours} hours. Confirm counts in Stock.";
        }
        if ($e['invalid_denominator']) {
            $p[] = 'Payment fee plus margin floor is 100% or more. Adjust pricing policy in Settings.';
        }
        if ($offer->price <= 0) {
            $p[] = 'Set a selling price.';
        } elseif (! $e['missing_cost'] && ! $e['passes_floor']) {
            $p[] = 'Price is below the minimum of '.\App\Support\Money::format($e['min_price']).' for your '.\App\Support\Money::pct($e['floor_bps']).' margin floor.';
        }
        if ($e['capacity'] < 1) {
            $p[] = 'Not enough free stock to make even one bundle.';
        }
        if ($offer->unit_cap < 1) {
            $p[] = 'Set an offer quantity cap of at least 1.';
        }
        if (! $offer->starts_at || ! $offer->ends_at || $offer->ends_at->lte($offer->starts_at)) {
            $p[] = 'Set a valid start and end date.';
        } elseif ($offer->ends_at->isPast()) {
            $p[] = 'The end date has passed. Choose a future end date.';
        }
        if (! $b->hasPickupPolicy()) {
            $p[] = 'Set your pickup address and instructions in Settings.';
        }
        if ($b->isClosing()) {
            $p[] = 'This business is scheduled for closure.';
        }
        if ($offer->status !== 'published') {
            $active = Offer::withoutGlobalScopes()->where('business_id', $b->id)->where('status', 'published')->count();
            if ($active >= $b->planLimits()['active_offers']) {
                $p[] = 'Your plan allows '.$b->planLimits()['active_offers'].' active offers. End one first.';
            }
        }

        return $p;
    }

    public static function publish(Offer $offer, User $user): OfferVersion
    {
        $role = $user->roleIn($offer->business);
        if ($role !== 'owner') {
            throw new RuleViolation('Only the owner can approve and publish offers.');
        }
        if ($offer->status === 'archived') {
            throw new RuleViolation('Archived offers cannot be published.');
        }
        if ($problems = self::publishProblems($offer)) {
            throw new RuleViolation('This offer cannot be published yet.', $problems);
        }

        return DB::transaction(function () use ($offer, $user) {
            $e = self::evaluate($offer);
            $next = (int) OfferVersion::withoutGlobalScopes()->where('offer_id', $offer->id)->max('version') + 1;
            $v = OfferVersion::create([
                'business_id' => $offer->business_id, 'offer_id' => $offer->id, 'version' => $next,
                'title' => $offer->title, 'price' => $offer->price, 'list_total' => $e['list_total'],
                'cost_total' => $e['cost_total'], 'fixed_cost' => $e['fixed_cost'], 'fee_bps' => $e['fee_bps'],
                'margin_floor_bps' => $e['floor_bps'], 'min_price' => $e['min_price'], 'contribution' => $e['contribution'],
                'items' => $offer->items->map(fn ($i) => [
                    'product_id' => $i->product_id, 'sku' => $i->product->sku, 'name' => $i->product->name,
                    'category' => $i->product->category, 'image' => $i->product->image_path,
                    'quantity' => $i->quantity, 'unit_price' => $i->product->price, 'unit_cost' => $i->product->cost,
                ])->values()->all(),
                'caption' => $offer->caption, 'pickup_note' => $offer->pickup_note,
                'starts_at' => $offer->starts_at, 'ends_at' => $offer->ends_at, 'unit_cap' => $offer->unit_cap,
                'approved_by' => $user->id, 'approved_at' => now(),
            ]);
            $offer->update(['status' => 'published', 'current_version_id' => $v->id, 'pause_reason' => null, 'published_at' => $offer->published_at ?? now()]);
            Audit::log('offer.published', $offer, ['version' => $next, 'price' => $offer->price], $offer->business_id);

            return $v;
        });
    }

    public static function pause(Offer $offer, string $reason): void
    {
        if ($offer->status !== 'published') {
            throw new RuleViolation('Only published offers can be paused.');
        }
        $offer->update(['status' => 'paused', 'pause_reason' => $reason]);
        Audit::log('offer.paused', $offer, ['reason' => $reason], $offer->business_id);
    }

    public static function end(Offer $offer): void
    {
        if (! in_array($offer->status, ['published', 'paused'], true)) {
            throw new RuleViolation('Only published or paused offers can be ended.');
        }
        $offer->update(['status' => 'ended']);
        Audit::log('offer.ended', $offer, [], $offer->business_id);
    }

    public static function archive(Offer $offer): void
    {
        if ($offer->status === 'published') {
            throw new RuleViolation('Pause or end the offer before archiving.');
        }
        $offer->update(['status' => 'archived']);
        Audit::log('offer.archived', $offer, [], $offer->business_id);
    }

    /**
     * After a cost or policy change, pause published offers whose current version
     * no longer meets the floor with today's costs (plan §7). Existing orders keep terms.
     */
    public static function reviewAfterCostChange(Business $b, ?int $productId = null): array
    {
        $paused = [];
        $offers = Offer::withoutGlobalScopes()->where('business_id', $b->id)->where('status', 'published')
            ->when($productId, fn ($q) => $q->whereHas('items', fn ($i) => $i->withoutGlobalScopes()->where('product_id', $productId)))
            ->with(['items.product', 'currentVersion'])->get();
        foreach ($offers as $o) {
            $e = BundleEvaluator::evaluate($b, BundleEvaluator::linesFor($o->items), $o->currentVersion->price);
            if (! $e['passes_floor']) {
                $o->update(['status' => 'paused', 'pause_reason' => 'Costs or margin policy changed: price is below the floor. Review the offer.']);
                Audit::log('offer.auto_paused', $o, ['reason' => 'floor'], $b->id);
                $paused[] = $o->id;
            }
        }

        return $paused;
    }
}
