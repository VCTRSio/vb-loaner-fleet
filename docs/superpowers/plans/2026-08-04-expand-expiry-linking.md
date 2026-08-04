# vb-loaner-fleet Expand — Expiry + Linking Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to
> implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** loaner-fleet consumes two Phase-3 core seams: (A) the expiry-alert scheduler —
replacing + fully purging its hand-rolled `ExpiryCheckJob`; and (B) identity linking at
checkout — persist canonical `customer_id` (`CustomerDirectory`) + `employee_id`/
`service_advisor_id` and record `entity_references` edges. Full-stack incl. the ESM UI.

**Architecture:** Extracted signed plugin (`Vctrs\Plugins\VbLoanerFleet`, signed_first_party →
boots in the tenant-less `expiry:sweep` console subprocess). Ships **v1.1.0**. Consumes core
seams via `app(...)`; **zero edits to `vctrbase-php` core**.

**Tech Stack:** Laravel 12 (PHP 8.3), Pest; Vite + React 19 ESM UI; Postgres FORCE-RLS.

## Global Constraints

- **Zero core edits.** No file under `../../vctrbase-php` is modified. Core seams
  (`App\Support\Expiry\ExpiringDatasetProvider`/`ExpiringDatasetRegistry`/`ExpiryAlertScheduler`,
  `App\Support\CustomerDirectory`, `App\Support\EntityReferenceService`, `App\Support\TenantContext`)
  are CONSUMED, never changed.
- **Retire = full purge** (owner standing preference [[prefer-full-purge-over-deprecate]]): delete
  `ExpiryCheckJob`, its `scheduledTasks()` entry, and the dead `expiry_alert_sent_at` column
  (genesis-migration edit — greenfield, no ALTER/backfill).
- **Customer posture = Additive:** keep loaner-fleet's `customer_name`/`phone`/`email` +
  `employee_name`/`service_advisor_name` columns as the display cache (rendered across many read
  surfaces); ADD the canonical ids + edges. Do NOT drop the name columns or add PII-gating this pass.
- **entity_references relation strings are plugin-local** (`LoanerRelation`) — core `EntityRelation`
  has no fitting const and `link()` does not validate.
- **Behavior changes (owner-approved, documented):** expiry alerts become graded `TaskRequested`
  (no `loaner.document_expiring` feed event); no vehicle auto-flag on past-expiry; alert timing is
  the core sweep's fixed 90/60/30/0 at 06:00 (the per-tenant `registrationAlertDays`/
  `insuranceAlertDays` settings become vestigial — leave them in the manifest, unused).
- **Test harness:** `scripts/test-in-app.sh [path]` (mounts `../../vctrbase-php-loaner-test` @ core
  `dda744c`+, private DB `vctrs_test_loaner`; helpers in `tests/lf_bootstrap.php` — `lfFeatureUser`,
  `lfInstallSignedAndBoot`, `lfRunMigrations`, `lfBindTenant`). Whole suite green at the end.
- **No push/tag/publish** — owner holds Touchpoint 5.

**Interface facts (verified — use verbatim):**
- `ExpiringDatasetProvider`: `datasetKey(): string`; `dueRows($tt,$tid): iterable<array{entity_type:string,entity_id:string,due_date:\DateTimeInterface}>`; `buildTaskPayload(array $row,int $threshold): array{pluginNamespace:string,title:string,description?:?string,priority?:string,dueAt?:?string}`.
- `ExpiringDatasetRegistry::register(ExpiringDatasetProvider $p): void`; resolved via `app(ExpiringDatasetRegistry::class)` (singleton).
- `ExpiryAlertScheduler::sweepTenant(string $tt,string $tid): int` — iterates the registry, grades 90/60/30/0 (`crossedThreshold`), idempotent via the `expiry_alerts` ledger, fires `TaskRequested` inside `SystemContext::runAsTenant` (which binds a system TenantContext + GUC, so `LoanerDocument::query()` scopes to the swept tenant).
- `CustomerDirectory::upsert($tt,$tid, array{display_name:string,email?:?string,phone?:?string} $contact, ?string $createdBy=null): string`.
- `EntityReferenceService::link($tt,$tid,$sourceType,$sourceId,$targetType,$targetId,$relation,?$createdBy=null): string` (idempotent).
- `TenantContext::activeTenantType()/activeTenantId()/userId(): string`.
- `LoanerDocument` extends `App\Plugins\PluginModel` (uses `BelongsToTenant`); has `expires_at`, `expiry_alert_sent_at`, `document_type`, `vehicle_id`. `loaner_fleet_checkouts` already has nullable `customer_id`/`employee_id`/`service_advisor_id` columns (never populated).

