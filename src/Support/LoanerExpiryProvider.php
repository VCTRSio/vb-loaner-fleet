<?php

declare(strict_types=1);

namespace Vctrs\Plugins\VbLoanerFleet\Support;

use App\Support\Expiry\ExpiringDatasetProvider;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerDocument;

/**
 * Hands the core ExpiryAlertScheduler loaner compliance documents whose expires_at is within the
 * scheduler's widest (90-day) window. The scheduler owns 90/60/30/0 grading, idempotency (the
 * expiry_alerts ledger), and TaskRequested firing — this provider only supplies rows + the task
 * payload. Called inside the scheduler's per-tenant SystemContext::runAsTenant frame, so
 * LoanerDocument::query() (BelongsToTenant) scopes to the swept tenant automatically.
 */
final class LoanerExpiryProvider implements ExpiringDatasetProvider
{
    public function datasetKey(): string
    {
        return 'loaner_fleet.document_expiry';
    }

    public function dueRows(string $tenantType, string $tenantId): iterable
    {
        return LoanerDocument::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now()->addDays(90))
            ->get()
            ->map(fn (LoanerDocument $d): array => [
                'entity_type' => 'loaner_fleet.document',
                'entity_id' => (string) $d->id,
                'due_date' => $d->expires_at,
            ])
            ->all();
    }

    public function buildTaskPayload(array $row, int $threshold): array
    {
        // The row carries only entity/due_date; re-read the document for a rich title.
        $doc = LoanerDocument::query()->find($row['entity_id']);
        $type = $doc?->document_type ?? 'document';
        $label = $row['due_date']->format('Y-m-d');

        return [
            'pluginNamespace' => 'vb-loaner-fleet',
            'title' => "Loaner {$type} document expiring {$label}",
            'description' => "A loaner-fleet {$type} document expires on {$label} ({$threshold}-day alert).",
            'priority' => $threshold <= 30 ? 'high' : 'normal',
            'dueAt' => $row['due_date']->format('Y-m-d'),
        ];
    }
}
