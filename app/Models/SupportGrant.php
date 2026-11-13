<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class SupportGrant extends Model
{
    use BelongsToBusiness;

    protected $table = 'support_grants';
    protected $guarded = ['id'];
    protected function casts(): array { return ['expires_at'=>'datetime','revoked_at'=>'datetime']; }
    public function isActive(): bool { return ! $this->revoked_at && $this->expires_at->isFuture(); }
}
