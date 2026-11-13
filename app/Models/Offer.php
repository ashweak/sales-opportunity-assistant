<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Offer extends Model
{
    use BelongsToBusiness;

    protected $guarded = ['id'];

    const STATUSES = ['draft', 'published', 'paused', 'ended', 'archived'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Offer $o) {
            $o->public_token ??= Str::random(32);
        });
    }

    public function items()
    {
        return $this->hasMany(OfferItem::class);
    }

    public function versions()
    {
        return $this->hasMany(OfferVersion::class)->orderByDesc('version');
    }

    public function currentVersion()
    {
        return $this->belongsTo(OfferVersion::class, 'current_version_id');
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function isEditable(): bool
    {
        return $this->status !== 'archived';
    }

    /** Live for new requests: published + within dates (enforced at request time). */
    public function isOpenAt($now = null): bool
    {
        $now ??= now();
        $v = $this->currentVersion;

        return $this->status === 'published' && $v
            && $now->gte($v->starts_at) && $now->lt($v->ends_at);
    }

    /** Bundles committed by orders that still hold or consumed stock (counts toward cap). */
    public function committedUnits(): int
    {
        return (int) Order::withoutGlobalScopes()->where('offer_id', $this->id)
            ->whereNotIn('status', ['declined', 'cancelled', 'expired'])->sum('quantity');
    }

    public function publicUrl(?string $source = null): string
    {
        return route('public.offer', $this->public_token).($source ? '?src='.$source : '');
    }
}