---

## Task 1: Adopt the expiry scheduler + purge ExpiryCheckJob

**Files:**
- Create: `src/Support/LoanerExpiryProvider.php`
- Modify: `src/LoanerFleetServiceProvider.php` (register provider; drop the scheduled-task entry + the `ExpiryCheckJob` import)
- Delete: `src/Jobs/ExpiryCheckJob.php`
- Modify: `database/migrations/2026_07_15_000005_create_loaner_fleet_documents_table.php:29` (drop `expiry_alert_sent_at`)
- Modify: `src/Models/LoanerDocument.php` (remove the `expiry_alert_sent_at` property + cast)
- Test: `tests/LoanerExpiryProviderTest.php` (new); adjust `tests/LoanerJobsTest.php` + `tests/LoanerMigrationsTest.php`

**Interfaces:**
- Produces: `LoanerExpiryProvider` registered with the core registry; the core `expiry:sweep`
  grades loaner document expiry. `ExpiryCheckJob` and `expiry_alert_sent_at` no longer exist.

- [ ] **Step 1: Write the failing provider test**

Create `tests/LoanerExpiryProviderTest.php`. Mirror `LoanerJobsTest.php` for install/boot/tenant
setup (`lfFeatureUser` / `lfInstallSignedAndBoot`) and how it seeds a `LoanerVehicle` +
`LoanerDocument`. The provider is registered during plugin boot (Step 4), so after
`lfInstallSignedAndBoot` the core scheduler sees it.

```php
<?php

declare(strict_types=1);

use App\Models\ExpiryAlert;
use App\Events\TaskRequested;
use App\Support\Expiry\ExpiryAlertScheduler;
use Illuminate\Support\Facades\Event;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerDocument;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

require_once __DIR__.'/lf_bootstrap.php';

// setup: lfFeatureUser(...) → installs+boots the plugin + binds tenant $tt/$tid.
// seed a vehicle + a registration document expiring in ~25 days (crosses the 30 bucket).

it('fires a graded TaskRequested + writes an expiry_alerts ledger row for a due document', function () {
    Event::fake([TaskRequested::class]);

    // arrange: $doc = LoanerDocument::create([... 'document_type'=>'registration', 'expires_at'=>now()->addDays(25) ...]);
    $fired = app(ExpiryAlertScheduler::class)->sweepTenant($tt, $tid);

    expect($fired)->toBe(1);
    Event::assertDispatched(TaskRequested::class, fn ($e) => $e->pluginNamespace === 'vb-loaner-fleet');
    expect(ExpiryAlert::query()
        ->where('dataset_key', 'loaner_fleet.document_expiry')
        ->where('entity_id', $doc->id)->where('threshold', 30)->exists())->toBeTrue();
});

it('is idempotent — a second sweep fires nothing new', function () {
    Event::fake([TaskRequested::class]);
    // arrange same due doc
    app(ExpiryAlertScheduler::class)->sweepTenant($tt, $tid);
    $second = app(ExpiryAlertScheduler::class)->sweepTenant($tt, $tid);
    expect($second)->toBe(0);
    Event::assertDispatchedTimes(TaskRequested::class, 1);
});
```

Note: inspect `LoanerJobsTest.php` for the exact `lfFeatureUser` return shape and how `$tt`/`$tid`
are obtained; reuse them. `ExpiryAlert` + `ExpiryAlertScheduler` are host classes (available via
the mounted worktree on `dda744c`).

- [ ] **Step 2: Run it — expect FAIL** (provider not registered / class missing)

Run: `scripts/test-in-app.sh tests/Feature/Plugins/VbLoanerFleet/LoanerExpiryProviderTest.php`
Expected: FAIL.

- [ ] **Step 3: Write `LoanerExpiryProvider`**

Create `src/Support/LoanerExpiryProvider.php`:

```php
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
```

- [ ] **Step 4: Register the provider + purge the old job from the ServiceProvider**

