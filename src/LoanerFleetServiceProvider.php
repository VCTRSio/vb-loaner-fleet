<?php

namespace Vctrs\Plugins\VbLoanerFleet;

use App\Audit\AuditableRegistry;
use App\Plugins\Contracts\PluginModule;
use App\Plugins\Contracts\ProvidesScheduledTasks;
use App\Plugins\PluginManifest;
use App\Support\Expiry\ExpiringDatasetRegistry;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Vctrs\Plugins\VbLoanerFleet\Events\LoanerFuelLow;
use Vctrs\Plugins\VbLoanerFleet\Events\LoanerMileageExceeded;
use Vctrs\Plugins\VbLoanerFleet\Events\LoanerReturnedDirty;
use Vctrs\Plugins\VbLoanerFleet\Jobs\MonthlyCostReportJob;
use Vctrs\Plugins\VbLoanerFleet\Jobs\OverdueCheckJob;
use Vctrs\Plugins\VbLoanerFleet\Listeners\FlagVehicleNeedsCleaning;
use Vctrs\Plugins\VbLoanerFleet\Listeners\SendFuelLowFeed;
use Vctrs\Plugins\VbLoanerFleet\Listeners\SendMileageExceededFeed;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;
use Vctrs\Plugins\VbLoanerFleet\Support\LoanerExpiryProvider;

class LoanerFleetServiceProvider implements PluginModule, ProvidesScheduledTasks
{
    public function __construct(private readonly PluginManifest $manifest, private readonly string $dir) {}

    public function manifest(): PluginManifest
    {
        return $this->manifest;
    }

    public function register(): void
    {
        Route::group([], $this->dir.'/src/routes.php');

        AuditableRegistry::register(LoanerVehicle::class);
        AuditableRegistry::register(LoanerCheckout::class);

        Event::listen(LoanerMileageExceeded::class, [SendMileageExceededFeed::class, 'handle']);
        Event::listen(LoanerReturnedDirty::class, [FlagVehicleNeedsCleaning::class, 'handle']);
        Event::listen(LoanerFuelLow::class, [SendFuelLowFeed::class, 'handle']);

        app(ExpiringDatasetRegistry::class)->register(new LoanerExpiryProvider);
    }

    public function navItems(): array
    {
        return $this->manifest->nav;
    }

    /** Friendly label for a fleet vehicle status enum value (core widgets.ts STATUS_LABELS). */
    private const STATUS_LABELS = [
        'available' => 'Available',
        'checked_out' => 'Out',
        'maintenance' => 'Maintenance',
        'flagged' => 'Flagged',
    ];

    public function widgets(): array
    {
        return [
            // Checkouts currently out — status 'active' or 'overdue' (core widgets.ts activeCheckouts).
            'loaner.activeCheckouts' => [
                'loaner.fleet.view.rooftop',
                fn () => [
                    'type' => 'metric',
                    'payload' => [
                        'label' => 'Active Checkouts',
                        'value' => LoanerCheckout::query()
                            ->whereIn('status', ['active', 'overdue'])
                            ->count(),
                        'deltaLabel' => 'currently out',
                    ],
                ],
            ],
            // Active fleet vehicles grouped by status, friendly labels (core widgets.ts fleetStatus).
            'loaner.fleetStatus' => [
                'loaner.fleet.view.rooftop',
                fn () => [
                    'type' => 'chart',
                    'payload' => [
                        'label' => 'Fleet Status',
                        'data' => LoanerVehicle::query()
                            ->where('is_active', true)
                            ->selectRaw('status, count(*) as value')
                            ->groupBy('status')
                            ->toBase()->get()
                            ->map(fn (object $r) => [
                                'label' => self::STATUS_LABELS[$r->status] ?? (string) $r->status,
                                'value' => (int) $r->value,
                            ])->all(),
                    ],
                ],
            ],
            // Checkouts created in the last 7 days (core widgets.ts checkoutsThisWeek; sparkline dropped — renderer has none).
            'loaner.checkoutsThisWeek' => [
                'loaner.fleet.view.rooftop',
                fn () => [
                    'type' => 'metric',
                    'payload' => [
                        'label' => 'Checkouts This Week',
                        'value' => LoanerCheckout::query()
                            ->where('checked_out_at', '>=', now()->startOfDay()->subDays(6))
                            ->count(),
                        'deltaLabel' => 'last 7 days',
                    ],
                ],
            ],
            // ≤5 currently-out checkouts past their expected return (core widgets.ts overdueReturns).
            'loaner.overdueReturns' => [
                'loaner.fleet.view.rooftop',
                fn () => [
                    'type' => 'list',
                    'payload' => [
                        'label' => 'Overdue Returns',
                        'rows' => LoanerCheckout::query()
                            ->with('vehicle')
                            // whereHas mirrors core's innerJoin: drop checkouts whose
                            // vehicle row is gone (soft-deleted) rather than list them.
                            ->whereHas('vehicle')
                            ->whereIn('status', ['active', 'overdue'])
                            ->where('expected_return_at', '<', now())
                            ->orderBy('expected_return_at')
                            ->limit(5)->get()
                            ->map(function (LoanerCheckout $c) {
                                $vehicle = $c->vehicle;
                                $vehicleLabel = $vehicle?->vin
                                    ?: $vehicle?->license_plate
                                    ?: trim(($vehicle->make ?? '').' '.($vehicle->model ?? ''))
                                    ?: 'Vehicle';

                                $expected = $c->expected_return_at;
                                $daysOverdue = $expected !== null
                                    ? max(1, (int) $expected->diffInDays(now()))
                                    : 0;

                                return [
                                    'label' => $vehicleLabel,
                                    'sublabel' => $c->customer_name
                                        ?? $c->employee_name
                                        ?? $c->service_advisor_name,
                                    'value' => 'Overdue ('.$daysOverdue.' day'.($daysOverdue === 1 ? '' : 's').')',
                                ];
                            })->all(),
                    ],
                ],
            ],
        ];
    }

    public function permissions(): array
    {
        return [];
    }

    public function scheduledTasks(): array
    {
        return [
            ['key' => 'vb-loaner-fleet/overdue-check', 'cron' => '0 * * * *', 'perTenant' => true, 'job' => OverdueCheckJob::class],
            ['key' => 'vb-loaner-fleet/monthly-cost-report', 'cron' => '0 6 1 * *', 'perTenant' => true, 'job' => MonthlyCostReportJob::class],
        ];
    }
}
