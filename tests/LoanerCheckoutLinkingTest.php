<?php

declare(strict_types=1);

use App\Support\CustomerDirectory;
use App\Support\EntityReferenceService;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;
use Vctrs\Plugins\VbLoanerFleet\Support\LoanerRelation;

require_once __DIR__.'/lf_bootstrap.php';

/**
 * Checkout identity-linking (Expand T2). Proves the additive id persistence +
 * cross-plugin entity_references edges written on checkout. Mirrors
 * LoanerCheckoutTest for the install/boot/tenant + POST shape.
 */
beforeEach(function () {
    lfInstallSignedAndBoot(lfBindTenant(pluginTestUser()->id));
});

function llcVehicle(array $attrs = []): LoanerVehicle
{
    return LoanerVehicle::withoutTenantScope()->create(array_merge([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'make' => 'Honda', 'model' => 'Civic', 'year' => '2023',
        'current_odometer' => 5000, 'fuel_level' => 8, 'status' => 'available',
    ], $attrs));
}

it('persists a canonical customer_id + a checked_out_to edge on a customer checkout', function () {
    $tt = 'rooftop';
    $tid = PLUGIN_TEST_TENANT;
    $veh = llcVehicle();

    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/checkout', [
        'vehicle_id' => $veh->id, 'checkout_type' => 'customer',
        'customer_name' => 'Dana Fleet', 'customer_email' => 'dana@example.com',
        'odometer_out' => 1000, 'fuel_level_out' => 8,
    ])->assertOk();

    $checkout = LoanerCheckout::withoutTenantScope()->latest('created_at')->first();
    expect($checkout->customer_id)->not->toBeNull();
    expect(app(CustomerDirectory::class)->lookup($tt, $tid, $checkout->customer_id)['display_name'])->toBe('Dana Fleet');

    $refs = app(EntityReferenceService::class)->forSource($tt, $tid, LoanerRelation::CHECKOUT_SOURCE_TYPE, $checkout->id);
    expect(collect($refs)->contains(fn ($r) => $r['relation'] === LoanerRelation::CHECKED_OUT_TO
        && $r['target_type'] === LoanerRelation::CUSTOMER_TARGET_TYPE
        && $r['target_id'] === $checkout->customer_id))->toBeTrue();
});

it('persists employee_id + service_advisor_id and writes checked_out_to + advised_by staff edges', function () {
    $tt = 'rooftop';
    $tid = PLUGIN_TEST_TENANT;
    $veh = llcVehicle();

    $empId = (string) \Illuminate\Support\Str::uuid();
    $advId = (string) \Illuminate\Support\Str::uuid();
    $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/checkout', [
        'vehicle_id' => $veh->id, 'checkout_type' => 'employee',
        'employee_name' => 'Sam Tech', 'employee_id' => $empId,
        'service_advisor_name' => 'Ada Advisor', 'service_advisor_id' => $advId,
        'odometer_out' => 500, 'fuel_level_out' => 8,
    ])->assertOk();

    $checkout = LoanerCheckout::withoutTenantScope()->latest('created_at')->first();
    expect($checkout->employee_id)->toBe($empId)->and($checkout->service_advisor_id)->toBe($advId);

    $refs = collect(app(EntityReferenceService::class)->forSource($tt, $tid, LoanerRelation::CHECKOUT_SOURCE_TYPE, $checkout->id));
    expect($refs->contains(fn ($r) => $r['relation'] === LoanerRelation::CHECKED_OUT_TO
        && $r['target_type'] === LoanerRelation::STAFF_TARGET_TYPE && $r['target_id'] === $empId))->toBeTrue()
        ->and($refs->contains(fn ($r) => $r['relation'] === LoanerRelation::ADVISED_BY
        && $r['target_type'] === LoanerRelation::STAFF_TARGET_TYPE && $r['target_id'] === $advId))->toBeTrue();
});

it('dedupes the customer on a repeat checkout with the same email', function () {
    $tt = 'rooftop';
    $tid = PLUGIN_TEST_TENANT;
    // A checkout flips its vehicle to checked_out, so seed two available vehicles
    // and post the same customer to each — the canonical customer_id must match.
    $veh1 = llcVehicle();
    $veh2 = llcVehicle();

    $post = fn (string $vehId) => $this->actingAs(pluginTestUser())->postJson('/api/v1/loaner-fleet/checkout', [
        'vehicle_id' => $vehId, 'checkout_type' => 'customer',
        'customer_name' => 'Dana Fleet', 'customer_email' => 'dana@example.com',
        'odometer_out' => 1, 'fuel_level_out' => 8,
    ]);

    $post($veh1->id)->assertOk();
    $post($veh2->id)->assertOk();

    $checkouts = LoanerCheckout::withoutTenantScope()->orderBy('created_at')->get();
    expect($checkouts)->toHaveCount(2);
    expect($checkouts[0]->customer_id)->not->toBeNull()
        ->and($checkouts[1]->customer_id)->toBe($checkouts[0]->customer_id);
});
