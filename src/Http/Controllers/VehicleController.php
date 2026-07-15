<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Vctrs\Plugins\InventoryHub\InventoryDirectory;
use Vctrs\Plugins\VbLoanerFleet\Http\Requests\StoreVehicleRequest;
use Vctrs\Plugins\VbLoanerFleet\Http\Requests\UpdateVehicleRequest;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerDocument;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerLicensePlate;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

class VehicleController extends Controller
{
    public function show(string $id): JsonResponse
    {
        $vehicle = LoanerVehicle::query()->whereNull('deleted_at')->findOrFail($id);

        $activeCheckout = LoanerCheckout::query()
            ->where('vehicle_id', $vehicle->id)
            ->whereIn('status', ['active', 'overdue'])
            ->orderByDesc('checked_out_at')
            ->first();

        $documents = LoanerDocument::query()
            ->where('vehicle_id', $vehicle->id)
            ->orderByDesc('created_at')
            ->get();

        $activePlate = $vehicle->active_license_plate_id
            ? LoanerLicensePlate::query()->find($vehicle->active_license_plate_id)
            : null;

        return ApiResponse::success([
            'vehicle' => $vehicle,
            'activeCheckout' => $activeCheckout,
            'documents' => $documents,
            'activePlate' => $activePlate,
        ]);
    }

    public function store(StoreVehicleRequest $request): JsonResponse
    {
        $vin = $request->validated('vin');
        $matched = null;

        // Cross-plugin (inventory-hub STAYS in-tree): resolve the VIN against the
        // inventory directory only when the sibling's service class is present.
        // Absent → fall back to the raw request VIN/fields (graceful degradation,
        // mirrors spreadsheets' vault seam).
        if ($vin && class_exists(InventoryDirectory::class)) {
            $ctx = app(TenantContext::class);
            $matched = app(InventoryDirectory::class)->lookupByVin(
                $ctx->activeTenantType(),
                $ctx->activeTenantId(),
                $vin,
            );
        }

        $licensePlate = $request->validated('license_plate');

        LoanerVehicle::create([
            'vin' => $matched !== null ? $matched['vin'] : ($vin ?? null),
            'license_plate' => $licensePlate ? strtoupper($licensePlate) : null,
            'make' => $matched !== null ? $matched['make'] : $request->validated('make'),
            'model' => $matched !== null ? $matched['model'] : $request->validated('model'),
            'year' => $matched !== null && ! empty($matched['year']) ? (string) $matched['year'] : $request->validated('year'),
            'color' => $matched !== null ? $matched['exterior_color'] : ($request->validated('color') ?? null),
            'current_odometer' => $request->validated('current_odometer', 0) ?? 0,
            'fuel_level' => $request->validated('fuel_level', 8) ?? 8,
            'loaner_bay' => $request->validated('loaner_bay') ?? null,
            'notes' => $request->validated('notes') ?? null,
        ]);

        return ApiResponse::success(['status' => 'created']);
    }

    public function update(UpdateVehicleRequest $request, string $id): JsonResponse
    {
        $vehicle = LoanerVehicle::query()->whereNull('deleted_at')->findOrFail($id);

        $patch = [];
        if ($request->has('license_plate')) {
            $lp = $request->validated('license_plate');
            $patch['license_plate'] = $lp ? strtoupper($lp) : null;
        }
        foreach (['make', 'model', 'year', 'color', 'current_odometer', 'fuel_level', 'cleaning_status', 'status', 'loaner_bay', 'notes'] as $field) {
            if ($request->has($field)) {
                $patch[$field] = $request->validated($field);
            }
        }
        if ($request->has('registration_expires_at')) {
            $patch['registration_expires_at'] = $request->validated('registration_expires_at') ?: null;
        }
        if ($request->has('insurance_expires_at')) {
            $patch['insurance_expires_at'] = $request->validated('insurance_expires_at') ?: null;
        }

        if ($patch !== []) {
            $vehicle->update($patch);
        }

        return ApiResponse::success(['id' => $vehicle->id, 'status' => 'updated']);
    }

    public function destroy(string $id): JsonResponse
    {
        $vehicle = LoanerVehicle::query()->whereNull('deleted_at')->findOrFail($id);
        $vehicle->update(['is_active' => false]);

        return ApiResponse::success(['id' => $vehicle->id, 'status' => 'removed']);
    }
}
