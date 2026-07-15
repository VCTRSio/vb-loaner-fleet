<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Plugins\PluginSettings;
use App\Support\ApiResponse;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Vctrs\Plugins\VbLoanerFleet\Events\LoanerFuelLow;
use Vctrs\Plugins\VbLoanerFleet\Events\LoanerMileageExceeded;
use Vctrs\Plugins\VbLoanerFleet\Events\LoanerReturnedDirty;
use Vctrs\Plugins\VbLoanerFleet\Http\Requests\ProcessCheckinRequest;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCostEntry;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerLicensePlate;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

class CheckinController extends Controller
{
    public function store(ProcessCheckinRequest $request): JsonResponse
    {
        $uid = app(TenantContext::class)->userId();

        $s = app(PluginSettings::class)->resolve('vb-loaner-fleet');
        $dailyLimitDefault = (int) ($s['dailyMileageLimitDefault'] ?? 100);
        $wearRate = (float) ($s['mileageWearRatePerMile'] ?? 0.15);
        $fuelAlertThreshold = (int) ($s['fuelAlertThreshold'] ?? 2);
        $cleaningCost = (float) ($s['cleaningCostPerDetail'] ?? 25);

        $checkoutId = (string) $request->validated('checkout_id');
        $odometerIn = (int) $request->validated('odometer_in');
        $fuelLevelIn = (int) $request->validated('fuel_level_in');
        $cleaningStatusIn = (string) $request->validated('cleaning_status_in');

        // Locals captured for post-commit event dispatch.
        $mileageExceeded = false;
        $milesDriven = 0;
        $dailyLimit = $dailyLimitDefault;
        $daysOut = 1;
        $vehicleId = '';
        $tenantType = '';
        $tenantId = '';

        DB::transaction(function () use (
            $checkoutId, $odometerIn, $fuelLevelIn, $cleaningStatusIn, $uid,
            $dailyLimitDefault, $wearRate, $cleaningCost,
            &$mileageExceeded, &$milesDriven, &$dailyLimit, &$daysOut,
            &$vehicleId, &$tenantType, &$tenantId,
        ) {
            /** @var LoanerCheckout $checkout */
            $checkout = LoanerCheckout::query()
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->findOrFail($checkoutId);

            $milesDriven = $odometerIn - $checkout->odometer_out;
            $daysOut = (int) max(1, (int) ceil(now()->diffInSeconds($checkout->checked_out_at, true) / 86400));
            $dailyLimit = $checkout->daily_mileage_limit ?? $dailyLimitDefault;
            $mileageExceeded = $milesDriven > $dailyLimit * $daysOut;

            $vehicleId = $checkout->vehicle_id;
            $tenantType = $checkout->tenant_type;
            $tenantId = $checkout->tenant_id;

            $checkout->update([
                'odometer_in' => $odometerIn,
                'fuel_level_in' => $fuelLevelIn,
                'cleaning_status_in' => $cleaningStatusIn,
                'checked_in_at' => now(),
                'miles_driven' => $milesDriven,
                'mileage_exceeded' => $mileageExceeded,
                'status' => 'returned',
            ]);

            $vehicle = LoanerVehicle::whereNull('deleted_at')->find($checkout->vehicle_id);
            if ($vehicle !== null) {
                $vehicle->update([
                    'status' => 'available',
                    'license_plate' => null,
                    'active_license_plate_id' => null,
                    'current_odometer' => $odometerIn,
                    'fuel_level' => $fuelLevelIn,
                    'cleaning_status' => $cleaningStatusIn === 'dirty' ? 'needs_cleaning' : 'clean',
                ]);
            }

            if ($checkout->license_plate_id) {
                LoanerLicensePlate::query()
                    ->where('id', $checkout->license_plate_id)
                    ->update([
                        'status' => 'available',
                        'reserved_checkout_id' => null,
                    ]);
            }

            // Idempotent mileage-wear cost entry (keyed on checkout_id + cost_type).
            if ($milesDriven > 0 && $wearRate > 0) {
                $exists = LoanerCostEntry::query()
                    ->where('checkout_id', $checkoutId)
                    ->where('cost_type', 'mileage_wear')
                    ->exists();

                if (! $exists) {
                    LoanerCostEntry::create([
                        'tenant_type' => $checkout->tenant_type,
                        'tenant_id' => $checkout->tenant_id,
                        'vehicle_id' => $checkout->vehicle_id,
                        'checkout_id' => $checkoutId,
                        'cost_type' => 'mileage_wear',
                        'amount' => number_format($milesDriven * $wearRate, 2, '.', ''),
                        'description' => "{$milesDriven} miles @ \${$wearRate}/mile",
                        'occurred_at' => now(),
                        'created_by' => $uid,
                    ]);
                }
            }

            // QOL DIVERGENCE: core DECLARES cleaningCostPerDetail (manifest default
            // 25.00; schema.ts:228; loaded into settings at service.ts:79) but its
            // returned-dirty handler (inngest.ts returnedDirtyFn) only sets
            // { cleaningStatus: 'needs_cleaning' } and NEVER inserts a cleaning cost
            // entry — unlike mileage_wear, which core DOES insert. Our
            // CostReportController already sums cost_type='cleaning' into
            // cleaningCost/totalCost, so that bucket is permanently $0 until wired.
            // We complete the outlined feature: on a dirty return, insert one
            // cleaning cost entry idempotently per checkout — mirroring the
            // mileage_wear guard above (keyed on checkout_id + cost_type). See
            // docs/superpowers/qol-divergences.md.
            if ($cleaningStatusIn === 'dirty' && $cleaningCost > 0) {
                $cleaningExists = LoanerCostEntry::query()
                    ->where('checkout_id', $checkoutId)
                    ->where('cost_type', 'cleaning')
                    ->exists();

                if (! $cleaningExists) {
                    LoanerCostEntry::create([
                        'tenant_type' => $checkout->tenant_type,
                        'tenant_id' => $checkout->tenant_id,
                        'vehicle_id' => $checkout->vehicle_id,
                        'checkout_id' => $checkoutId,
                        'cost_type' => 'cleaning',
                        'amount' => number_format($cleaningCost, 2, '.', ''),
                        'description' => 'Returned dirty — detail cleaning',
                        'occurred_at' => now(),
                        'created_by' => $uid,
                    ]);
                }
            }
        });

        // Reactive events — dispatched AFTER the transaction commits.
        if ($mileageExceeded) {
            try {
                event(new LoanerMileageExceeded(
                    $checkoutId, $vehicleId, $milesDriven, $dailyLimit, $daysOut, $tenantType, $tenantId,
                ));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if ($cleaningStatusIn === 'dirty') {
            try {
                event(new LoanerReturnedDirty($vehicleId, $tenantType, $tenantId));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if ($fuelLevelIn <= $fuelAlertThreshold) {
            try {
                event(new LoanerFuelLow($vehicleId, $fuelLevelIn, $tenantType, $tenantId));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return ApiResponse::success(['checkoutId' => $checkoutId, 'status' => 'returned', 'milesDriven' => $milesDriven]);
    }
}
