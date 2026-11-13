<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class StockBalance extends Model
{
    use BelongsToBusiness;

    protected $table = 'stock_balances';
    protected $guarded = ['id'];
    protected function casts(): array { return ['confirmed_at'=>'datetime']; }
    public function product() { return $this->belongsTo(Product::class); }
    public function available(): int { return max(0, $this->on_hand - $this->reserved); }
}
