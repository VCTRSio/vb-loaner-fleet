<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Vctrs\Plugins\VbLoanerFleet\Http\Requests\StoreDocumentRequest;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerDocument;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

class DocumentController extends Controller
{
    public function store(StoreDocumentRequest $request, string $vehicleId): JsonResponse
    {
        $uid = app(TenantContext::class)->userId();

        $documentType = $request->validated('document_type');
        $expiresAt = $request->validated('expires_at');

        LoanerDocument::create([
            'vehicle_id' => $vehicleId,
            'document_type' => $documentType,
            'document_name' => $request->validated('document_name'),
            'expires_at' => $expiresAt,
            'uploaded_by' => $uid,
        ]);

        // Patch vehicle registration/insurance expiry if applicable (core parity: 'other' → no patch).
        if ($expiresAt !== null) {
            $column = match ($documentType) {
                'registration' => 'registration_expires_at',
                'insurance' => 'insurance_expires_at',
                default => null,
            };

            if ($column !== null) {
                $vehicle = LoanerVehicle::query()->whereNull('deleted_at')->find($vehicleId);
                if ($vehicle !== null) {
                    $vehicle->update([$column => $expiresAt]);
                }
            }
        }

        return ApiResponse::success(['status' => 'created']);
    }
}
