<?php

namespace App\Services\Payments;

final readonly class SellerBalance
{
    public function __construct(
        public int $availableCents,
        public int $pendingCents,
        public string $currency,
    ) {}
}
