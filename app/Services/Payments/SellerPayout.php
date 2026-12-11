<?php

namespace App\Services\Payments;

use Carbon\CarbonImmutable;

final readonly class SellerPayout
{
    /**
     * @param  'pending'|'in_transit'|'paid'|'failed'|'canceled'  $status
     */
    public function __construct(
        public string $id,
        public int $amountCents,
        public string $currency,
        public string $status,
        public CarbonImmutable $createdAt,
        public CarbonImmutable $arrivalDate,
    ) {}
}
