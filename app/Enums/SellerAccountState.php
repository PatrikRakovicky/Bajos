<?php

namespace App\Enums;

enum SellerAccountState: string
{
    case Incomplete = 'incomplete';

    case Verifying = 'verifying';

    case Failed = 'failed';

    case DocumentRequired = 'document_required';

    case Rejected = 'rejected';

    case Active = 'active';

    public function label(): string
    {
        return match ($this) {
            self::Incomplete => 'Nedokončené',
            self::Verifying => 'Overuje sa',
            self::Failed => 'Treba opraviť údaje',
            self::DocumentRequired => 'Treba doklad totožnosti',
            self::Rejected => 'Zamietnuté',
            self::Active => 'Overené',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Verifying => 'info',
            self::Incomplete, self::Failed, self::DocumentRequired => 'warning',
            self::Rejected => 'danger',
        };
    }
}
