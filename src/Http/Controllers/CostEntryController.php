<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Vctrs\Plugins\VbLoanerFleet\Http\Requests\StoreCostEntryRequest;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCostEntry;

class CostEntryController extends Controller
{
    public function store(StoreCostEntryRequest $request, string $vehicleId): JsonResponse
    {
        $uid = app(TenantContext::class)->userId();

        LoanerCostEntry::create([
            'vehicle_id' => $vehicleId,
            'checkout_id' => $request->validated('checkout_id'),
            'cost_type' => $request->validated('cost_type'),
            'amount' => $request->validated('amount'),
            'description' => $request->validated('description'),
            'occurred_at' => $request->validated('occurred_at') ?? now(),
            'created_by' => $uid,
        ]);

        return ApiResponse::success(['status' => 'created']);
    }
}
