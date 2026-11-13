<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class CampaignEvent extends Model
{
    use BelongsToBusiness;

    protected $table = 'campaign_events';
    protected $guarded = ['id'];
    protected function casts(): array { return ['created_at'=>'datetime']; }
    const UPDATED_AT = null;
}
