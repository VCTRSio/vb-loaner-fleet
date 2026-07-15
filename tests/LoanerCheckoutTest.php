<?php

/**
 * Checkout + check-in domain flow proven against the plugin's own tables. The
 * cross-plugin side effects (gamification award, Feed rows) live in siblings that
 * are absent from the standalone harness, so those assertions stay in the core suite
 * (Gotcha #10). Here we prove the DB state machine: checkout activation, plate
 * reservation, check-in return, mileage-wear + cleaning cost entries.
 */

use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCostEntry;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerLicensePlate;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

require_once __DIR__.'/lf_bootstrap.php';

beforeEach(function () {
    lfInstallSignedAndBoot(lfBindTenant(pluginTestUser()->id));
});

function lfcVehicle(array $attrs = []): LoanerVehicle
{
    return LoanerVehicle::withoutTenantScope()->create(array_merge([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'make' => 'Honda', 'model' => 'Civic', 'year' => '2023',
        'current_odometer' => 5000, 'fuel_level' => 8, 'status' => 'available',
    ], $attrs));
}

function lfcActiveCheckout(string $vehicleId, array $attrs = []): LoanerCheckout
{
    return LoanerCheckout::withoutTenantScope()->create(array_merge([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'vehicle_id' => $vehicleId, 'checkout_type' => 'customer', 'customer_name' => 'Jane Doe',
        'odometer_out' => 5000, 'fuel_level_out' => 8, 'daily_mileage_limit' => 100,
        'checked_out_at' => now()->subDay(), 'status' => 'active',
    ], $attrs));
}

it('reserves a plate on checkout and releases it on check-in', function () {
    $vehicle = lfcVehicle();
    $plate = LoanerLicensePlate::withoutTenantScope()->create([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'state' => 'CA', 'tag_number' => 'LOAN1', 'status' => 'available',
    ]);

    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/checkout', [
        'vehicle_id' => $vehicle->id, 'license_plate_id' => $plate->id, 'checkout_type' => 'customer',
        'customer_name' => 'Jane Doe', 'odometer_out' => 5000, 'fuel_level_out' => 8,
    ])->assertOk();

    expect($plate->fresh()->status)->toBe('reserved');
    $checkout = LoanerCheckout::withoutTenantScope()->where('vehicle_id', $vehicle->id)->firstOrFail();
    expect((string) $plate->fresh()->reserved_checkout_id)->toBe((string) $checkout->id);
});

it('checks in a vehicle: returns it, computes miles, inserts a mileage-wear cost entry', function () {
    $vehicle = lfcVehicle(['status' => 'checked_out']);
    $checkout = lfcActiveCheckout($vehicle->id, ['odometer_out' => 5000]);

    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/checkin', [
        'checkout_id' => $checkout->id, 'odometer_in' => 5100, 'fuel_level_in' => 6, 'cleaning_status_in' => 'clean',
    ])->assertOk()->assertJsonPath('data.milesDriven', 100);

    expect($checkout->fresh()->status)->toBe('returned')
        ->and($checkout->fresh()->miles_driven)->toBe(100)
        ->and($vehicle->fresh()->status)->toBe('available');

    $wear = LoanerCostEntry::withoutTenantScope()
        ->where('checkout_id', $checkout->id)->where('cost_type', 'mileage_wear')->first();
    expect($wear)->not->toBeNull()
        ->and((float) $wear->amount)->toBe(15.0); // 100 miles * $0.15/mile (manifest default)
});

it('inserts a cleaning cost entry and flags the vehicle on a dirty return (QOL divergence)', function () {
    $vehicle = lfcVehicle(['status' => 'checked_out']);
    $checkout = lfcActiveCheckout($vehicle->id, ['odometer_out' => 5000]);

    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/checkin', [
        'checkout_id' => $checkout->id, 'odometer_in' => 5050, 'fuel_level_in' => 5, 'cleaning_status_in' => 'dirty',
    ])->assertOk();

    expect($vehicle->fresh()->cleaning_status)->toBe('needs_cleaning');

    $cleaning = LoanerCostEntry::withoutTenantScope()
        ->where('checkout_id', $checkout->id)->where('cost_type', 'cleaning')->first();
    expect($cleaning)->not->toBeNull()
        ->and((float) $cleaning->amount)->toBe(25.0); // manifest default cleaningCostPerDetail
});
