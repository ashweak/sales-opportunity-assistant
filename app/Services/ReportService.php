<?php

namespace App\Services;

use App\Models\Business;
use App\Models\CampaignEvent;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentRecord;
use App\Models\ReturnRecord;
use Illuminate\Support\Carbon;

/**
 * Measurement rules (plan §16). Sales are "offer-linked (attributed)", never "incremental".
 * Period bounds are business-local days converted to UTC.
 */
class ReportService
{
    public static function period(Business $b, ?string $from, ?string $to): array
    {
        $tz = $b->timezone;
        $start = $from ? Carbon::parse($from, $tz)->startOfDay() : now($tz)->startOfMonth();
        $end = $to ? Carbon::parse($to, $tz)->endOfDay() : now($tz)->endOfDay();
        if ($end->lt($start)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        return [$start->copy()->utc(), $end->copy()->utc(), $start, $end];
    }

    public static function summary(Business $b, Carbon $fromUtc, Carbon $toUtc, ?int $offerId = null): array
    {
        $orders = Order::withoutGlobalScopes()->where('business_id', $b->id)->where('status', 'completed')
            ->whereBetween('completed_at', [$fromUtc, $toUtc])
            ->when($offerId, fn ($q) => $q->where('offer_id', $offerId))->get();
        $ids = $orders->pluck('id');

        $gross = (int) $orders->sum('total');
        $returns = ReturnRecord::withoutGlobalScopes()->whereIn('order_id', $ids)->get();
        $refunds = (int) $returns->sum('refund_amount');
        $nonRecoverable = (int) $returns->sum('non_recoverable_cost');
        $items = OrderItem::withoutGlobalScopes()->whereIn('order_id', $ids)->get();
        $restockedCost = (int) $items->sum(fn ($i) => $i->restocked * $i->unit_cost);
        $consumedCost = (int) $orders->sum('cost_total') - $restockedCost;
        $fees = (int) $orders->sum(fn ($o) => Pricing::fee($o->total, $o->fee_bps));
        $fixed = (int) $orders->sum('fixed_cost_total');
        $net = $gross - $refunds;
        $contribution = $net - $consumedCost - $fees - $fixed - $nonRecoverable;
        $unitsMoved = (int) $items->sum('quantity') - (int) $items->sum('restocked');

        $pay = PaymentRecord::withoutGlobalScopes()->where('business_id', $b->id)->whereBetween('created_at', [$fromUtc, $toUtc])
            ->when($offerId, fn ($q) => $q->whereIn('order_id', Order::withoutGlobalScopes()->where('offer_id', $offerId)->select('id')))->get();
        $cash = (int) $pay->where('kind', 'payment')->sum('amount') - (int) $pay->where('kind', 'refund')->sum('amount');

        $cohort = Order::withoutGlobalScopes()->where('business_id', $b->id)->whereBetween('created_at', [$fromUtc, $toUtc])
            ->when($offerId, fn ($q) => $q->where('offer_id', $offerId));
        $submitted = (clone $cohort)->count();
        $cohortCompleted = (clone $cohort)->where('status', 'completed')->count();

        $views = CampaignEvent::withoutGlobalScopes()->where('business_id', $b->id)->where('type', 'view')
            ->whereBetween('created_at', [$fromUtc, $toUtc])->when($offerId, fn ($q) => $q->where('offer_id', $offerId))->count();

        return [
            'completed_orders' => $orders->count(),
            'gross_sales' => $gross,
            'refunds' => $refunds,
            'net_sales' => $net,
            'consumed_cost' => $consumedCost,
            'fees' => $fees,
            'fixed_costs' => $fixed,
            'non_recoverable' => $nonRecoverable,
            'contribution' => $contribution,
            'order_value' => $orders->count() ? intdiv($net, $orders->count()) : null,
            'cash_collected' => $cash,
            'units_moved' => $unitsMoved,
            'submitted' => $submitted,
            'cohort_completed' => $cohortCompleted,
            'completion_rate_bps' => $submitted ? intdiv($cohortCompleted * 10000, $submitted) : null,
            'page_views' => $views,
            'unpaid_completed' => $orders->whereIn('payment_status', ['unpaid', 'part_paid'])->values(),
        ];
    }

    public static function byOffer(Business $b, Carbon $fromUtc, Carbon $toUtc): array
    {
        return Offer::withoutGlobalScopes()->where('business_id', $b->id)->where('status', '!=', 'draft')->orderByDesc('id')->get()
            ->map(function (Offer $o) use ($b, $fromUtc, $toUtc) {
                $s = self::summary($b, $fromUtc, $toUtc, $o->id);
                $sources = CampaignEvent::withoutGlobalScopes()->where('offer_id', $o->id)->whereBetween('created_at', [$fromUtc, $toUtc])
                    ->selectRaw('source, type, COUNT(*) as n')->groupBy('source', 'type')->get()
                    ->groupBy('source')->map(fn ($g) => $g->pluck('n', 'type'));

                return ['offer' => $o, 's' => $s, 'sources' => $sources];
            })->filter(fn ($r) => $r['s']['submitted'] || $r['s']['completed_orders'] || $r['s']['page_views'] || $r['offer']->status === 'published')
            ->values()->all();
    }

    /** Deterministic, plain-language summary of aggregated results (no AI, no private data leaves). */
    public static function narrative(array $s, string $periodLabel): string
    {
        if (! $s['completed_orders'] && ! $s['submitted']) {
            return "No offer requests were recorded for {$periodLabel}.";
        }
        $m = fn ($v) => \App\Support\Money::format($v);
        $parts = ["For {$periodLabel}, {$s['completed_orders']} offer order(s) were completed for {$m($s['net_sales'])} in attributed net sales"];
        $parts[] = "with an estimated contribution of {$m($s['contribution'])} before overhead";
        $txt = implode(', ', $parts).'.';
        if ($s['submitted']) {
            $txt .= " {$s['cohort_completed']} of {$s['submitted']} requests submitted in this period are completed.";
        }
        if ($s['unpaid_completed']->count()) {
            $txt .= ' '.$s['unpaid_completed']->count().' completed order(s) still show unpaid or part-paid.';
        }
        if ($s['contribution'] < 0) {
            $txt .= ' Contribution is negative: review the price, discount or costs before repeating.';
        }

        return $txt.' These are attributed results, not proof of extra income.';
    }
}
