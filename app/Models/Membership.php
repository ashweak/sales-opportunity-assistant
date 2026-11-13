<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class Membership extends Model
{
    use BelongsToBusiness;

    protected $table = 'memberships';
    protected $guarded = ['id'];
    protected function casts(): array { return ['role'=>'string']; }
    public function user() { return $this->belongsTo(User::class); }
}
