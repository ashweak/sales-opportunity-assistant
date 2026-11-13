<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Product;
use App\Models\StockBalance;
use Illuminate\Support\Collection;

/**
 * Evaluates a candidate bundle against current catalog, stock and pricing policy.
 * Lines: [['product' => Product, 'quantity' => int], ...]
 */
class BundleEvaluator
{
    public static function evaluate(Business $b, array $lines, ?int $price = null, ?int $floorBps = null): array
    {
        $floorBps ??= $b->margin_floor_bps;
        $C = 0;
        $list = 0;
        $missingCost = [];
        $staleCost = [];
        $staleStock = [];
        $capacity = PHP_INT_MAX;
        $confirmations = [];
        $ids = array_map(fn ($l) => $l['product']->id, $lines);
        $balances = StockBalance::withoutGlobalScopes()->where('business_id', $b->id)
            ->whereIn('product_id', $ids)->get()->keyBy('product_id');

        foreach ($lines as $l) {
            /** @var Product $p */
            $p = $l['product'];
            $q = max(1, (int) $l['quantity']);
            $list += $p->price * $q;
            if (! $p->hasCost()) {
                $missingCost[] = $p->name;
            } else {
                $C += $p->cost * $q;
                if ($p->costIsStale($b)) {
                    $staleCost[] = $p->name;
                }
            }
            $bal = $balances->get($p->id);
            $avail = $bal ? $bal->available() : 0;
            $capacity = min($capacity, intdiv($avail, $q));
            $confirmed = $bal?->confirmed_at;
            if (! $confirmed || $confirmed->lt(now()->subHours($b->stock_freshness_hours))) {
                $staleStock[] = $p->name;
            }
            $confirmations[] = $confirmed;
        }
        $oldestConfirm = in_array(null, $confirmations, true) || ! $confirmations
            ? null : collect($confirmations)->sortBy(fn ($d) => $d->timestamp)->first();
        if ($capacity === PHP_INT_MAX) {
            $capacity = 0;
        }

        $F = (int) $b->packaging_cost;
        $r = (int) $b->payment_fee_bps;
        $min = $missingCost ? null : Pricing::minPrice($C, $F, $r, $floorBps);

        if ($price === null) {
            $price = self::proposePrice($list, $min, (int) $b->default_discount_bps);
        }

        $priceable = ! $missingCost && $price !== null;
        $contribution = $priceable ? Pricing::contribution($price, $C, $F, $r) : null;
        $margin = $priceable ? Pricing::marginBps($price, $C, $F, $r) : null;
        $passes = $priceable && $price > 0 && Pricing::passesFloor($price, $C, $F, $r, $floorBps);

        return [
            'cost_total' => $C, 'fixed_cost' => $F, 'fee_bps' => $r, 'fee' => Pricing::fee($price ?? 0, $r),
            'floor_bps' => $floorBps, 'list_total' => $list, 'min_price' => $min,
            'price' => $price, 'contribution' => $contribution, 'margin_bps' => $margin,
            'passes_floor' => $passes, 'capacity' => $capacity,
            'missing_cost' => $missingCost, 'stale_cost' => $staleCost, 'stale_stock' => $staleStock,
            'oldest_confirmation' => $oldestConfirm,
            'invalid_denominator' => ! $missingCost && $min === null,
        ];
    }

    /**
     * Proposed price: list total less the default discount, rounded down to the peso,
     * but never below the floor minimum (rounded up to the peso). Null when the
     * floor minimum exceeds the regular list total (offer not worthwhile).
     */
    public static function proposePrice(int $list, ?int $min, int $discountBps): ?int
    {
        $discounted = intdiv($list * (10000 - $discountBps), 10000);
        $discounted = intdiv($discounted, 100) * 100;
        if ($min === null) {
            return $discounted;
        }
        $minPeso = Pricing::ceilDiv($min, 100) * 100;
        $p = max($discounted, $minPeso);

        return $p > $list ? null : $p;
    }

    /** Build lines from offer items */
    public static function linesFor(Collection $items): array
    {
        return $items->map(fn ($i) => ['product' => $i->product, 'quantity' => $i->quantity])->all();
    }
}
