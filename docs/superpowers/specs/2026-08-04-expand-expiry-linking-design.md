# vb-loaner-fleet Expand — Expiry + Linking Design

**Status:** approved-scope, pending spec review. **Phase 4 (Expand), plugin 2 of 8** in the
marketplace-expansion order. Captured 2026-08-04.

Repo: `/home/carmelo/Work/VCTRS/vctrbase-plugins/vb-loaner-fleet` (extracted, signed,
Angus-authored, tip `dc42eb0`). Ships as **v1.1.0**.

## Goal

Make loaner-fleet consume two Phase-3 core seams that fit it natively: (A) the **expiry-alert
scheduler** — replacing its hand-rolled `ExpiryCheckJob` with an `ExpiringDatasetProvider` and
fully purging the old path; and (B) **identity linking** at checkout — persist the canonical
`customer_id` (`CustomerDirectory`) and the `employee_id`/`service_advisor_id` (already resolved
by the staff picker), and record cross-plugin `entity_references` edges. Full-stack incl. the
`dist/entry.js` UI.

## Recon findings that shaped this design

- **Expiry adoption is feasible for this signed plugin.** `TrustPolicy::canServerCodeRun`
  returns `true` for `signed_first_party` plugins *tenant-independently*, so loaner-fleet's
  `LoanerFleetServiceProvider` boots even in the tenant-less `expiry:sweep` console subprocess
  (`PluginServiceProvider::boot()` → `PluginManager::bootProviders()`). A provider registered in
  `register()` is therefore visible to the core sweep. (`register()` is the only lifecycle method
  the plugin module exposes — there is no `boot()`.)
- **`ExpiryCheckJob` today** (`run()`): sweeps `LoanerDocument` where `expires_at <= now + max(registrationAlertDays, insuranceAlertDays)` (default 30), dedupes via a `whereNull('expiry_alert_sent_at')` + immediate stamp, flags the vehicle `status='flagged'` when past-expiry, and emits a `loaner.document_expiring` `FeedEventRequested`.
- **The linking data all exists.** `loaner_fleet_checkouts` already has nullable
  `customer_id`/`employee_id`/`service_advisor_id` columns — **never populated**;
  `CheckoutController::store` writes only the name strings. `StaffDirectory::listAssignable`
  returns each employee's `id` + `display_name` (SAFE_FIELDS, PII-free), and the staff/inventory
  pickers are already wired in `IntegrationController`. `EntityReferenceService` has zero edges.

## Owner decisions (settled in brainstorm)

- Scope: **Expiry + Linking**, full-stack.
- **Retire = full purge** (owner standing preference): delete `ExpiryCheckJob`, its scheduled-task
  entry, and the now-dead `expiry_alert_sent_at` column — greenfield, no compat reason to keep.
- Vehicle auto-flag on past-expiry: **let it go** (dropped with the old job; the alert task now
  surfaces it).
- Alert surface: **`TaskRequested` only** (the graded 90/60/30/0 core task); the passive
  `loaner.document_expiring` feed event goes away.
- Customer posture: **Additive** (see Component B) — deliberately unlike warranty-recall's Replace.

---

## Component A — Adopt the core expiry scheduler *(retire ExpiryCheckJob)*

