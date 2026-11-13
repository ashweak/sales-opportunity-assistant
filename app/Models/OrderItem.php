<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    use BelongsToBusiness;

    protected $table = 'order_items';
    protected $guarded = ['id'];
    public $timestamps = false;
    public function product() { return $this->belongsTo(Product::class); }
}
