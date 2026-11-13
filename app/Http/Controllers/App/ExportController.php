<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Money;
use App\Support\Tenant;

class ExportController extends Controller
{
    public function download(string $what)
    {
        $b = Tenant::business();
        Audit::log('export.'.$what);
        $stamp = now($b->timezone)->format('Ymd-His');

        return match ($what) {
            'products' => Csv::download("products-$stamp.csv", ['sku', 'name', 'category', 'price', 'cost', 'on_hand', 'reserved', 'active'],
                Product::with('stock')->orderBy('sku')->lazy()->map(fn ($p) => [
                    $p->sku, $p->name, $p->category, Money::input($p->price), Money::input($p->cost),
                    $p->stock?->on_hand ?? 0, $p->stock?->reserved ?? 0, $p->active ? 'yes' : 'no',
                ])),
            'orders' => Csv::download("orders-$stamp.csv", ['reference', 'submitted', 'offer', 'customer', 'contact', 'promo_consent', 'source', 'bundles', 'total', 'status', 'payment', 'paid', 'refunded', 'completed'],
                Order::with('offer')->orderBy('id')->lazy()->map(fn ($o) => [
                    $o->reference, $b->local($o->created_at, 'Y-m-d H:i'), $o->offer?->title, $o->customer_name, $o->customer_contact,
                    $o->promo_consent ? 'yes' : 'no', $o->source, $o->quantity, Money::input($o->total), $o->status, $o->payment_status,
                    Money::input($o->amount_paid), Money::input($o->amount_refunded), $o->completed_at ? $b->local($o->completed_at, 'Y-m-d H:i') : '',
                ])),
            'movements' => Csv::download("stock-movements-$stamp.csv", ['id', 'when', 'sku', 'type', 'quantity', 'balance_after', 'reason', 'corrects', 'user'],
                StockMovement::with('product', 'user')->orderBy('id')->lazy()->map(fn ($m) => [
                    $m->id, $b->local($m->created_at, 'Y-m-d H:i'), $m->product?->sku, $m->type, $m->quantity, $m->balance_after,
                    $m->reason, $m->corrects_movement_id, $m->user?->email,
                ])),
            'all' => $this->all($b, $stamp),
        };
    }

    /** Full account export (JSON) — supports closure and data-portability requests. */
    private function all($b, string $stamp)
    {
        $tables = ['products', 'stock_balances', 'stock_movements', 'compatible_pairs', 'category_pairs', 'offers', 'offer_items',
            'offer_versions', 'orders', 'order_items', 'order_status_events', 'payment_records', 'returns', 'campaign_events', 'audit_logs'];
        $data = ['business' => $b->toArray(), 'exported_at' => now()->toIso8601String()];
        foreach ($tables as $t) {
            $data[$t] = \DB::table($t)->where('business_id', $b->id)->get();
        }
        $data['orders'] = $data['orders']->map(fn ($o) => collect($o)->except(['access_token_hash', 'submission_key']));

        return response()->streamDownload(fn () => print(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
            "account-export-$stamp.json", ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
    }
}
