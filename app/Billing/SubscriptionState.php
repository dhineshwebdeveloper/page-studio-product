<?php

namespace App\Billing;

/** A subscription in our own words, read from a payment service. */
class SubscriptionState
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $workspace, // public id we attached when it was started
        public readonly string $status,
        public readonly bool $isGood,
        public readonly ?string $plan,
        public readonly ?string $customer = null,
        public readonly ?int $trialEnd = null,
        public readonly ?int $periodEnd = null,
        public readonly bool $endsAfterPeriod = false,
    ) {}
}
