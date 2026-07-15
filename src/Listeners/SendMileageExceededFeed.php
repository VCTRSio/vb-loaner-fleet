<?php

namespace Vctrs\Plugins\VbLoanerFleet\Listeners;

use App\Events\FeedEventRequested;
use App\Support\TenantContext;
use Vctrs\Plugins\VbLoanerFleet\Events\LoanerMileageExceeded;

class SendMileageExceededFeed
{
    public function handle(LoanerMileageExceeded $event): void
    {
        try {
            $limit = $event->dailyLimit * $event->daysOut;
            event(new FeedEventRequested(
                tenantType: $event->tenantType,
                tenantId: $event->tenantId,
                actorType: 'user',
                actorId: app(TenantContext::class)->userId(),
                sourceType: 'vb-loaner-fleet',
                sourceId: $event->checkoutId,
                pluginNamespace: 'vb-loaner-fleet',
                eventType: 'loaner.mileage_exceeded',
                summary: "Loaner vehicle exceeded mileage limit: {$event->milesDriven} miles driven, limit was {$limit} miles ({$event->dailyLimit}/day × {$event->daysOut} days).",
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
