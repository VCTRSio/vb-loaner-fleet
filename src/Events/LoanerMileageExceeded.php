<?php

namespace Vctrs\Plugins\VbLoanerFleet\Events;

use Illuminate\Foundation\Events\Dispatchable;

class LoanerMileageExceeded
{
    use Dispatchable;

    public function __construct(
        public readonly string $checkoutId,
        public readonly string $vehicleId,
        public readonly int $milesDriven,
        public readonly int $dailyLimit,
        public readonly int $daysOut,
        public readonly string $tenantType,
        public readonly string $tenantId,
    ) {}
}
