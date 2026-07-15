<?php

namespace Vctrs\Plugins\VbLoanerFleet\Listeners;

use App\Events\FeedEventRequested;
use App\Support\TenantContext;
use Vctrs\Plugins\VbLoanerFleet\Events\LoanerFuelLow;

class SendFuelLowFeed
{
    public function handle(LoanerFuelLow $event): void
    {
        try {
            $fractions = ['Empty', '1/8', '1/4', '3/8', '1/2', '5/8', '3/4', '7/8', 'Full'];
            $label = $fractions[$event->fuelLevel] ?? (string) $event->fuelLevel;

            event(new FeedEventRequested(
                tenantType: $event->tenantType,
                tenantId: $event->tenantId,
                actorType: 'user',
                actorId: app(TenantContext::class)->userId(),
                sourceType: 'vb-loaner-fleet',
                sourceId: $event->vehicleId,
                pluginNamespace: 'vb-loaner-fleet',
                eventType: 'loaner.fuel_low',
                summary: "Loaner vehicle returned with low fuel: {$label} tank.",
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
