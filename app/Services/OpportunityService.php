<?php

namespace App\Services;

use App\Models\Business;
use App\Models\CategoryPair;
use App\Models\CompatiblePair;
use App\Models\Offer;
use App\Models\OpportunityDismissal;
use App\Models\Product;
use App\Models\StockBalance;
use Illuminate\Support\Collection;

/**
 * "Opportunities Today" (plan §6). Deterministic rules only — no invented demand,
 * no success percentages. Candidates come from owner-approved pairs, editable
 * category mappings, and quantity bundles. At most 5 per refresh.
 */
class OpportunityService
{
    const MAX = 5;

    public static function history(Business $b): array
    {
        $start = $b->sales_capture_started_on;
        $days = $start ? (int) $start->copy()->startOfDay()->diffInDays(now()->setTimezone($b->timezone)->startOfDay()) : 0;
        $window = $b->slow_window_days;
        $complete = $start !== null && $days >= $window;

        return [
            'complete' => $complete,
            'days_recorded' => $days,
            'window_days' => $window,
            'since' => now()->subDays($window),
            'started_on' => $start,
        ];
    }

    public static function forBusiness(Business $b): array
    {
        $hist = self::history($b);
        $products = Product::withoutGlobalScopes()->where('business_id', $b->id)->where('active', true)->get()->keyBy('id');
        $balances = StockBalance::withoutGlobalScopes()->where('business_id', $b->id)->get()->keyBy('product_id');
        $sold = $hist['complete'] ? StockService::unitsSold($b->id, $hist['since']) : collect();
        $available = fn ($id) => $balances->get($id)?->available() ?? 0;

        // Pairs already in a live offer and recently dismissed candidates are skipped.
        $liveKeys = Offer::withoutGlobalScopes()->where('business_id', $b->id)->whereIn('status', ['published', 'paused', 'draft'])
            ->with(['items' => fn ($q) => $q->withoutGlobalScopes()])->get()
            ->map(fn ($o) => self::key($o->items->map(fn ($i) => ['id' => $i->product_id, 'q' => $i->quantity])->all()))->flip();
        $dismissed = OpportunityDismissal::withoutGlobalScopes()->where('business_id', $b->id)->where('until', '>', now())->pluck('candidate_key')->flip();

        // Bestseller ranking only within recorded data and only with complete history.
        $best = null;
        if ($hist['complete'] && $sold->isNotEmpty()) {
            $topId = $sold->sortDesc()->keys()->first();
            if ($sold[$topId] > $b->slow_max_units && $products->has($topId)) {
                $best = ['id' => $topId, 'units' => $sold[$topId]];
            }
        }
        $isSlow = fn ($id) => $hist['complete'] && $available($id) > 0 && ($sold[$id] ?? 0) <= $b->slow_max_units;

        $candidates = collect();
        $addPair = function (Product $a, Product $c, string $basis) use (&$candidates) {
            $candidates->push(['lines' => [['product' => $a, 'quantity' => 1], ['product' => $c, 'quantity' => 1]], 'basis' => $basis]);
        };

        foreach (CompatiblePair::withoutGlobalScopes()->where('business_id', $b->id)->get() as $pair) {
            $a = $products->get($pair->product_a_id);
            $c = $products->get($pair->product_b_id);
            if ($a && $c) {
                $addPair($a, $c, 'Owner-approved pairing');
            }
        }
        foreach (CategoryPair::withoutGlobalScopes()->where('business_id', $b->id)->get() as $cp) {
            $as = $products->where('category', $cp->category_a)->filter(fn ($p) => $available($p->id) > 0);
            $cs = $products->where('category', $cp->category_b)->filter(fn ($p) => $available($p->id) > 0);
            // Bounded: prefer slow movers / most stock in each category.
            $rank = fn ($col) => $col->sortByDesc(fn ($p) => [$isSlow($p->id) ? 1 : 0, $p->priority, $available($p->id)])->take(3);
            foreach ($rank($as) as $a) {
                foreach ($rank($cs) as $c) {
                    if ($a->id !== $c->id) {
                        $addPair($a, $c, "Category match: {$cp->category_a} + {$cp->category_b}");
                    }
                }
            }
        }
        // Quantity bundles ("2 for") for products with enough stock.
        foreach ($products as $p) {
            if ($available($p->id) >= 4 && ($isSlow($p->id) || $p->priority > 0 || ! $hist['complete'])) {
                $candidates->push(['lines' => [['product' => $p, 'quantity' => 2]], 'basis' => 'Quantity bundle']);
            }
        }

        $seen = [];
        $out = [];
        foreach ($candidates as $cand) {
            $key = self::key(array_map(fn ($l) => ['id' => $l['product']->id, 'q' => $l['quantity']], $cand['lines']));
            if (isset($seen[$key]) || isset($liveKeys[$key]) || isset($dismissed[$key])) {
                continue;
            }
            $seen[$key] = true;
            $e = BundleEvaluator::evaluate($b, $cand['lines']);
            if ($e['capacity'] < 1) {
                continue;
            }
            $viable = $e['price'] !== null && $e['passes_floor'];
            if (! $viable && ! $e['missing_cost']) {
                continue; // floor price would exceed regular prices: not worthwhile
            }

            $reasons = [];
            $slowUnits = 0;
            foreach ($cand['lines'] as $l) {
                $id = $l['product']->id;
                if ($isSlow($id)) {
                    $reasons[] = "{$l['product']->name}: ".($sold[$id] ?? 0)." sold in the last {$hist['window_days']} days, {$available($id)} free in stock";
                    $slowUnits += $available($id);
                }
                if ($best && $best['id'] === $id) {
                    $reasons[] = "{$l['product']->name}: top seller within recorded data ({$best['units']} units in {$hist['window_days']} days)";
                }
            }
            if (! $hist['complete']) {
                $reasons[] = "Insufficient history ({$hist['days_recorded']} of {$hist['window_days']} days of complete sales recorded) — no trend claims made";
            }

            $priority = array_sum(array_map(fn ($l) => $l['product']->priority, $cand['lines']));
            $out[] = [
                'key' => $key,
                'lines' => $cand['lines'],
                'basis' => $cand['basis'],
                'reasons' => $reasons,
                'eval' => $e,
                'rank' => [$priority, $slowUnits, $e['capacity']],
                'evidence' => [
                    'window' => $hist['complete'] ? $hist['since'] : null,
                    'complete' => $hist['complete'],
                    'freshness' => $e['oldest_confirmation'],
                ],
            ];
        }

        usort($out, fn ($x, $y) => $y['rank'] <=> $x['rank']);

        return array_slice($out, 0, self::MAX);
    }

    /** Canonical key for a bundle: sorted "productId x qty" parts */
    public static function key(array $parts): string
    {
        $s = array_map(fn ($p) => $p['id'].'x'.$p['q'], $parts);
        sort($s);

        return implode('|', $s);
    }

    public static function parseKey(string $key): Collection
    {
        return collect(explode('|', $key))->map(function ($part) {
            [$id, $q] = array_map('intval', explode('x', $part) + [1 => 1]);

            return ['product_id' => $id, 'quantity' => $q];
        })->filter(fn ($l) => $l['product_id'] > 0 && $l['quantity'] > 0)->values();
    }
}
