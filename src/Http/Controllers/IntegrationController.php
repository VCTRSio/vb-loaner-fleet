<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Vctrs\Plugins\InventoryHub\InventoryDirectory;
use Vctrs\Plugins\StaffHub\StaffDirectory;

/**
 * Cross-plugin integration reads. staff-hub and inventory-hub STAY in the monorepo,
 * so at runtime their services resolve in-process. Each read is guarded with
 * class_exists() so a host that has NOT installed the sibling degrades gracefully
 * (empty list / null) instead of fataling — mirroring spreadsheets' vault seam.
 */
class IntegrationController extends Controller
{
    /**
     * Active Staff Hub employees for the employee-checkout picker (PII-free).
     * Mirrors core listAssignableStaff — delegates to the StaffDirectory service.
     */
    public function assignableStaff(Request $request): JsonResponse
    {
        if (! class_exists(StaffDirectory::class)) {
            return ApiResponse::success(['employees' => []]);
        }

        $ctx = app(TenantContext::class);
        $search = $request->query('search');
        $search = is_string($search) ? $search : null;

        $staff = app(StaffDirectory::class)->listAssignable(
            $ctx->activeTenantType(),
            $ctx->activeTenantId(),
            null,
            $search,
            (int) $request->query('limit', 100),
        );

        return ApiResponse::success(['employees' => $staff]);
    }

    /**
     * Active inventory vehicles for the VIN picker, optional search across
     * vin/stock_number/make/model/trim. Mirrors core listInventoryVehicles.
     */
    public function inventoryVehicles(Request $request): JsonResponse
    {
        if (! class_exists(InventoryDirectory::class)) {
            return ApiResponse::success(['vehicles' => []]);
        }

        $ctx = app(TenantContext::class);
        $search = $request->query('search');
        $search = is_string($search) ? $search : null;

        $vehicles = app(InventoryDirectory::class)->search(
            $ctx->activeTenantType(),
            $ctx->activeTenantId(),
            $search,
            'active',
            (int) $request->query('limit', 20),
        );

        return ApiResponse::success(['vehicles' => $vehicles]);
    }

    /**
     * Look up a single active-tenant inventory vehicle by VIN (case-insensitive).
     * Returns the same safe projection, or null when not found.
     * Mirrors core lookupInventoryVehicle.
     */
    public function lookupInventoryVehicle(string $vin): JsonResponse
    {
        if (! class_exists(InventoryDirectory::class)) {
            return ApiResponse::success(['vehicle' => null]);
        }

        $ctx = app(TenantContext::class);

        $vehicle = app(InventoryDirectory::class)->lookupByVin(
            $ctx->activeTenantType(),
            $ctx->activeTenantId(),
            $vin,
        );

        return ApiResponse::success(['vehicle' => $vehicle]);
    }
}