In `src/LoanerFleetServiceProvider.php`:
- Remove the import `use Vctrs\Plugins\VbLoanerFleet\Jobs\ExpiryCheckJob;` (line 14).
- Add imports:
  ```php
  use App\Support\Expiry\ExpiringDatasetRegistry;
  use Vctrs\Plugins\VbLoanerFleet\Support\LoanerExpiryProvider;
  ```
- At the end of `register()` (after the `Event::listen(...)` lines), add:
  ```php
  app(ExpiringDatasetRegistry::class)->register(new LoanerExpiryProvider);
  ```
- In `scheduledTasks()`, DELETE the `['key' => 'vb-loaner-fleet/expiry-check', ...]` array element
  (keep `overdue-check` + `monthly-cost-report`).

- [ ] **Step 5: Delete `ExpiryCheckJob`**

```bash
git rm src/Jobs/ExpiryCheckJob.php
```

- [ ] **Step 6: Drop the dead column + model property**

- In `database/migrations/2026_07_15_000005_...documents...php`, DELETE line 29:
  ```php
                $t->timestampTz('expiry_alert_sent_at')->nullable();
  ```
- In `src/Models/LoanerDocument.php`, remove the `@property ... $expiry_alert_sent_at` docblock line
  and the `'expiry_alert_sent_at' => 'datetime',` cast entry.

- [ ] **Step 7: Adjust the existing expiry/migration tests**

- In `tests/LoanerJobsTest.php`: DELETE the `ExpiryCheckJob` test case(s) (the class is gone; the
  new provider test replaces that coverage). Keep `OverdueCheckJob`/`MonthlyCostReportJob` cases.
- In `tests/LoanerMigrationsTest.php`: if it asserts `expiry_alert_sent_at` exists, change to assert
  it is ABSENT (`Schema::hasColumn(..., 'expiry_alert_sent_at')` → `toBeFalse()`); confirm the other
  document columns still asserted present.

- [ ] **Step 8: Run the provider test + adjusted tests — expect PASS**

Run: `scripts/test-in-app.sh tests/Feature/Plugins/VbLoanerFleet/LoanerExpiryProviderTest.php`
then `scripts/test-in-app.sh tests/Feature/Plugins/VbLoanerFleet/LoanerJobsTest.php`
then `scripts/test-in-app.sh tests/Feature/Plugins/VbLoanerFleet/LoanerMigrationsTest.php`
Expected: all PASS.

- [ ] **Step 9: Commit**

```bash
git add -A
git commit -m "feat(expiry): adopt core expiry scheduler via LoanerExpiryProvider; purge ExpiryCheckJob + expiry_alert_sent_at (Expand T1)"
```

---

## Task 2: Checkout identity linking (server)

**Files:**
- Create: `src/Support/LoanerRelation.php`
- Modify: `src/Http/Requests/StoreCheckoutRequest.php` (accept `employee_id`/`service_advisor_id`)
- Modify: `src/Http/Controllers/CheckoutController.php` (`store`: persist ids + edges)
- Test: `tests/LoanerCheckoutLinkingTest.php` (new)

**Interfaces:**
- Consumes: `App\Support\CustomerDirectory`, `App\Support\EntityReferenceService`, `LoanerRelation`.
- Produces: on checkout, `loaner_fleet_checkouts.customer_id` (upserted when a customer name is
  present) + `employee_id`/`service_advisor_id` (from the request) are persisted, and
  `entity_references` edges are written: holder `checked_out_to` (→ customer or staff) + advisor
  `advised_by` (→ staff).

- [ ] **Step 1: Write `LoanerRelation`**

Create `src/Support/LoanerRelation.php`:

```php
<?php

declare(strict_types=1);

namespace Vctrs\Plugins\VbLoanerFleet\Support;

/**
 * Plugin-local relation vocabulary for App\Support\EntityReferenceService edges. Core
 * EntityRelation has no loaner-specific const and link() does not validate against it — keeping
 * this pass zero-core. Promotion into the shared vocabulary is a future touchpoint.
 */
final class LoanerRelation
{
    /** checkout → the holder (a customer or the employee who took the loaner). */
    public const CHECKED_OUT_TO = 'checked_out_to';

    /** checkout → the service-advisor staff record that processed it. */
    public const ADVISED_BY = 'advised_by';

    public const CHECKOUT_SOURCE_TYPE = 'vb-loaner-fleet.checkout';

    public const CUSTOMER_TARGET_TYPE = 'customer';

    public const STAFF_TARGET_TYPE = 'staff.employee';
}
```

