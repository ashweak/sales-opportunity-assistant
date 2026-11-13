<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class Import extends Model
{
    use BelongsToBusiness;

    protected $table = 'imports';
    protected $guarded = ['id'];
    protected function casts(): array { return ['rows'=>'array','errors'=>'array','confirmed_at'=>'datetime']; }
}
