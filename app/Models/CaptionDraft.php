<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class CaptionDraft extends Model
{
    use BelongsToBusiness;

    protected $table = 'caption_drafts';
    protected $guarded = ['id'];
}
