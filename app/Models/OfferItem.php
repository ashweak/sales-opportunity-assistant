<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class OfferItem extends Model
{
    use BelongsToBusiness;

    protected $table = 'offer_items';
    protected $guarded = ['id'];
    public function product() { return $this->belongsTo(Product::class); }
    public function offer() { return $this->belongsTo(Offer::class); }
}
