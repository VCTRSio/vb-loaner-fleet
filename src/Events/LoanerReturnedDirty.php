<?php

namespace Vctrs\Plugins\VbLoanerFleet\Events;

use Illuminate\Foundation\Events\Dispatchable;

class LoanerReturnedDirty
{
    use Dispatchable;

    public function __construct(
        public readonly string $vehicleId,
        public readonly string $tenantType,
        public readonly string $tenantId,
    ) {}
}
