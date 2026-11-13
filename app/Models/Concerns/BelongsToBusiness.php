<?php

namespace App\Models\Concerns;

use App\Models\Business;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant isolation: when a business context is active, every query is limited to it
 * and new records are stamped with it. Route-model binding therefore 404s on IDs
 * belonging to another business.
 */
trait BelongsToBusiness
{
    public static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope('business', function (Builder $q) {
            if ($id = Tenant::id()) {
                $q->where($q->getModel()->getTable().'.business_id', $id);
            }
        });

        static::creating(function ($model) {
            if (! $model->business_id && ($id = Tenant::id())) {
                $model->business_id = $id;
            }
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
