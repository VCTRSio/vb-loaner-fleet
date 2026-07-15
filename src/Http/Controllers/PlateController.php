<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Vctrs\Plugins\StaffHub\StaffDirectory;
use Vctrs\Plugins\VbLoanerFleet\Http\Requests\StorePlateRequest;
use Vctrs\Plugins\VbLoanerFleet\Http\Requests\UpdatePlateRequest;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerLicensePlate;

class PlateController extends Controller
{
    /** License plate pool — was Inertia Loaner/Plates; now the ESM plates-view read. */
    public function index(): JsonResponse
    {
        $plates = LoanerLicensePlate::query()
            ->orderBy('state')
            ->orderBy('tag_number')
            ->get();

        return ApiResponse::success([
            'plates' => $plates,
            'stats' => [
                'total' => $plates->count(),
                'available' => $plates->where('status', 'available')->count(),
                'assigned' => $plates->where('status', 'assigned_to_staff')->count(),
                'reserved' => $plates->where('status', 'reserved')->count(),
                'retired' => $plates->where('status', 'retired')->count(),
            ],
        ]);
    }

    public function store(StorePlateRequest $request): JsonResponse
    {
        $ctx = app(TenantContext::class);
        $assignedStaffId = $request->validated('assigned_staff_id');

        $assignedStaffName = $this->resolveStaffName($ctx, $assignedStaffId);

        LoanerLicensePlate::create([
            'state' => strtoupper(trim((string) $request->validated('state'))),
            'tag_number' => strtoupper(trim((string) $request->validated('tag_number'))),
            'display_label' => $this->trimOrNull($request->validated('display_label')),
            'plate_type' => $this->trimOrNull($request->validated('plate_type')),
            'status' => $assignedStaffId ? 'assigned_to_staff' : 'available',
            'assigned_staff_id' => $assignedStaffId ?: null,
            'assigned_staff_name' => $assignedStaffName,
            'registration_expires_at' => $request->validated('registration_expires_at') ?: null,
            'issued_at' => $request->validated('issued_at') ?: null,
            'notes' => $this->trimOrNull($request->validated('notes')),
        ]);

        return ApiResponse::success(['status' => 'created']);
    }

    public function update(UpdatePlateRequest $request, string $id): JsonResponse
    {
        $ctx = app(TenantContext::class);
        $existing = LoanerLicensePlate::query()->findOrFail($id);

        $assignedStaffId = $request->validated('assigned_staff_id');
        $assignedStaffName = $this->resolveStaffName($ctx, $assignedStaffId);

        $nextStatus = $request->validated('status')
            ?: ($assignedStaffId
                ? 'assigned_to_staff'
                : ($existing->reserved_checkout_id ? 'reserved' : 'available'));

        $existing->update([
            'state' => strtoupper(trim((string) $request->validated('state'))),
            'tag_number' => strtoupper(trim((string) $request->validated('tag_number'))),
            'display_label' => $this->trimOrNull($request->validated('display_label')),
            'plate_type' => $this->trimOrNull($request->validated('plate_type')),
            'assigned_staff_id' => $assignedStaffId ?: null,
            'assigned_staff_name' => $assignedStaffName,
            'registration_expires_at' => $request->validated('registration_expires_at') ?: null,
            'issued_at' => $request->validated('issued_at') ?: null,
            'status' => $nextStatus,
            'notes' => $this->trimOrNull($request->validated('notes')),
        ]);

        return ApiResponse::success(['id' => $existing->id, 'status' => 'updated']);
    }

    private function resolveStaffName(TenantContext $ctx, ?string $assignedStaffId): ?string
    {
        if (! $assignedStaffId) {
            return null;
        }

        // Cross-plugin (staff-hub STAYS in-tree): resolve the staff display name only
        // when the sibling's service class is present. Absent → no name resolved
        // (graceful degradation), the plate still stores the assigned_staff_id.
        if (! class_exists(StaffDirectory::class)) {
            return null;
        }

        $staff = app(StaffDirectory::class)->lookup(
            $ctx->activeTenantType(),
            $ctx->activeTenantId(),
            $assignedStaffId,
        );

        if ($staff === null) {
            throw ValidationException::withMessages([
                'assigned_staff_id' => 'Assigned staff member was not found.',
            ]);
        }

        return $staff['display_name'] ?? null;
    }

    private function trimOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
