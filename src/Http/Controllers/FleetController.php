<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

class FleetController extends Controller
{
    /** Fleet overview — was Inertia Loaner/Index; now the ESM fleet-view read. */
    public function index(Request $request): JsonResponse
    {
        $base = LoanerVehicle::query()->whereNull('deleted_at')->where('is_active', true);

        $query = (clone $base);

        if (($status = $request->query('status')) !== null && $status !== 'all') {
            $query->where('status', $status);
        }

        return ApiResponse::success([
            'vehicles' => $query->orderBy('make')->orderBy('model')->get(),
            'stats' => [
                'total' => (clone $base)->count(),
                'available' => (clone $base)->where('status', 'available')->count(),
                'checkedOut' => (clone $base)->where('status', 'checked_out')->count(),
                'maintenance' => (clone $base)->where('status', 'maintenance')->count(),
                'flagged' => (clone $base)->where('status', 'flagged')->count(),
                'overdueCheckouts' => LoanerCheckout::query()
                    ->whereNull('deleted_at')
                    ->where('status', 'active')
                    ->whereNull('checked_in_at')
                    ->whereNotNull('expected_return_at')
                    ->where('expected_return_at', '<', now())
                    ->count(),
            ],
            'filters' => ['status' => $request->query('status', 'all')],
        ]);
    }
}