- [ ] **Step 2: Write the failing linking test**

Create `tests/LoanerCheckoutLinkingTest.php`. Mirror `LoanerCheckoutTest.php` for
install/boot/tenant + how it POSTs `/api/v1/loaner-fleet/checkout` with a seeded available vehicle
and the permission set (grant `loaner.checkout.create.rooftop`). Cover:

```php
<?php

declare(strict_types=1);

use App\Support\CustomerDirectory;
use App\Support\EntityReferenceService;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;
use Vctrs\Plugins\VbLoanerFleet\Support\LoanerRelation;

require_once __DIR__.'/lf_bootstrap.php';

// setup mirrors LoanerCheckoutTest: install+boot, tenant $tt/$tid, an available LoanerVehicle $veh.

it('persists a canonical customer_id + a checked_out_to edge on a customer checkout', function () {
    $res = $this->postJson('/api/v1/loaner-fleet/checkout', [
        'vehicle_id' => $veh->id, 'checkout_type' => 'customer',
        'customer_name' => 'Dana Fleet', 'customer_email' => 'dana@example.com',
        'odometer_out' => 1000, 'fuel_level_out' => 8,
    ]);
    $res->assertOk();

    $checkout = LoanerCheckout::query()->latest('created_at')->first();
    expect($checkout->customer_id)->not->toBeNull();
    expect(app(CustomerDirectory::class)->lookup($tt, $tid, $checkout->customer_id)['display_name'])->toBe('Dana Fleet');

    $refs = app(EntityReferenceService::class)->forSource($tt, $tid, LoanerRelation::CHECKOUT_SOURCE_TYPE, $checkout->id);
    expect(collect($refs)->contains(fn ($r) => $r['relation'] === LoanerRelation::CHECKED_OUT_TO
        && $r['target_type'] === LoanerRelation::CUSTOMER_TARGET_TYPE
        && $r['target_id'] === $checkout->customer_id))->toBeTrue();
});

it('persists employee_id + service_advisor_id and writes checked_out_to + advised_by staff edges', function () {
    $empId = (string) \Illuminate\Support\Str::uuid();
    $advId = (string) \Illuminate\Support\Str::uuid();
    $this->postJson('/api/v1/loaner-fleet/checkout', [
        'vehicle_id' => $veh->id, 'checkout_type' => 'employee',
        'employee_name' => 'Sam Tech', 'employee_id' => $empId,
        'service_advisor_name' => 'Ada Advisor', 'service_advisor_id' => $advId,
        'odometer_out' => 500, 'fuel_level_out' => 8,
    ])->assertOk();

    $checkout = LoanerCheckout::query()->latest('created_at')->first();
    expect($checkout->employee_id)->toBe($empId)->and($checkout->service_advisor_id)->toBe($advId);

    $refs = collect(app(EntityReferenceService::class)->forSource($tt, $tid, LoanerRelation::CHECKOUT_SOURCE_TYPE, $checkout->id));
    expect($refs->contains(fn ($r) => $r['relation'] === LoanerRelation::CHECKED_OUT_TO
        && $r['target_type'] === LoanerRelation::STAFF_TARGET_TYPE && $r['target_id'] === $empId))->toBeTrue()
        ->and($refs->contains(fn ($r) => $r['relation'] === LoanerRelation::ADVISED_BY
        && $r['target_type'] === LoanerRelation::STAFF_TARGET_TYPE && $r['target_id'] === $advId))->toBeTrue();
});

it('dedupes the customer on a repeat checkout with the same email', function () {
    $mk = fn () => $this->postJson('/api/v1/loaner-fleet/checkout', [
        'vehicle_id' => $veh->id, 'checkout_type' => 'customer',
        'customer_name' => 'Dana Fleet', 'customer_email' => 'dana@example.com',
        'odometer_out' => 1, 'fuel_level_out' => 8,
    ]);
    // NOTE: a vehicle can only be checked out once (status flips to checked_out); reset the
    // vehicle to 'available' between the two POSTs (see LoanerCheckoutTest for the reset helper),
    // then assert both checkouts carry the SAME customer_id.
});
```

