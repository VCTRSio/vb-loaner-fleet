<?php

declare(strict_types=1);

namespace Vctrs\Plugins\VbLoanerFleet\Jobs;

use App\Events\FeedEventRequested;
use App\Plugins\PluginSettings;
use App\Plugins\Scheduling\PluginScheduledJob;
use App\Support\TenantContext;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerDocument;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

/**
 * Daily per-tenant document-expiry sweep — the PHP port of core's expiryCheckFn
 * (inngest.ts:104). Finds loaner documents (registration/insurance/other) whose
 * expires_at falls within the tenant's alert window and that have not yet been
 * alerted, stamps expiry_alert_sent_at, flags the owning vehicle when the
 * document is already past-expiry, and emits a system-actor
 * loaner.document_expiring feed event.
 *
 * The alert window is max(registrationAlertDays, insuranceAlertDays) so a single
 * pass covers both document classes (core hardcodes 30 days; the port honours
 * the settings cascade with a 30/30 default).
 */
final class ExpiryCheckJob extends PluginScheduledJob
{
    protected function run(): void
    {
        $settings = app(PluginSettings::class)->resolve('vb-loaner-fleet');
        $maxDays = max(
            (int) ($settings['registrationAlertDays'] ?? 30),
            (int) ($settings['insuranceAlertDays'] ?? 30),
        );
        $cutoff = now()->addDays($maxDays);

        $documents = LoanerDocument::query()
            ->where('expires_at', '<=', $cutoff)
            ->whereNull('expiry_alert_sent_at')
            ->limit(200)
            ->get();

        foreach ($documents as $doc) {
            LoanerDocument::query()
                ->whereKey($doc->id)
                ->update(['expiry_alert_sent_at' => now(), 'updated_at' => now()]);

            if ($doc->expires_at !== null && $doc->expires_at->isPast()) {
                LoanerVehicle::query()
                    ->whereNull('deleted_at')
                    ->whereKey($doc->vehicle_id)
                    ->update(['status' => 'flagged', 'updated_at' => now()]);
            }

            $expiresLabel = $doc->expires_at?->format('Y-m-d') ?? 'unknown date';

            try {
                event(new FeedEventRequested(
                    tenantType: $doc->tenant_type,
                    tenantId: $doc->tenant_id,
                    actorType: 'system',
                    actorId: TenantContext::SYSTEM_ACTOR,
                    sourceType: 'vb-loaner-fleet',
                    sourceId: (string) $doc->id,
                    pluginNamespace: 'vb-loaner-fleet',
                    eventType: 'loaner.document_expiring',
                    summary: "Loaner {$doc->document_type} document expiring on {$expiresLabel}",
                ));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
