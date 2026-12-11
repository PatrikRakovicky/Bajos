<?php

namespace App\Services\Payments;

use Carbon\CarbonImmutable;

final readonly class PendingFunds
{
    public function __construct(
        public int $amountCents,
        public CarbonImmutable $availableOn,
    ) {}
}
