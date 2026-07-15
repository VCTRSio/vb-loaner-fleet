<?php

/**
 * The three per-tenant cron jobs proven against the plugin's own tables. Each job
 * emits a Feed event via FeedEventRequested; the Feed plugin stays in core and is
 * absent from the standalone harness, so the feed-row assertions stay in the core
 * LoanerFleetJobsTest (Gotcha #10). Here we prove the DB state the jobs drive.
 */

use Vctrs\Plugins\VbLoanerFleet\Jobs\ExpiryCheckJob;
use Vctrs\Plugins\VbLoanerFleet\Jobs\MonthlyCostReportJob;
use Vctrs\Plugins\VbLoanerFleet\Jobs\OverdueCheckJob;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCostEntry;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerDocument;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

require_once __DIR__.'/lf_bootstrap.php';

beforeEach(function () {
    lfInstallSignedAndBoot(lfBindTenant(pluginTestUser()->id));
});

function lfjVehicle(array $attrs = []): LoanerVehicle
{
    return LoanerVehicle::withoutTenantScope()->create(array_merge([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'make' => 'Honda', 'model' => 'Civic', 'year' => '2023',
        'current_odometer' => 5000, 'fuel_level' => 8, 'status' => 'available',
    ], $attrs));
}

it('ExpiryCheckJob stamps the alert and flags a vehicle with a past-due document', function () {
    $vehicle = lfjVehicle();
    $doc = LoanerDocument::withoutTenantScope()->create([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'vehicle_id' => $vehicle->id, 'document_type' => 'registration',
        'expires_at' => now()->subDay(), 'expiry_alert_sent_at' => null,
    ]);

    (new ExpiryCheckJob('rooftop', PLUGIN_TEST_TENANT))->handle();

    expect($doc->fresh()->expiry_alert_sent_at)->not->toBeNull()
        ->and($vehicle->fresh()->status)->toBe('flagged');
});

it('OverdueCheckJob flips a past-due active checkout to overdue', function () {
    $vehicle = lfjVehicle(['status' => 'checked_out']);
    $checkout = LoanerCheckout::withoutTenantScope()->create([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'vehicle_id' => $vehicle->id, 'checkout_type' => 'customer', 'customer_name' => 'Jane',
        'odometer_out' => 5000, 'fuel_level_out' => 8, 'checked_out_at' => now()->subDays(3),
        'expected_return_at' => now()->subDay(), 'status' => 'active',
    ]);

    (new OverdueCheckJob('rooftop', PLUGIN_TEST_TENANT))->handle();

    expect($checkout->fresh()->status)->toBe('overdue');
});

it('MonthlyCostReportJob runs to completion over the current month cost entries', function () {
    $vehicle = lfjVehicle();
    LoanerCostEntry::withoutTenantScope()->create([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'vehicle_id' => $vehicle->id, 'cost_type' => 'fuel', 'amount' => 30.00, 'occurred_at' => now(),
    ]);

    (new MonthlyCostReportJob('rooftop', PLUGIN_TEST_TENANT))->handle();

    // No exception thrown; the summary feed event is dispatched to the (absent) Feed
    // sibling and swallowed by the job's try/catch — the DB read path is exercised.
    expect(true)->toBeTrue();
});