**A1. New `src/Support/LoanerExpiryProvider.php`** implementing
`App\Support\Expiry\ExpiringDatasetProvider`:
- `datasetKey(): string` → `'loaner_fleet.document_expiry'`.
- `dueRows($tt, $tid): iterable` → `LoanerDocument` rows with `expires_at` not null and
  `<= now()->addDays(90)` (the scheduler's widest threshold; it grades 90/60/30/0 itself), each
  mapped to `['entity_type' => 'loaner_fleet.document', 'entity_id' => (string)$doc->id, 'due_date' => $doc->expires_at]`. Runs inside the scheduler's tenant RLS frame (no extra tenant handling needed).
- `buildTaskPayload($row, $threshold): array` → re-reads the `LoanerDocument` by `entity_id`
  (the row carries only entity/due_date) to build the title, returning
  `['pluginNamespace' => 'vb-loaner-fleet', 'title' => "Loaner {$doc->document_type} document expiring {$label}", 'description' => ..., 'priority' => $threshold <= 30 ? 'high' : 'normal', 'dueAt' => $doc->expires_at?->toDateString()]`.

**A2. Register the provider** in `LoanerFleetServiceProvider::register()`:
`app(\App\Support\Expiry\ExpiringDatasetRegistry::class)->register(new LoanerExpiryProvider());`

**A3. Full purge:**
- **Delete** `src/Jobs/ExpiryCheckJob.php`.
- Remove the `['key' => 'vb-loaner-fleet/expiry-check', ...]` entry from `scheduledTasks()`.
- **Drop** `loaner_fleet_documents.expiry_alert_sent_at` (genesis-migration edit; idempotency now
  lives in the core `expiry_alerts` ledger keyed on `(tenant,dataset,entity,threshold)`).
- Update `LoanerDocument` model (remove the `expiry_alert_sent_at` property/cast) and any test
  asserting the old job / column.

**Inherent consequences (documented, not defects):** the per-tenant
`registrationAlertDays`/`insuranceAlertDays` settings are REMOVED (deleted from the manifest in
the T1 review fix) — alert timing is now the core scheduler's fixed 90/60/30/0 grading and is no
longer tenant-configurable; alert time shifts from 08:00 (old job) to the core sweep's 06:00;
alerts are now graded tasks rather than one feed line; no vehicle is auto-flagged.

## Component B — Checkout identity linking

**B1. `src/Support/LoanerRelation.php`** (plugin-local relation vocab; core `EntityRelation` has
no fitting const and `link()` doesn't validate — zero core):
- `CHECKED_OUT_TO = 'checked_out_to'` (checkout → the holder: a customer or an employee)
- `ADVISED_BY = 'advised_by'` (checkout → the service advisor staff record)
- `CHECKOUT_SOURCE_TYPE = 'vb-loaner-fleet.checkout'`, `CUSTOMER_TARGET_TYPE = 'customer'`,
  `STAFF_TARGET_TYPE = 'staff.employee'`.

**B2. `StoreCheckoutRequest`** — add optional id fields the staff picker supplies:
`'employee_id' => 'nullable|uuid'`, `'service_advisor_id' => 'nullable|uuid'`.

**B3. `CheckoutController::store`** — inside the existing row-locked transaction, after the
`LoanerCheckout::create(...)`:
- Persist the ids: set `customer_id` (when `checkout_type==='customer'` and a name is present) via
  `app(CustomerDirectory::class)->upsert($tt,$tid,['display_name'=>customer_name,'email'=>customer_email,'phone'=>customer_phone], $uid)`; set `employee_id`/`service_advisor_id` from the validated request uuids.
- **Additive posture:** the existing `customer_name`/`phone`/`email` + `employee_name`/
  `service_advisor_name` columns are KEPT as the display cache (loaner-fleet renders them across
  many read surfaces — ActiveCheckouts, History, CostReport, widgets — so dropping them would force
  a PII-gated rewrite of the whole read layer; out of scope). We add the canonical ids + edges.
- Write `entity_references` edges (guarded — only when the id resolved):
  - holder: if `customer_id` → `link(checkout → customer, CHECKED_OUT_TO)`; elif `employee_id`
    and `checkout_type==='employee'` → `link(checkout → staff.employee(employee_id), CHECKED_OUT_TO)`.
  - advisor: if `service_advisor_id` → `link(checkout → staff.employee(service_advisor_id), ADVISED_BY)`.
- `createdBy` = the acting user id.

**PII note:** `CustomerDirectory::upsert` writes the customer's PII into the core FORCE-RLS
`customers` table (correct home); loaner-fleet keeps its own name cache unchanged. No new PII read
surface is added in this pass, so no `customer.pii.view.rooftop` gating work is required here (the
existing name columns already render as before). Reading canonical customer data back through the
directory (PII-gated) is a future pass if/when the name cache is retired.

**Deferred (flagged):** `checkout → inventory.vehicle` edge (the loaner registry is separate from
sales inventory; lower value and needs the `listVinsForScan` id-resolution dance) — add in a later
pass if a consumer needs it.

## Component C — ESM UI (`dist/entry.js`)

- Checkout form: when a staff member / advisor is chosen from the existing picker, submit their
  `employee_id` / `service_advisor_id` (currently only the name is sent).
- A small "linked" affordance on the checkout/active-checkouts view when a checkout carries a
  `customer_id` (canonical customer bound). Present-in-response only; no client-side ability logic.

---

## Firewall (this pass)

**Zero edits to `vctrbase-php` core.** All work is inside the plugin repo. Core seams
(`ExpiringDatasetRegistry`/`ExpiringDatasetProvider`, `CustomerDirectory`,
`EntityReferenceService`, `StaffDirectory`, `TenantContext`) are consumed, never modified. The
plugin's throwaway test worktree (`../../vctrbase-php-loaner-test`) must sit on core `dda744c`+
so the seams resolve — a checkout requirement, not a core edit. A pass audit confirms no file
under the `vctrbase-php` tree is written.

## Deferred to explicit core touchpoints (flagged, NOT this pass)

1. Promote `checked_out_to`/`advised_by` into core `EntityRelation` — once a reader plugin needs
   the canonical strings.
2. Retire the loaner-fleet customer name-cache in favor of canonical `CustomerDirectory` reads
   (PII-gated) — a large read-surface change, its own pass.
3. `checkout → inventory.vehicle` edge; `LoanerDirectory` read seam for siblings; `vault_document_id`
   wiring; RO-number linking — all named in the research, each its own slice.

## Testing

Run via `scripts/test-in-app.sh` (mounts throwaway `../../vctrbase-php-loaner-test` @ `dda744c`+,
private DB `vctrs_test_loaner`; harness helpers in `tests/lf_bootstrap.php` — `lfFeatureUser`,
`lfInstallSignedAndBoot`, `lfRunMigrations`).

- **Expiry provider:** `dueRows` returns documents within 90 days shaped `{entity_type,entity_id,due_date}`; `buildTaskPayload` yields the required `pluginNamespace`+`title`. An integration test drives `app(ExpiryAlertScheduler::class)->sweepTenant($tt,$tid)` with the provider registered and asserts a `TaskRequested` fired + an `expiry_alerts` ledger row at the crossed threshold, and that a second sweep fires nothing (idempotent).
- **Purge:** `ExpiryCheckJob` class is gone; `scheduledTasks()` no longer lists `expiry-check`; `expiry_alert_sent_at` column dropped; the old `LoanerJobsTest` expiry cases are replaced by the provider test.
- **Checkout linking:** a checkout persists `customer_id` (upserted + deduped) and the submitted `employee_id`/`service_advisor_id`, and writes the expected `checked_out_to`/`advised_by` edges; guarded when ids absent.
- **UI:** vitest covers the staff-id submission + linked indicator; `npm run build` regenerates `dist/entry.js`.
- Full plugin Pest suite green at the end.

## Execution

Opus SDD (house rule — implementer + reviewer both Opus 4.8). Owner holds the release button
(Touchpoint 5). No push/tag/publish without explicit go.
