<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCostEntry;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

class CostReportController extends Controller
{
    /**
     * Per-vehicle monthly cost/mileage aggregation for the active tenant.
     * Mirrors core loaner-fleet router.ts getCostReport (per-vehicle buckets + totals roll-up).
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['sometimes', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $monthStr = $validated['month'] ?? now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d H:i:s', $monthStr.'-01 00:00:00')->startOfMonth();
        $end = $start->copy()->endOfMonth()->setTime(23, 59, 59);

        $vehicles = LoanerVehicle::query()
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->get();

        $costEntries = LoanerCostEntry::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->get();

        $checkouts = LoanerCheckout::query()
            ->where('status', 'returned')
            ->whereBetween('checked_out_at', [$start, $end])
            ->get();

        $report = $vehicles->map(function (LoanerVehicle $v) use ($costEntries, $checkouts) {
            $vCosts = $costEntries->where('vehicle_id', $v->id);
            $vCheckouts = $checkouts->where('vehicle_id', $v->id);

            $totalMiles = $vCheckouts->sum(fn (LoanerCheckout $c) => $c->miles_driven ?? 0);
            $mileageWearCost = $vCosts->where('cost_type', 'mileage_wear')->sum(fn (LoanerCostEntry $c) => (float) $c->amount);
            $fuelCost = $vCosts->where('cost_type', 'fuel')->sum(fn (LoanerCostEntry $c) => (float) $c->amount);
            $cleaningCost = $vCosts->where('cost_type', 'cleaning')->sum(fn (LoanerCostEntry $c) => (float) $c->amount);
            $otherCost = $vCosts
                ->whereNotIn('cost_type', ['mileage_wear', 'fuel', 'cleaning'])
                ->sum(fn (LoanerCostEntry $c) => (float) $c->amount);

            return [
                'vehicleId' => $v->id,
                'licensePlate' => $v->license_plate,
                'make' => $v->make,
                'model' => $v->model,
                'totalMiles' => $totalMiles,
                'mileageWearCost' => $mileageWearCost,
                'fuelCost' => $fuelCost,
                'cleaningCost' => $cleaningCost,
                'otherCost' => $otherCost,
                'totalCost' => $mileageWearCost + $fuelCost + $cleaningCost + $otherCost,
                'checkoutCount' => $vCheckouts->count(),
            ];
        })->all();

        $totals = [
            'totalMiles' => array_sum(array_column($report, 'totalMiles')),
            'totalCost' => array_sum(array_column($report, 'totalCost')),
            'mileageWearCost' => array_sum(array_column($report, 'mileageWearCost')),
            'fuelCost' => array_sum(array_column($report, 'fuelCost')),
            'cleaningCost' => array_sum(array_column($report, 'cleaningCost')),
        ];

        return ApiResponse::success([
            'month' => $monthStr,
            'vehicles' => $report,
            'totals' => $totals,
        ]);
    }
}
