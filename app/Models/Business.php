<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Business extends Model
{
    protected $guarded = ['id'];

    /** Mirror DB defaults so freshly created instances behave like loaded ones. */
    protected $attributes = [
        'timezone' => 'Asia/Manila', 'currency' => 'PHP', 'plan' => 'starter', 'mode' => 'test', 'status' => 'active',
        'accepting_orders' => true, 'margin_floor_bps' => 2000, 'payment_fee_bps' => 0, 'packaging_cost' => 0,
        'default_discount_bps' => 1000, 'pending_hours' => 24, 'pickup_days' => 3, 'stock_freshness_hours' => 24,
        'cost_review_days' => 90, 'slow_window_days' => 30, 'slow_max_units' => 2,
    ];

    protected function casts(): array
    {
        return [
            'accepting_orders' => 'boolean',
            'closure_requested_at' => 'datetime',
            'sales_capture_started_on' => 'date',
        ];
    }

    public function memberships()
    {
        return $this->hasMany(Membership::class);
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'memberships')->withPivot('role')->withTimestamps();
    }

    public function owner(): ?User
    {
        return $this->users()->wherePivot('role', 'owner')->first();
    }

    public function planLimits(): array
    {
        return config('plans.'.$this->plan, config('plans.starter'));
    }

    public function isLive(): bool
    {
        return $this->mode === 'live';
    }

    public function isClosing(): bool
    {
        return $this->status === 'closing';
    }

    /** Public submissions allowed right now? */
    public function canTakeRequests(): bool
    {
        return $this->accepting_orders && ! $this->isClosing();
    }

    public function hasPickupPolicy(): bool
    {
        return filled($this->pickup_address) && filled($this->pickup_instructions);
    }

    public function activeSupportGrant(): ?SupportGrant
    {
        return SupportGrant::withoutGlobalScopes()->where('business_id', $this->id)
            ->whereNull('revoked_at')->where('expires_at', '>', now())->latest()->first();
    }

    /** Convert a UTC timestamp to business-local display */
    public function local($dt, string $format = 'M j, Y g:i A'): string
    {
        return $dt ? $dt->copy()->setTimezone($this->timezone)->format($format) : '—';
    }
}
