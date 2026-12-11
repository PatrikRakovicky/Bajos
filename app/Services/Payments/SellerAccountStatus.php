<?php

namespace App\Services\Payments;

use App\Enums\SellerAccountState;

final readonly class SellerAccountStatus
{
    public function __construct(
        public SellerAccountState $state,
        public bool $transfersEnabled,
        public bool $payoutsEnabled,
        public ?string $bankLast4 = null,
    ) {}
}
