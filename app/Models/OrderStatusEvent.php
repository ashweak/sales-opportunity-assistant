<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class OrderStatusEvent extends Model
{
    use BelongsToBusiness;

    protected $table = 'order_status_events';
    protected $guarded = ['id'];
    protected function casts(): array { return ['created_at'=>'datetime']; }
    const UPDATED_AT = null;
    public function user() { return $this->belongsTo(User::class); }
}
