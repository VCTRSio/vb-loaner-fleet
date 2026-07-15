<?php

declare(strict_types=1);

namespace Vctrs\Plugins\VbLoanerFleet\Jobs;

use App\Plugins\Scheduling\PluginScheduledJob;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;

/**
 * Hourly per-tenant overdue-return sweep — the PHP port of core's overdueCheckFn
 * (inngest.ts:177). Finds active checkouts whose expected_return_at is in the
 * past and flips them to 'overdue' (per-row, matching core's per-record update).
 */
final class OverdueCheckJob extends PluginScheduledJob
{
    protected function run(): void
    {
        $checkouts = LoanerCheckout::query()
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->whereNotNull('expected_return_at')
            ->where('expected_return_at', '<', now())
            ->limit(200)
            ->get();

        foreach ($checkouts as $checkout) {
            LoanerCheckout::query()
                ->whereKey($checkout->id)
                ->update(['status' => 'overdue', 'updated_at' => now()]);
        }
    }
}
