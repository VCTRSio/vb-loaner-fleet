<?php

declare(strict_types=1);

/**
 * The loaner-fleet document-expiry dataset provider proven against the core
 * ExpiryAlertScheduler. The plugin registers LoanerExpiryProvider during boot; the
 * scheduler then grades loaner documents (90/60/30/0), fires a TaskRequested, and
 * writes the idempotent expiry_alerts ledger row. This replaces the hand-rolled
 * ExpiryCheckJob coverage.
 */

use App\Events\TaskRequested;
use App\Models\ExpiryAlert;
use App\Support\Expiry\ExpiryAlertScheduler;
use Illuminate\Support\Facades\Event;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerDocument;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

require_once __DIR__.'/lf_bootstrap.php';

beforeEach(function () {
    lfFeatureUser();
});

function lfeVehicle(array $attrs = []): LoanerVehicle
{
    return LoanerVehicle::withoutTenantScope()->create(array_merge([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'make' => 'Honda', 'model' => 'Civic', 'year' => '2023',
        'current_odometer' => 5000, 'fuel_level' => 8, 'status' => 'available',
    ], $attrs));
}

function lfeDueDoc(): LoanerDocument
{
    $vehicle = lfeVehicle();

    // Expires in ~25 days → crosses the 30-day bucket (tightest threshold ≤30).
    return LoanerDocument::withoutTenantScope()->create([
        'tenant_type' => 'rooftop', 'tenant_id' => PLUGIN_TEST_TENANT,
        'vehicle_id' => $vehicle->id, 'document_type' => 'registration',
        'expires_at' => now()->addDays(25),
    ]);
}

it('fires a graded TaskRequested + writes an expiry_alerts ledger row for a due document', function () {
    Event::fake([TaskRequested::class]);

    $tt = 'rooftop';
    $tid = PLUGIN_TEST_TENANT;
    $doc = lfeDueDoc();

    $fired = app(ExpiryAlertScheduler::class)->sweepTenant($tt, $tid);

    expect($fired)->toBe(1);
    Event::assertDispatched(TaskRequested::class, fn ($e) => $e->pluginNamespace === 'vb-loaner-fleet');
    expect(ExpiryAlert::query()
        ->where('dataset_key', 'loaner_fleet.document_expiry')
        ->where('entity_id', $doc->id)->where('threshold', 30)->exists())->toBeTrue();
});

it('is idempotent — a second sweep fires nothing new', function () {
    Event::fake([TaskRequested::class]);

    $tt = 'rooftop';
    $tid = PLUGIN_TEST_TENANT;
    lfeDueDoc();

    app(ExpiryAlertScheduler::class)->sweepTenant($tt, $tid);
    $second = app(ExpiryAlertScheduler::class)->sweepTenant($tt, $tid);

    expect($second)->toBe(0);
    Event::assertDispatchedTimes(TaskRequested::class, 1);
});
