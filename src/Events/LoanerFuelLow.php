<?php

namespace Vctrs\Plugins\VbLoanerFleet\Events;

use Illuminate\Foundation\Events\Dispatchable;

class LoanerFuelLow
{
    use Dispatchable;

    public function __construct(
        public readonly string $vehicleId,
        public readonly int $fuelLevel,
        public readonly string $tenantType,
        public readonly string $tenantId,
    ) {}
}
