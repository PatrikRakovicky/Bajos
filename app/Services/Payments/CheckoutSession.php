<?php

namespace App\Services\Payments;

use Carbon\CarbonImmutable;

final readonly class CheckoutSession
{
    public function __construct(
        public string $id,
        public string $url,
        public CarbonImmutable $expiresAt,
    ) {}
}
