<?php

namespace App\Services\Payments;

use Carbon\CarbonImmutable;

final readonly class SellerIdentity
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public CarbonImmutable $birthDate,
        public string $addressLine1,
        public string $city,
        public string $postalCode,
        public string $country,
    ) {}
}
