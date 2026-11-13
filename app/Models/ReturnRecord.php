<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class ReturnRecord extends Model
{
    use BelongsToBusiness;

    protected $table = 'returns';
    protected $guarded = ['id'];
    protected function casts(): array { return ['created_at'=>'datetime']; }
    const UPDATED_AT = null;
    public function items() { return $this->hasMany(ReturnItem::class, 'return_id'); }
}
