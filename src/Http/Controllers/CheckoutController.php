<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use App\Events\FeedEventRequested;
use App\Http\Controllers\Controller;
use App\Plugins\PluginSettings;
use App\Support\ApiResponse;
use App\Support\CustomerDirectory;
use App\Support\EntityReferenceService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Vctrs\Plugins\Gamification\GamificationService;
use Vctrs\Plugins\VbLoanerFleet\Http\Requests\StoreCheckoutRequest;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerLicensePlate;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;
use Vctrs\Plugins\VbLoanerFleet\Support\LoanerRelation;

class CheckoutController extends Controller
{
    /** Checkout form options — was Inertia Loaner/Checkout; now the ESM checkout-view read. */
    public function options(): JsonResponse
    {
        return ApiResponse::success([
            'vehicles' => LoanerVehicle::query()
                ->whereNull('deleted_at')
                ->where('is_active', true)
                ->where('status', 'available')
                ->orderBy('make')
                ->get(),
            'plates' => LoanerLicensePlate::query()
                ->where('status', 'available')
                ->orderBy('tag_number')
                ->get(),
            'defaultMileageLimit' => (int) (app(PluginSettings::class)->resolve('vb-loaner-fleet')['dailyMileageLimitDefault'] ?? 100),
        ]);
    }

    public function store(StoreCheckoutRequest $request): JsonResponse
    {
        $uid = app(TenantContext::class)->userId();

        $checkout = null;

        DB::transaction(function () use ($request, &$checkout) {
            $vehicle = LoanerVehicle::query()
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->findOrFail($request->validated('vehicle_id'));

            if ($vehicle->status !== 'available') {
                throw ValidationException::withMessages([
                    'vehicle_id' => 'This vehicle is not available for checkout.',
                ]);
            }

            $plate = null;
            if ($request->validated('license_plate_id')) {
                $plate = LoanerLicensePlate::query()
                    ->lockForUpdate()
                    ->findOrFail($request->validated('license_plate_id'));

                if ($plate->status !== 'available') {
                    throw ValidationException::withMessages([
                        'license_plate_id' => 'This plate is not available.',
                    ]);
                }
            }

            $checkout = LoanerCheckout::create([
                'vehicle_id' => $vehicle->id,
                'checkout_type' => $request->validated('checkout_type', 'customer'),
                'customer_name' => $request->validated('customer_name'),
                'customer_phone' => $request->validated('customer_phone'),
                'customer_email' => $request->validated('customer_email'),
                'employee_name' => $request->validated('employee_name'),
                'service_advisor_name' => $request->validated('service_advisor_name'),
                'ro_number' => $request->validated('ro_number'),
                'odometer_out' => $request->validated('odometer_out'),
                'fuel_level_out' => $request->validated('fuel_level_out'),
                'checked_out_at' => now(),
                'expected_return_at' => $request->validated('expected_return_at'),
                'daily_mileage_limit' => $request->validated('daily_mileage_limit', 100),
                'status' => 'active',
                'notes' => $request->validated('notes'),
                'license_plate_id' => $plate?->id,
                'license_plate_label' => $plate?->display_label,
                'license_plate_state' => $plate?->state,
                'license_plate_tag_number' => $plate?->tag_number,
            ]);

            $ctx = app(TenantContext::class);
            $tt = $ctx->activeTenantType();
            $tid = $ctx->activeTenantId();
            $uid = $ctx->userId();
            $createdBy = $uid !== '' ? $uid : null;

            // Canonical customer (upsert dedupes email→phone) for a customer checkout.
            $customerId = null;
            if ($checkout->checkout_type === 'customer' && $checkout->customer_name) {
                $customerId = app(CustomerDirectory::class)->upsert($tt, $tid, [
                    'display_name' => (string) $checkout->customer_name,
                    'email' => $checkout->customer_email,
                    'phone' => $checkout->customer_phone,
                ], $createdBy);
            }

            $employeeId = $request->validated('employee_id');
            $serviceAdvisorId = $request->validated('service_advisor_id');

            // Additive: persist the canonical ids alongside the kept name cache.
            $checkout->update([
                'customer_id' => $customerId,
                'employee_id' => $employeeId,
                'service_advisor_id' => $serviceAdvisorId,
            ]);

            $refs = app(EntityReferenceService::class);
            // Holder edge: customer (customer checkout) OR the employee who took it.
            if ($customerId !== null) {
                $refs->link($tt, $tid, LoanerRelation::CHECKOUT_SOURCE_TYPE, (string) $checkout->id,
                    LoanerRelation::CUSTOMER_TARGET_TYPE, $customerId, LoanerRelation::CHECKED_OUT_TO, $createdBy);
            } elseif ($employeeId !== null && $checkout->checkout_type === 'employee') {
                $refs->link($tt, $tid, LoanerRelation::CHECKOUT_SOURCE_TYPE, (string) $checkout->id,
                    LoanerRelation::STAFF_TARGET_TYPE, $employeeId, LoanerRelation::CHECKED_OUT_TO, $createdBy);
            }
            // Advisor edge (any checkout type).
            if ($serviceAdvisorId !== null) {
                $refs->link($tt, $tid, LoanerRelation::CHECKOUT_SOURCE_TYPE, (string) $checkout->id,
                    LoanerRelation::STAFF_TARGET_TYPE, $serviceAdvisorId, LoanerRelation::ADVISED_BY, $createdBy);
            }

            $vehicle->update([
                'status' => 'checked_out',
                'current_odometer' => $checkout->odometer_out,
                'fuel_level' => $checkout->fuel_level_out,
            ]);

            $plate?->update([
                'status' => 'reserved',
                'reserved_checkout_id' => $checkout->id,
            ]);
        });

        if ($checkout !== null) {
            try {
                event(new FeedEventRequested(
                    tenantType: $checkout->tenant_type,
                    tenantId: $checkout->tenant_id,
                    actorType: 'user',
                    actorId: $uid,
                    sourceType: 'vb-loaner-fleet',
                    sourceId: (string) $checkout->id,
                    pluginNamespace: 'vb-loaner-fleet',
                    eventType: 'loaner.checked_out',
                    summary: 'Vehicle checked out to '.($checkout->customer_name ?? $checkout->employee_name ?? 'unknown'),
                ));
            } catch (\Throwable $e) {
                report($e);
            }

            // Cross-plugin (gamification STAYS in-tree): award only when the sibling's
            // service class is present — a disabled/absent gamification plugin silently
            // no-ops the award instead of fataling. Mirrors spreadsheets' vault seam.
            if (class_exists(GamificationService::class)) {
                try {
                    app(GamificationService::class)->award(
                        $uid, $checkout->tenant_type, $checkout->tenant_id,
                        'loaner.checkout.created', 'vb-loaner-fleet', (string) $checkout->id, 'Loaner checkout created', 5,
                    );
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return ApiResponse::success(['id' => $checkout?->id, 'status' => 'checked_out']);
    }
}
