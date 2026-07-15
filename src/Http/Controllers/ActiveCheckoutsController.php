<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;

class ActiveCheckoutsController extends Controller
{
    public function index(): JsonResponse
    {
        $checkouts = LoanerCheckout::query()
            ->with('vehicle')
            ->whereIn('status', ['active', 'overdue'])
            ->orderByDesc('checked_out_at')
            ->get();

        $data = $checkouts->map(function (LoanerCheckout $checkout): array {
            $vehicle = $checkout->vehicle;

            return [
                'checkout' => $checkout->makeHidden('vehicle')->toArray(),
                'vehicle' => $vehicle === null ? null : [
                    'id' => $vehicle->id,
                    'license_plate' => $vehicle->license_plate,
                    'make' => $vehicle->make,
                    'model' => $vehicle->model,
                    'year' => $vehicle->year,
                    'color' => $vehicle->color,
                    'loaner_bay' => $vehicle->loaner_bay,
                ],
            ];
        })->values()->all();

        return ApiResponse::success(['checkouts' => $data]);
    }
}
