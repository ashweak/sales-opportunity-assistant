<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Support\Audit;
use App\Support\RuleViolation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Single stock ledger (plan §7–8). Posted movements are append-only; mistakes are
 * fixed with linked corrections. Negative stock is prohibited and external sales
 * cannot consume reserved units.
 */
class StockService
{
    const MANUAL_TYPES = ['opening', 'receipt', 'external_sale', 'correction'];

    public static function ensureBalance(Product $p): StockBalance
    {
        return StockBalance::withoutGlobalScopes()->firstOrCreate(
            ['business_id' => $p->business_id, 'product_id' => $p->id],
            ['on_hand' => 0, 'reserved' => 0]
        );
    }

    /**
     * Lock balances for the given products in consistent (ascending id) order.
     * @return Collection<int, StockBalance> keyed by product_id
     */
    public static function lockBalances(int $businessId, array $productIds): Collection
    {
        $ids = array_values(array_unique($productIds));
        sort($ids);

        return StockBalance::withoutGlobalScopes()->where('business_id', $businessId)
            ->whereIn('product_id', $ids)->orderBy('product_id')->lockForUpdate()->get()->keyBy('product_id');
    }

    /**
     * Post a manual movement. $quantity is always positive except for corrections (signed).
     */
    public static function post(Product $p, string $type, int $quantity, ?string $reason = null, ?int $correctsId = null): StockMovement
    {
        if (! in_array($type, self::MANUAL_TYPES, true)) {
            throw new RuleViolation('Unsupported movement type.');
        }
        if ($type !== 'correction' && $quantity <= 0) {
            throw new RuleViolation('Enter a quantity greater than zero.');
        }
        if ($type === 'correction' && ($quantity === 0 || blank($reason))) {
            throw new RuleViolation('A correction needs a non-zero quantity and a reason.');
        }

        self::ensureBalance($p);

        return DB::transaction(function () use ($p, $type, $quantity, $reason, $correctsId) {
            $bal = self::lockBalances($p->business_id, [$p->id])->get($p->id);
            if ($type === 'opening' && StockMovement::withoutGlobalScopes()->where('product_id', $p->id)->where('type', 'opening')->exists()) {
                throw new RuleViolation('Opening stock was already recorded. Use a receipt or correction instead.');
            }
            $delta = match ($type) {
                'opening', 'receipt' => $quantity,
                'external_sale' => -$quantity,
                'correction' => $quantity,
            };
            $new = $bal->on_hand + $delta;
            if ($new < 0) {
                throw new RuleViolation("Not enough stock: {$p->name} has {$bal->on_hand} on hand.");
            }
            if ($delta < 0 && $new < $bal->reserved) {
                $free = $bal->on_hand - $bal->reserved;
                throw new RuleViolation("Only {$free} unit(s) of {$p->name} are free; {$bal->reserved} are reserved for orders.");
            }
            $bal->on_hand = $new;
            if ($type === 'opening') {
                $bal->confirmed_at = now();
            }
            $bal->save();

            $m = StockMovement::create([
                'business_id' => $p->business_id, 'product_id' => $p->id, 'type' => $type,
                'quantity' => $delta, 'balance_after' => $new, 'reason' => $reason,
                'corrects_movement_id' => $correctsId, 'user_id' => auth()->id(),
            ]);
            Audit::log("stock.$type", $m, ['product' => $p->sku, 'quantity' => $delta, 'reason' => $reason], $p->business_id);

            return $m;
        }, 3);
    }

    /** Owner/manager confirms a physical count matches on-hand (freshness). */
    public static function confirm(array $productIds, int $businessId): int
    {
        return StockBalance::withoutGlobalScopes()->where('business_id', $businessId)
            ->whereIn('product_id', $productIds)->update(['confirmed_at' => now()]);
    }

    /** Units sold (external + fulfilled − restocked returns) per product over a window. */
    public static function unitsSold(int $businessId, $since): Collection
    {
        return StockMovement::withoutGlobalScopes()->where('business_id', $businessId)
            ->whereIn('type', ['external_sale', 'fulfillment', 'return'])
            ->where('created_at', '>=', $since)
            ->selectRaw('product_id, -SUM(quantity) as sold')->groupBy('product_id')
            ->pluck('sold', 'product_id')->map(fn ($v) => max(0, (int) $v));
    }
}
