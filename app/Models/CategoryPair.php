<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class CategoryPair extends Model
{
    use BelongsToBusiness;

    protected $table = 'category_pairs';
    protected $guarded = ['id'];
}
