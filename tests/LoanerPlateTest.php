<?php

/**
 * License-plate pool CRUD — the non-staff path (assigning a plate to a staff member
 * delegates to staff-hub, which stays in core; that assertion lives in the core
 * LoanerFleetPlateCrudTest, Gotcha #10).
 */

use Vctrs\Plugins\VbLoanerFleet\Models\LoanerLicensePlate;

require_once __DIR__.'/lf_bootstrap.php';

beforeEach(function () {
    lfInstallSignedAndBoot(lfBindTenant(pluginTestUser()->id));
});

it('serves the enveloped plates read with stats', function () {
    LoanerLicensePlate::withoutTenantScope()->create([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'state' => 'CA', 'tag_number' => 'LOAN1', 'status' => 'available',
    ]);

    $res = $this->actingAs(pluginTestUser())->getJson('/api/v1/loaner-fleet/plates')
        ->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('data.stats.available', 1);
    expect($res->json('data.plates'))->toHaveCount(1);
});

it('creates a plate (pool, no staff) with upper-cased state + tag', function () {
    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/plates', [
        'state' => 'ca', 'tag_number' => 'loan9', 'display_label' => 'Loaner 9',
    ])->assertOk()->assertJsonPath('status', 'success');

    $plate = LoanerLicensePlate::withoutTenantScope()->where('display_label', 'Loaner 9')->firstOrFail();
    expect($plate->state)->toBe('CA')->and($plate->tag_number)->toBe('LOAN9')
        ->and($plate->status)->toBe('available')
        ->and($plate->assigned_staff_id)->toBeNull();
});

it('updates a plate', function () {
    $plate = LoanerLicensePlate::withoutTenantScope()->create([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'state' => 'CA', 'tag_number' => 'LOAN1', 'status' => 'available',
    ]);

    $this->actingAs(pluginTestUser())->putJson('/api/v1/loaner-fleet/plates/'.$plate->id, [
        'state' => 'NV', 'tag_number' => 'LOAN2', 'status' => 'retired',
    ])->assertOk();

    expect($plate->fresh()->state)->toBe('NV')
        ->and($plate->fresh()->tag_number)->toBe('LOAN2')
        ->and($plate->fresh()->status)->toBe('retired');
});
