<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use BelongsToBusiness;

    protected $table = 'stock_movements';
    protected $guarded = ['id'];
    protected function casts(): array { return ['created_at'=>'datetime']; }
    const UPDATED_AT = null;
    public function product() { return $this->belongsTo(Product::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function corrects() { return $this->belongsTo(StockMovement::class, 'corrects_movement_id'); }
}