Note: the third test needs the vehicle reset to `available` between POSTs (a checkout flips it to
`checked_out`) — inspect `LoanerCheckinTest`/`LoanerCheckoutTest` for the reset pattern, or seed a
second available vehicle and assert the same `customer_id` across the two. Keep whichever the
existing tests make cleanest.

- [ ] **Step 3: Run it — expect FAIL**

Run: `scripts/test-in-app.sh tests/Feature/Plugins/VbLoanerFleet/LoanerCheckoutLinkingTest.php`
Expected: FAIL (ids null / no edges).

- [ ] **Step 4: Accept the staff ids in the request**

In `src/Http/Requests/StoreCheckoutRequest.php` `rules()`, add:

```php
            'employee_id' => 'nullable|uuid',
            'service_advisor_id' => 'nullable|uuid',
```

- [ ] **Step 5: Persist ids + write edges in `CheckoutController::store`**

Add imports:

```php
use App\Support\CustomerDirectory;
use App\Support\EntityReferenceService;
use Vctrs\Plugins\VbLoanerFleet\Support\LoanerRelation;
```

Inside the `DB::transaction(...)` closure, AFTER `LoanerCheckout::create([...])` (keep the existing
create array unchanged — additive posture), and BEFORE the `$vehicle->update([...])`, add:

```php
                $ctx = app(TenantContext::class);
                $tt = $ctx->activeTenantType();
                $tid = $ctx->activeTenantId();
                $uid = $ctx->userId();
                $createdBy = $uid !== '' ? $uid : null;

                // Canonical customer (upsert dedupes email→phone) for a customer checkout.
                $customerId = null;
                if ($checkout->checkout_type === 'customer' && $checkout->customer_name) {
                    $customerId = app(CustomerDirectory::class)->upsert($tt, $tid, [
                        'display_name' => (string) $checkout->customer_name,
                        'email' => $checkout->customer_email,
                        'phone' => $checkout->customer_phone,
                    ], $createdBy);
                }

                $employeeId = $request->validated('employee_id');
                $serviceAdvisorId = $request->validated('service_advisor_id');

                // Additive: persist the canonical ids alongside the kept name cache.
                $checkout->update([
                    'customer_id' => $customerId,
                    'employee_id' => $employeeId,
                    'service_advisor_id' => $serviceAdvisorId,
                ]);

                $refs = app(EntityReferenceService::class);
                // Holder edge: customer (customer checkout) OR the employee who took it.
                if ($customerId !== null) {
                    $refs->link($tt, $tid, LoanerRelation::CHECKOUT_SOURCE_TYPE, (string) $checkout->id,
                        LoanerRelation::CUSTOMER_TARGET_TYPE, $customerId, LoanerRelation::CHECKED_OUT_TO, $createdBy);
                } elseif ($employeeId !== null && $checkout->checkout_type === 'employee') {
                    $refs->link($tt, $tid, LoanerRelation::CHECKOUT_SOURCE_TYPE, (string) $checkout->id,
                        LoanerRelation::STAFF_TARGET_TYPE, $employeeId, LoanerRelation::CHECKED_OUT_TO, $createdBy);
                }
                // Advisor edge (any checkout type).
                if ($serviceAdvisorId !== null) {
                    $refs->link($tt, $tid, LoanerRelation::CHECKOUT_SOURCE_TYPE, (string) $checkout->id,
                        LoanerRelation::STAFF_TARGET_TYPE, $serviceAdvisorId, LoanerRelation::ADVISED_BY, $createdBy);
                }
```

`TenantContext` is already imported in this controller. Note `CustomerDirectory::upsert` and
`link` each wrap `SystemContext::runAsTenant` internally — safe to call within the outer
`DB::transaction` (nested tenant frame just re-applies the same GUC).

- [ ] **Step 6: Run the linking test + the existing checkout test — expect PASS**

Run: `scripts/test-in-app.sh tests/Feature/Plugins/VbLoanerFleet/LoanerCheckoutLinkingTest.php`
then `scripts/test-in-app.sh tests/Feature/Plugins/VbLoanerFleet/LoanerCheckoutTest.php`
Expected: both PASS.

- [ ] **Step 7: Commit**

