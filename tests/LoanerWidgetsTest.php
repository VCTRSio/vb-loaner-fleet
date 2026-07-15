<?php

declare(strict_types=1);

/**
 * Dashboard widgets for vb-loaner-fleet — ports the core widgets.ts set:
 *   activeCheckouts (metric), fleetStatus (chart), checkoutsThisWeek (metric),
 *   overdueReturns (list). All four gated on loaner.fleet.view.rooftop.
 *
 * Provider is built from the read-only mounted src (LF_SRC); tables come from
 * lfRunMigrations(); resolver closures read the tenant-scoped models, so we bind a
 * TenantContext and seed rows with withoutTenantScope().
 */

use App\Plugins\PluginManifest;
use App\Support\TenantContext;
use Vctrs\Plugins\VbLoanerFleet\LoanerFleetServiceProvider;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

require_once __DIR__.'/lf_bootstrap.php';

const LFW_TENANT = PLUGIN_TEST_TENANT;

beforeEach(function () {
    lfRunMigrations();
    app()->instance(TenantContext::class, new TenantContext(
        '00000000-0000-0000-0000-000000000001', 'rooftop', LFW_TENANT, 'trace'
    ));
});

function lfwVehicle(array $attrs = []): LoanerVehicle
{
    return LoanerVehicle::withoutTenantScope()->create(array_merge([
        'tenant_type' => 'rooftop',
        'tenant_id' => LFW_TENANT,
        'make' => 'Honda',
        'model' => 'Civic',
        'year' => '2023',
        'current_odometer' => 5000,
        'fuel_level' => 8,
        'status' => 'available',
        'is_active' => true,
    ], $attrs));
}

function lfwCheckout(array $attrs = []): LoanerCheckout
{
    static $seq = 0;
    $seq++;

    if (! array_key_exists('vehicle_id', $attrs)) {
        $tenantId = $attrs['tenant_id'] ?? LFW_TENANT;
        $attrs['vehicle_id'] = lfwVehicle(['tenant_id' => $tenantId])->id;
    }

    return LoanerCheckout::withoutTenantScope()->create(array_merge([
        'tenant_type' => 'rooftop',
        'tenant_id' => LFW_TENANT,
        'checkout_type' => 'customer',
        'customer_name' => 'Jane Doe '.$seq,
        'odometer_out' => 5010,
        'fuel_level_out' => 7,
        'daily_mileage_limit' => 120,
        'checked_out_at' => now(),
        'status' => 'active',
    ], $attrs));
}

function lfwProvider(): LoanerFleetServiceProvider
{
    $manifest = PluginManifest::fromArray(
        json_decode((string) file_get_contents(lfSrc().'/manifest.json'), true),
    );

    return new LoanerFleetServiceProvider($manifest, lfSrc());
}

it('registers exactly the four core loaner-fleet widget keys', function () {
    expect(array_keys(lfwProvider()->widgets()))->toEqualCanonicalizing([
        'loaner.activeCheckouts',
        'loaner.fleetStatus',
        'loaner.checkoutsThisWeek',
        'loaner.overdueReturns',
    ]);
});

it('activeCheckouts counts checkouts in status active/overdue, gated on fleet.view', function () {
    lfwCheckout(['status' => 'active']);
    lfwCheckout(['status' => 'overdue']);
    lfwCheckout(['status' => 'returned']); // excluded
    lfwCheckout(['tenant_id' => '22222222-2222-2222-2222-222222222222', 'status' => 'active']); // other tenant

    [$permission, $resolver] = lfwProvider()->widgets()['loaner.activeCheckouts'];
    expect($permission)->toBe('loaner.fleet.view.rooftop');

    $result = $resolver();
    expect($result['type'])->toBe('metric')
        ->and($result['payload']['value'])->toBe(2)
        ->and($result['payload']['deltaLabel'])->toBe('currently out');
});

it('fleetStatus builds friendly-labelled slices from active vehicles grouped by status', function () {
    lfwVehicle(['status' => 'available']);
    lfwVehicle(['status' => 'available']);
    lfwVehicle(['status' => 'checked_out']);
    lfwVehicle(['status' => 'maintenance', 'is_active' => false]); // excluded

    [$permission, $resolver] = lfwProvider()->widgets()['loaner.fleetStatus'];
    expect($permission)->toBe('loaner.fleet.view.rooftop');

    $result = $resolver();
    $byLabel = collect($result['payload']['data'])->keyBy('label');
    expect($result['type'])->toBe('chart')
        ->and($byLabel->get('Available')['value'])->toBe(2)
        ->and($byLabel->get('Out')['value'])->toBe(1)
        ->and($byLabel->has('Maintenance'))->toBeFalse();
});

it('checkoutsThisWeek counts checkouts with checked_out_at in the last 7 days (no sparkline)', function () {
    lfwCheckout(['checked_out_at' => now()->subDays(1)]);
    lfwCheckout(['checked_out_at' => now()->subDays(5)]);
    lfwCheckout(['checked_out_at' => now()->subDays(20)]); // excluded

    [, $resolver] = lfwProvider()->widgets()['loaner.checkoutsThisWeek'];
    $result = $resolver();
    expect($result['payload']['value'])->toBe(2)
        ->and($result['payload']['deltaLabel'])->toBe('last 7 days')
        ->and($result['payload'])->not->toHaveKey('sparkline');
});

it('overdueReturns lists up to 5 active/overdue checkouts past expected_return_at', function () {
    $vehicle = lfwVehicle(['vin' => 'VIN-OVERDUE-1', 'make' => 'Toyota', 'model' => 'Corolla']);

    lfwCheckout(['vehicle_id' => $vehicle->id, 'customer_name' => 'Overdue Ollie', 'status' => 'active', 'expected_return_at' => now()->subDays(3)]);
    lfwCheckout(['status' => 'active', 'expected_return_at' => now()->addDays(2)]); // not due
    lfwCheckout(['status' => 'returned', 'expected_return_at' => now()->subDays(5)]); // returned

    [, $resolver] = lfwProvider()->widgets()['loaner.overdueReturns'];
    $result = $resolver();
    expect($result['type'])->toBe('list')
        ->and($result['payload']['rows'])->toHaveCount(1);

    $first = $result['payload']['rows'][0];
    expect($first['label'])->toBe('VIN-OVERDUE-1')
        ->and($first['sublabel'])->toBe('Overdue Ollie')
        ->and($first['value'])->toBe('Overdue (3 days)');
});
