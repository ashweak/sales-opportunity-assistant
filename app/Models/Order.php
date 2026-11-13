<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use BelongsToBusiness;

    protected $guarded = ['id'];

    protected $hidden = ['access_token_hash', 'submission_key'];

    const OPEN = ['pending', 'confirmed', 'preparing', 'ready'];
    const CLOSED = ['declined', 'cancelled', 'expired'];

    const STATUS_LABELS = [
        'pending' => 'Pending', 'confirmed' => 'Confirmed', 'preparing' => 'Preparing',
        'ready' => 'Ready for pickup', 'completed' => 'Completed', 'declined' => 'Declined',
        'cancelled' => 'Cancelled', 'expired' => 'Expired',
    ];

    const PAYMENT_LABELS = [
        'unpaid' => 'Unpaid', 'part_paid' => 'Part-paid', 'paid' => 'Paid',
        'part_refunded' => 'Part-refunded', 'refunded' => 'Refunded',
    ];

    protected function casts(): array
    {
        return [
            'promo_consent' => 'boolean',
            'pending_expires_at' => 'datetime',
            'pickup_deadline' => 'datetime',
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function offer()
    {
        return $this->belongsTo(Offer::class);
    }

    public function version()
    {
        return $this->belongsTo(OfferVersion::class, 'offer_version_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function events()
    {
        return $this->hasMany(OrderStatusEvent::class)->orderBy('id');
    }

    public function payments()
    {
        return $this->hasMany(PaymentRecord::class)->orderBy('id');
    }

    public function returns()
    {
        return $this->hasMany(ReturnRecord::class, 'order_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function paymentLabel(): string
    {
        return self::PAYMENT_LABELS[$this->payment_status] ?? $this->payment_status;
    }

    public function isPickupOverdue(): bool
    {
        return in_array($this->status, ['confirmed', 'preparing', 'ready'], true)
            && $this->pickup_deadline && $this->pickup_deadline->isPast();
    }
}
