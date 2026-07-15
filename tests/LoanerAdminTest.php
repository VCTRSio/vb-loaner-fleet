<?php

/**
 * Admin lifecycle via the plugin's OWN JSON admin base (Gotcha #17): the ported
 * admin routes live at /api/v1/loaner-fleet/{vehicles,checkouts}/{id}/admin and
 * return the ApiResponse envelope (assertOk + data.id) instead of the core base's
 * back() redirect. The DB-state assertions are unchanged from the in-tree original.
 */

use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

require_once __DIR__.'/lf_bootstrap.php';

beforeEach(function () {
    lfInstallSignedAndBoot(lfBindTenant(pluginTestUser()->id));
});

function lfaVehicle(array $attrs = []): LoanerVehicle
{
    return LoanerVehicle::withoutTenantScope()->create(array_merge([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'make' => 'Honda', 'model' => 'Civic', 'year' => '2023',
        'current_odometer' => 5000, 'fuel_level' => 8, 'status' => 'available',
    ], $attrs));
}

it('admin-edits a vehicle and returns the enveloped id (not a redirect)', function () {
    $v = lfaVehicle();

    $this->actingAs(pluginTestUser())->putJson('/api/v1/loaner-fleet/vehicles/'.$v->id.'/admin', [
        'notes' => 'Admin note', 'loaner_bay' => 'C3',
    ])->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('data.id', $v->id);

    expect($v->fresh()->notes)->toBe('Admin note')
        ->and($v->fresh()->loaner_bay)->toBe('C3')
        ->and($v->fresh()->edit_count)->toBeGreaterThan(0);
});

it('admin soft-deletes and restores a checkout', function () {
    $v = lfaVehicle();
    $checkout = LoanerCheckout::withoutTenantScope()->create([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'vehicle_id' => $v->id, 'checkout_type' => 'customer', 'customer_name' => 'Jane',
        'odometer_out' => 5000, 'fuel_level_out' => 8, 'checked_out_at' => now(), 'status' => 'active',
    ]);

    $this->actingAs(pluginTestUser())->deleteJson('/api/v1/loaner-fleet/checkouts/'.$checkout->id.'/admin', [
        'reason' => 'entered in error',
    ])->assertOk()->assertJsonPath('data.id', $checkout->id);
    expect($checkout->fresh()->deleted_at)->not->toBeNull()
        ->and($checkout->fresh()->delete_reason)->toBe('entered in error');

    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/checkouts/'.$checkout->id.'/admin/restore')
        ->assertOk()->assertJsonPath('data.id', $checkout->id);
    expect($checkout->fresh()->deleted_at)->toBeNull();
});

it('denies admin actions without the admin permission', function () {
    $v = lfaVehicle();

    $this->actingAs(pluginTestUser('vendor'))->putJson('/api/v1/loaner-fleet/vehicles/'.$v->id.'/admin', [
        'notes' => 'nope',
    ])->assertForbidden();
});
