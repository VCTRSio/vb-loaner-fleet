<?php

declare(strict_types=1);

namespace Vctrs\Plugins\VbLoanerFleet\Jobs;

use App\Events\FeedEventRequested;
use App\Plugins\Scheduling\PluginScheduledJob;
use App\Support\TenantContext;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCostEntry;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

/**
 * Monthly per-tenant cost-report — the PHP port of core's monthlyCostReportFn
 * (inngest.ts:223). Core fires a placeholder feed event under a synthetic
 * tenantId:'system'; the port upgrades this to a real per-tenant summary
 * (current-month cost total + returned-checkout miles + active-vehicle count)
 * and emits ONE system-actor loaner.monthly_cost_report feed event per tenant.
 * Documented as an intentional parity-plus in core-flags-loaner-fleet.md.
 */
final class MonthlyCostReportJob extends PluginScheduledJob
{
    protected function run(): void
    {
        $start = now()->startOfMonth();
        $end = now()->endOfMonth();

        $totalCost = (float) LoanerCostEntry::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->get()
            ->sum(fn (LoanerCostEntry $c) => (float) $c->amount);

        $totalMiles = (int) LoanerCheckout::query()
            ->whereNull('deleted_at')
            ->where('status', 'returned')
            ->whereBetween('checked_out_at', [$start, $end])
            ->get()
            ->sum(fn (LoanerCheckout $c) => $c->miles_driven ?? 0);

        $vehicleCount = LoanerVehicle::query()
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->count();

        $monthKey = now()->format('Y-m');
        $summary = "Monthly loaner fleet cost report: \${$totalCost} across {$vehicleCount} vehicles ({$totalMiles} miles).";

        try {
            event(new FeedEventRequested(
                tenantType: $this->tenantType ?? 'rooftop',
                tenantId: $this->tenantId ?? '',
                actorType: 'system',
                actorId: TenantContext::SYSTEM_ACTOR,
                sourceType: 'vb-loaner-fleet',
                sourceId: $monthKey,
                pluginNamespace: 'vb-loaner-fleet',
                eventType: 'loaner.monthly_cost_report',
                summary: $summary,
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
