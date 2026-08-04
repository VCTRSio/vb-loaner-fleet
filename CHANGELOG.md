# Changelog

All notable changes to vb-loaner-fleet are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/); this project adheres to
[Semantic Versioning](https://semver.org/).

## [1.1.0] — Unreleased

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
