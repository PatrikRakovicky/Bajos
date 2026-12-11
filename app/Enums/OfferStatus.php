<?php

namespace App\Enums;

enum OfferStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Replaced = 'replaced';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Čaká na odpoveď',
            self::Accepted => 'Prijatá',
            self::Declined => 'Odmietnutá',
            self::Replaced => 'Nahradená novou ponukou',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Accepted => 'success',
            self::Declined => 'danger',
            self::Replaced => 'neutral',
        };
    }
}
