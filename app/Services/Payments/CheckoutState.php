<?php

namespace App\Services\Payments;

final readonly class CheckoutState
{
    /**
     * @param  'open'|'complete'|'expired'  $status
     */
    public function __construct(
        public string $status,
        public bool $paid,
        public ?string $paymentIntentId = null,
        public ?string $chargeId = null,
    ) {}

    public function isPaid(): bool
    {
        return $this->status === 'complete' && $this->paid;
    }

    public function isExpired(): bool
    {
        return $this->status === 'expired';
    }
}
