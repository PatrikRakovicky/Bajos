<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Order extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'checkout_expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'auto_release_at' => 'datetime',
            'disputed_at' => 'datetime',
            'resolved_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    #[Scope]
    protected function involving(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id));
    }

    #[Scope]
    protected function reserving(Builder $query): void
    {
        $query->where('status', OrderStatus::Pending)->where('checkout_expires_at', '>', now());
    }

    protected function number(): Attribute
    {
        return Attribute::get(fn (): string => self::formatNumber($this->id));
    }

    public static function formatNumber(int $id): string
    {
        return 'BJ-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    public function transferGroup(): string
    {
        return 'order_'.$this->id;
    }

    public function shipDeadline(): ?Carbon
    {
        return $this->paid_at?->copy()->addDays((int) config('marketplace.ship_deadline_days'));
    }

    public function isBuyer(?User $user): bool
    {
        return $user !== null && (int) $user->id === (int) $this->buyer_id;
    }

    public function isSeller(?User $user): bool
    {
        return $user !== null && (int) $user->id === (int) $this->seller_id;
    }

    public function canResumeCheckout(): bool
    {
        return $this->status === OrderStatus::Pending
            && filled($this->checkout_url)
            && $this->checkout_expires_at?->isFuture();
    }

    public function canShip(): bool
    {
        return $this->status === OrderStatus::Paid;
    }

    public function canConfirm(): bool
    {
        return $this->status === OrderStatus::Shipped;
    }

    public function canDispute(): bool
    {
        return $this->status === OrderStatus::Shipped;
    }

    public function canCancel(): bool
    {
        return $this->status === OrderStatus::Paid;
    }

    public function isShipOverdue(): bool
    {
        return $this->status === OrderStatus::Paid && $this->shipDeadline()?->isPast() === true;
    }
}
