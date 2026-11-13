<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class CompatiblePair extends Model
{
    use BelongsToBusiness;

    protected $table = 'compatible_pairs';
    protected $guarded = ['id'];
    public function productA() { return $this->belongsTo(Product::class, 'product_a_id'); }
    public function productB() { return $this->belongsTo(Product::class, 'product_b_id'); }
}
