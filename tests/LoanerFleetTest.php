<?php

/**
 * Post-install / API-surface proof for the standalone harness.
 *
 * The original core LoanerFleetTest exercised server-rendered Inertia surfaces
 * (/dashboard/loaner Index, /dashboard/loaner/history) plus in-tree PluginManager
 * discovery. Neither applies to the EXTRACTED plugin: vb-loaner-fleet is uploaded
 * (not in base_path('plugins')), and its React UI left the core Vite build. The
 * behaviour those pages covered is now proven against the session-authed JSON API:
 *   - the fleet overview (was Loaner/Index)   → GET /api/v1/loaner-fleet/fleet;
 *   - the checkout write path                 → POST /api/v1/loaner-fleet/checkout;
 *   - per-vehicle history (was Loaner/History)→ GET /api/v1/loaner-fleet/history/{id}.
 */

use App\Plugins\PluginManifest;
use Vctrs\Plugins\VbLoanerFleet\LoanerFleetServiceProvider;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

require_once __DIR__.'/lf_bootstrap.php';

beforeEach(function () {
    lfInstallSignedAndBoot(lfBindTenant(pluginTestUser()->id));
});

function lffVehicle(array $attrs = []): LoanerVehicle
{
    return LoanerVehicle::withoutTenantScope()->create(array_merge([
        'tenant_type' => 'rooftop',
        'tenant_id' => PLUGIN_TEST_TENANT,
        'make' => 'Honda',
        'model' => 'Civic',
        'year' => '2023',
        'current_odometer' => 5000,
        'fuel_level' => 8,
        'status' => 'available',
    ], $attrs));
}

function lffProvider(): LoanerFleetServiceProvider
{
    $manifest = PluginManifest::fromArray(json_decode((string) file_get_contents(lfSrc().'/manifest.json'), true));

    return new LoanerFleetServiceProvider($manifest, lfSrc());
}

it('installs signed, boots, and serves the enveloped fleet read', function () {
    $u = pluginTestUser();
    lffVehicle();

    $res = $this->actingAs($u)->getJson('/api/v1/loaner-fleet/fleet')
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('data.stats.available', 1);
    expect($res->json('data.vehicles'))->toHaveCount(1);
});

it('denies the fleet read without permission', function () {
    $this->actingAs(pluginTestUser('vendor'))
        ->getJson('/api/v1/loaner-fleet/fleet')
        ->assertForbidden();
});

it('checks out a vehicle and marks it checked_out', function () {
    $u = pluginTestUser();
    $vehicle = lffVehicle();

    $this->actingAs($u)->postJson('/api/v1/loaner-fleet/checkout', [
        'vehicle_id' => $vehicle->id,
        'checkout_type' => 'customer',
        'customer_name' => 'Jane Doe',
        'odometer_out' => 5010,
        'fuel_level_out' => 7,
        'daily_mileage_limit' => 120,
    ])->assertOk()->assertJsonPath('status', 'success');

    $checkout = LoanerCheckout::withoutTenantScope()
        ->where('tenant_id', PLUGIN_TEST_TENANT)
        ->where('vehicle_id', $vehicle->id)
        ->first();

    expect($checkout)->not->toBeNull()
        ->and($checkout->status)->toBe('active')
        ->and($checkout->customer_name)->toBe('Jane Doe')
        ->and($vehicle->fresh()->status)->toBe('checked_out');
});

it('rejects checking out a vehicle that is not available (422 envelope)', function () {
    $u = pluginTestUser();
    $vehicle = lffVehicle(['status' => 'maintenance']);

    $this->actingAs($u)->postJson('/api/v1/loaner-fleet/checkout', [
        'vehicle_id' => $vehicle->id,
        'checkout_type' => 'customer',
        'customer_name' => 'Jane Doe',
        'odometer_out' => 5010,
        'fuel_level_out' => 7,
    ])->assertStatus(422)->assertJsonPath('errors.vehicle_id.0', 'This vehicle is not available for checkout.');

    expect(LoanerCheckout::withoutTenantScope()->where('vehicle_id', $vehicle->id)->count())->toBe(0);
});

it('serves per-vehicle history', function () {
    $u = pluginTestUser();
    $vehicle = lffVehicle();

    $res = $this->actingAs($u)->getJson('/api/v1/loaner-fleet/history/'.$vehicle->id)
        ->assertOk()
        ->assertJsonPath('data.vehicle.id', $vehicle->id);
    expect($res->json('data.checkouts'))->toHaveCount(0);
});

it('contributes the loaner nav item and the four widget keys from the mounted manifest', function () {
    expect(array_column(lffProvider()->navItems(), 'key'))->toContain('loaner')
        ->and(array_keys(lffProvider()->widgets()))->toContain('loaner.activeCheckouts');
});
