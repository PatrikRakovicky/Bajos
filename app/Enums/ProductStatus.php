<?php

namespace App\Enums;

enum ProductStatus: string
{
    case VeryGood = 'very_good';
    case Good = 'good';
    case Normal = 'normal';
    case Bad = 'bad';
    case VeryBad = 'very_bad';

    public function label(): string
    {
        return match ($this) {
            self::VeryGood => 'Veľmi dobrý stav',
            self::Good => 'Dobrý stav',
            self::Normal => 'Normálny stav',
            self::Bad => 'Zlý stav',
            self::VeryBad => 'Veľmi zlý stav',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::VeryGood, self::Good => 'success',
            self::Normal => 'neutral',
            self::Bad => 'warning',
            self::VeryBad => 'danger',
        };
    }
}