```bash
git add src/Support/LoanerRelation.php src/Http/Requests/StoreCheckoutRequest.php \
        src/Http/Controllers/CheckoutController.php tests/LoanerCheckoutLinkingTest.php
git commit -m "feat(linking): persist customer/staff ids + entity_reference edges on checkout (Expand T2)"
```

---

## Task 3: ESM UI — staff picker on checkout + linked indicator

**Files:**
- Modify: `ui/entry.tsx` (checkout form: staff picker submitting `employee_id`/`service_advisor_id`)
- Modify: `ui/__tests__/entry.test.tsx`
- Build: regenerate `dist/entry.js` via `npm run build`

**Interfaces:**
- Consumes: the existing staff-picker read endpoint on `IntegrationController` (verify the route in
  `src/routes.php` — likely `GET /api/v1/loaner-fleet/integration/staff` or similar) returning
  employees `{id, display_name}`; and `POST /checkout` (now accepts `employee_id`/`service_advisor_id`).
- Produces: the checkout form submits the selected staff UUID(s) alongside the name.

- [ ] **Step 1: Verify the staff-picker route + read the current Checkout form**

Inspect `src/routes.php` for the IntegrationController staff route path and its response shape,
and re-read the `Checkout` component in `ui/entry.tsx` (around lines 279-415) — currently
`employee_name` / `service_advisor_name` are free-text inputs. Note the exact route to fetch staff.

- [ ] **Step 2: Add failing vitest cases**

In `ui/__tests__/entry.test.tsx`, mirror the file's existing host-injection + `apiGet`/axios mock
style. Add cases: (a) choosing a staff member from the picker submits `employee_id` (and, for the
advisor field, `service_advisor_id`) in the `/checkout` POST body; (b) the customer checkout path
still submits `customer_name` and succeeds (regression).

- [ ] **Step 3: Run vitest — expect FAIL**

Run: `npm test`
Expected: FAIL.

- [ ] **Step 4: Implement the staff picker in the Checkout form**

In `ui/entry.tsx` `Checkout`:
- Add form state `employee_id: ''`, `service_advisor_id: ''` alongside the existing name fields.
- For the employee field (shown when `checkout_type === 'employee'`) and the service-advisor field,
  replace/augment the free-text input with a lightweight search-select that queries the staff route
  (via `apiGet`), lists `{id, display_name}`, and on select sets BOTH the `_name` (display) and the
  `_id` (submit) form fields. Reuse the existing `TextInput`/host-ui components and the file's
  `R.createElement` idiom — no JSX, no new deps.
- Include `employee_id` / `service_advisor_id` in the `payload` posted to `/checkout` (only when set).

- [ ] **Step 5: Run vitest — expect PASS**

Run: `npm test`
Expected: PASS.

- [ ] **Step 6: Build the bundle**

Run: `npm run build`
Expected: `dist/entry.js` regenerated, no errors. Do NOT `git add dist/entry.js` (it is gitignored —
verify `git status` does not stage it; the release zip rebuilds it).

- [ ] **Step 7: Commit**

```bash
git add ui/entry.tsx ui/__tests__/entry.test.tsx
git commit -m "feat(ui): staff picker persists employee/service_advisor ids on checkout (Expand T3)"
```

---

## Final gate (after all tasks)

- [ ] Whole plugin suite: `scripts/test-in-app.sh` → all green.
- [ ] `npm test` green; `npm run build` clean.
- [ ] Firewall audit: `git -C ../../vctrbase-php status --porcelain` empty (zero core edits).
- [ ] Bump `manifest.json` version to **1.1.0**; add a CHANGELOG entry (note the expiry
      behavior changes: TaskRequested vs feed event, no auto-flag, 06:00 core sweep).
- [ ] Re-run `SignedInstallBootTest.php` + `SigningByteCompatTest.php` after the manifest bump.
- [ ] Whole-branch review (Opus). Owner Touchpoint 5 for release — NO push/tag without go.

## Deferred (flagged, NOT this pass)

1. Promote `checked_out_to`/`advised_by` into core `EntityRelation`.
2. Retire the loaner-fleet customer/staff name-cache in favor of canonical directory reads (PII-gated) — large read-surface change.
3. `checkout → inventory.vehicle` edge; `LoanerDirectory` read seam; `vault_document_id` wiring; RO-number linking.
