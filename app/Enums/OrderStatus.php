<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Disputed = 'disputed';
    case Releasing = 'releasing';
    case Completed = 'completed';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Čaká na platbu',
            self::Paid => 'Zaplatené, čaká na odoslanie',
            self::Shipped => 'Odoslané',
            self::Disputed => 'Spor',
            self::Releasing => 'Vypláca sa predajcovi',
            self::Completed => 'Dokončené',
            self::Refunded => 'Peniaze vrátené',
            self::Cancelled => 'Zrušené',
            self::Expired => 'Platba nedokončená',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'neutral',
            self::Paid => 'info',
            self::Shipped, self::Releasing => 'primary',
            self::Completed => 'success',
            self::Disputed => 'warning',
            self::Refunded, self::Cancelled, self::Expired => 'neutral',
        };
    }

    public function fundsHeld(): bool
    {
        return in_array($this, self::held(), true);
    }

    /** @return list<self> */
    public static function held(): array
    {
        return [self::Paid, self::Shipped, self::Disputed, self::Releasing];
    }
}
