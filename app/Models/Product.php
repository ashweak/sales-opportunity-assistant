<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use BelongsToBusiness;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'cost_updated_at' => 'datetime'];
    }

    public function stock()
    {
        return $this->hasOne(StockBalance::class);
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function hasCost(): bool
    {
        return $this->cost !== null;
    }

    public function costIsStale(Business $b): bool
    {
        return ! $this->cost_updated_at || $this->cost_updated_at->lt(now()->subDays($b->cost_review_days));
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? asset('storage/'.$this->image_path) : null;
    }
}
