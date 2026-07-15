<?php

namespace Vctrs\Plugins\VbLoanerFleet\Listeners;

use Vctrs\Plugins\VbLoanerFleet\Events\LoanerReturnedDirty;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

class FlagVehicleNeedsCleaning
{
    public function handle(LoanerReturnedDirty $event): void
    {
        // Faithful port of returnedDirtyFn: redundant re-assert (the vehicle
        // is already set to needs_cleaning in processCheckin step 5), kept for
        // parity with core inngest.ts.
        LoanerVehicle::whereNull('deleted_at')
            ->where('id', $event->vehicleId)
            ->update(['cleaning_status' => 'needs_cleaning']);
    }
}
