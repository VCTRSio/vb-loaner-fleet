<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

class HistoryController extends Controller
{
    /** Per-vehicle history — was Inertia Loaner/History; now the ESM history-view read. */
    public function show(string $vehicleId): JsonResponse
    {
        $vehicle = LoanerVehicle::query()
            ->whereNull('deleted_at')
            ->findOrFail($vehicleId);

        $checkouts = LoanerCheckout::query()
            ->whereNull('deleted_at')
            ->where('vehicle_id', $vehicle->id)
            ->orderByDesc('checked_out_at')
            ->get();

        return ApiResponse::success([
            'vehicle' => $vehicle,
            'activeCheckout' => $checkouts->first(
                fn (LoanerCheckout $c) => $c->status === 'active' && $c->checked_in_at === null
            ),
            'checkouts' => $checkouts->values(),
        ]);
    }
}
