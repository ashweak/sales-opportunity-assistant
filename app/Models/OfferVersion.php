<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class OfferVersion extends Model
{
    use BelongsToBusiness;

    protected $table = 'offer_versions';
    protected $guarded = ['id'];
    protected function casts(): array { return ['items'=>'array','starts_at'=>'datetime','ends_at'=>'datetime','approved_at'=>'datetime']; }
    public function offer() { return $this->belongsTo(Offer::class); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
}
