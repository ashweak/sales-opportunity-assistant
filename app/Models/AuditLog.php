<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use BelongsToBusiness;

    protected $table = 'audit_logs';
    protected $guarded = ['id'];
    protected function casts(): array { return ['details'=>'array','created_at'=>'datetime']; }
    const UPDATED_AT = null;
    public function user() { return $this->belongsTo(User::class); }
}
