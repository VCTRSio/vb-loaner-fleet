<?php

/**
 * Cross-plugin integration reads — GRACEFUL-DEGRADATION path (Gotcha #10).
 *
 * inventory-hub, staff-hub and gamification STAY in the monorepo, so at runtime
 * their services resolve in-process. In this STANDALONE harness they are absent, so
 * each integration read must degrade to an empty/null projection (class_exists guard)
 * rather than fatal. That absent-sibling degradation is exactly what this suite
 * proves. The present-sibling assertions (real VIN match, real staff lookup, real
 * gamification award) require the siblings and stay in the core
 * LoanerFleetIntegrationReadsTest / LoanerFleetVehicleCrudTest / LoanerFleetPlateCrudTest.
 */

use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

require_once __DIR__.'/lf_bootstrap.php';

beforeEach(function () {
    lfInstallSignedAndBoot(lfBindTenant(pluginTestUser()->id));
});

it('assignable-staff degrades to an empty list when staff-hub is absent', function () {
    if (class_exists(\Vctrs\Plugins\StaffHub\StaffDirectory::class)) {
        $this->markTestSkipped('staff-hub present in this harness — present-path coverage lives in core.');
    }

    $this->actingAs(pluginTestUser())->getJson('/api/v1/loaner-fleet/assignable-staff')
        ->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('data.employees', []);
});

it('inventory-vehicles reads degrade to empty/null when inventory-hub is absent', function () {
    if (class_exists(\Vctrs\Plugins\InventoryHub\InventoryDirectory::class)) {
        $this->markTestSkipped('inventory-hub present in this harness — present-path coverage lives in core.');
    }

    $this->actingAs(pluginTestUser())->getJson('/api/v1/loaner-fleet/inventory-vehicles')
        ->assertOk()->assertJsonPath('data.vehicles', []);

    $this->actingAs(pluginTestUser())->getJson('/api/v1/loaner-fleet/inventory-vehicles/1HGCM82633A004352')
        ->assertOk()->assertJsonPath('data.vehicle', null);
});

it('creates a vehicle from the raw VIN when inventory-hub is absent (no match, no fatal)', function () {
    if (class_exists(\Vctrs\Plugins\InventoryHub\InventoryDirectory::class)) {
        $this->markTestSkipped('inventory-hub present in this harness — VIN-match coverage lives in core.');
    }

    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/vehicles', [
        'vin' => '1HGCM82633A004352', 'make' => 'Honda', 'model' => 'Accord', 'year' => '2003',
    ])->assertOk();

    $v = LoanerVehicle::withoutTenantScope()->where('vin', '1HGCM82633A004352')->firstOrFail();
    expect($v->make)->toBe('Honda')->and($v->model)->toBe('Accord');
});

it('checks out without fataling when gamification is absent (award silently skipped)', function () {
    if (class_exists(\Vctrs\Plugins\Gamification\GamificationService::class)) {
        $this->markTestSkipped('gamification present in this harness — award coverage lives in core.');
    }

    $vehicle = LoanerVehicle::withoutTenantScope()->create([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'make' => 'Honda', 'model' => 'Civic', 'year' => '2023',
        'current_odometer' => 5000, 'fuel_level' => 8, 'status' => 'available',
    ]);

    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/checkout', [
        'vehicle_id' => $vehicle->id, 'checkout_type' => 'customer', 'customer_name' => 'Jane Doe',
        'odometer_out' => 5000, 'fuel_level_out' => 8,
    ])->assertOk()->assertJsonPath('status', 'success');

    expect($vehicle->fresh()->status)->toBe('checked_out');
});
