# Changelog

All notable changes to vb-loaner-fleet are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/); this project adheres to
[Semantic Versioning](https://semver.org/).

## [1.1.1] - 2026-08-05

### Fixed

- Checkout form no longer submits a stale staff id from the hidden branch. Switching the
  checkout type (Customer ↔ Employee) now clears the now-irrelevant branch's id/name
  fields, so an `employee_id` picked under Employee can never ride along on a Customer
  checkout (and vice-versa for `service_advisor_id`) — submit only stripped *empty* ids.
- `LoanerExpiryProvider::dueRows` no longer loads every due document at once. The 90-day
  due-window query now streams through a lazy 200-row cursor, bounding memory during the
  `expiry:sweep` while still processing every due row (restores the purged
  `ExpiryCheckJob`'s cap without silently dropping rows past it).

## [1.1.0] — Unreleased

### Added

- Checkout identity linking. A checkout now persists the canonical `customer_id`
  (upserted + email/phone-deduped through the core `CustomerDirectory`) and the selected
  `employee_id` / `service_advisor_id`, and records cross-plugin `entity_references`
  edges: `checked_out_to` (→ the customer or the employee holder) and `advised_by`
  (→ the service-advisor staff record). Edges are written only when the id resolves.
- Staff picker on the checkout form. The employee and service-advisor fields now search
  the assignable-staff directory and submit the chosen staff UUID alongside the display
  name (a Service Advisor field is now also available on customer checkouts).

### Changed

- Document-expiry alerts are now graded tasks. The core `expiry:sweep` scheduler grades
  each loaner compliance document at the 90/60/30/0-day thresholds and fires a
  `TaskRequested`, replacing the old passive `loaner.document_expiring` feed event. The
  sweep runs at 06:00 (core schedule) rather than the former job's 08:00, and a
  past-expiry document no longer auto-flags its vehicle — the graded task surfaces it.

### Removed

- Configurable document-expiry alert lead-time (`registrationAlertDays` /
  `insuranceAlertDays` settings, and the `vb-loaner-fleet/expiry-check` cron job).
  Loaner document-expiry alerts now run on the core `expiry:sweep` scheduler with its
  fixed 90/60/30/0-day grading — alert timing is no longer tenant-configurable.

## [1.0.0] — 2026-07-15

First standalone release — extracted from the in-monorepo `plugins/loaner-fleet` into
a signed, first-party, external plugin (`Vctrs\Plugins\VbLoanerFleet`).

### Added

- Six authored migrations (`loaner_fleet_{vehicles,license_plates,checkouts,
  cost_entries,documents,settings}`) that reproduce the platform's fail-closed
  tenant RLS (`ENABLE` + `<t>_tenant_isolation` policy + `FORCE` + guarded app_user
  grant) — a clean external install is never swept by core's `enforce_real_rls`.
- Session-authed JSON API under `/api/v1/loaner-fleet/*` returning the canonical
  `ApiResponse` envelope, consumed by a single ESM module UI (fleet, checkout,
  history + check-in, and plates as internal views).
- Plugin-owned JSON admin base for the vehicle/checkout admin lifecycle.
- Guarded in-process couplings to inventory-hub, staff-hub and gamification (degrade
  gracefully when a sibling is absent).
- Three per-tenant cron jobs: `vb-loaner-fleet/expiry-check` (daily),
  `vb-loaner-fleet/overdue-check` (hourly), `vb-loaner-fleet/monthly-cost-report`.
- Standalone test harness (`scripts/test-in-app.sh`), signed-install boot proof,
  RLS-isolation proof on `pgsql_app`, and Ed25519 signing byte-compat test.

### Changed

- PHP namespace `Vctrs\Plugins\LoanerFleet` → `Vctrs\Plugins\VbLoanerFleet` (the
  install slug's StudlyCase, required by `RuntimeAutoloader`).
- Internal functional slug literals (`PluginSettings::resolve`, feed
  `sourceType`/`pluginNamespace`, gamification `sourcePlugin`, cron keys)
  `loaner-fleet` → `vb-loaner-fleet`.

### Removed

- The Inertia UI surface (server-rendered pages + web routes); the UI is now an ESM
  module served over HTTP.
