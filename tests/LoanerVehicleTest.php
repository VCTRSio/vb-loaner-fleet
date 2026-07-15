<?php

/**
 * Vehicle CRUD, documents, cost entries and the monthly cost report — the
 * self-contained slices (the VIN-match path delegates to inventory-hub, which stays
 * in core; that assertion lives in the core LoanerFleetVehicleCrudTest, Gotcha #10).
 */

use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCostEntry;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerDocument;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

require_once __DIR__.'/lf_bootstrap.php';

beforeEach(function () {
    lfInstallSignedAndBoot(lfBindTenant(pluginTestUser()->id));
});

function lfvVehicle(array $attrs = []): LoanerVehicle
{
    return LoanerVehicle::withoutTenantScope()->create(array_merge([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'make' => 'Honda', 'model' => 'Civic', 'year' => '2023',
        'current_odometer' => 5000, 'fuel_level' => 8, 'status' => 'available',
    ], $attrs));
}

it('creates a vehicle from raw input (no inventory VIN match)', function () {
    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/vehicles', [
        'make' => 'Toyota', 'model' => 'Camry', 'year' => '2024', 'license_plate' => 'abc123',
    ])->assertOk()->assertJsonPath('status', 'success');

    $v = LoanerVehicle::withoutTenantScope()->where('model', 'Camry')->firstOrFail();
    expect($v->make)->toBe('Toyota')->and($v->license_plate)->toBe('ABC123'); // uppercased
});

it('updates and soft-removes (is_active=false) a vehicle', function () {
    $v = lfvVehicle();

    $this->actingAs(pluginTestUser())->putJson('/api/v1/loaner-fleet/vehicles/'.$v->id, [
        'loaner_bay' => 'B2', 'status' => 'maintenance',
    ])->assertOk();
    expect($v->fresh()->loaner_bay)->toBe('B2')->and($v->fresh()->status)->toBe('maintenance');

    $this->actingAs(pluginTestUser())->deleteJson('/api/v1/loaner-fleet/vehicles/'.$v->id)->assertOk();
    expect($v->fresh()->is_active)->toBeFalse();
});

it('serves the enveloped vehicle detail read', function () {
    $v = lfvVehicle();

    $this->actingAs(pluginTestUser())->getJson('/api/v1/loaner-fleet/vehicles/'.$v->id)
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('data.vehicle.id', $v->id)
        ->assertJsonPath('data.activeCheckout', null);
});

it('stores a registration document and patches the vehicle expiry', function () {
    $v = lfvVehicle();

    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/vehicles/'.$v->id.'/documents', [
        'document_type' => 'registration', 'document_name' => 'Reg 2026', 'expires_at' => '2027-01-01T00:00:00Z',
    ])->assertOk();

    expect(LoanerDocument::withoutTenantScope()->where('vehicle_id', $v->id)->count())->toBe(1)
        ->and($v->fresh()->registration_expires_at)->not->toBeNull();
});

it('stores a cost entry and rolls it up in the monthly cost report', function () {
    $v = lfvVehicle();

    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/vehicles/'.$v->id.'/costs', [
        'cost_type' => 'fuel', 'amount' => 42.50, 'description' => 'Top-up',
    ])->assertOk();

    expect(LoanerCostEntry::withoutTenantScope()->where('vehicle_id', $v->id)->count())->toBe(1);

    $res = $this->actingAs(pluginTestUser())->getJson('/api/v1/loaner-fleet/cost-report?month='.now()->format('Y-m'))
        ->assertOk()->assertJsonPath('status', 'success');
    expect((float) $res->json('data.totals.fuelCost'))->toBe(42.5);
});
