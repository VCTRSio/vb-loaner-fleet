# Changelog

All notable changes to vb-loaner-fleet are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/); this project adheres to
[Semantic Versioning](https://semver.org/).

## [1.1.3] - 2026-08-17

Source-hygiene release. No behaviour change, no schema change, no stored-data change.

### Changed

- **Entity-type constants now alias core.** `LoanerRelation::CUSTOMER_TARGET_TYPE` and
  `::STAFF_TARGET_TYPE` reference `App\Support\EntityType`'s constants instead of
  redeclaring their string literals. The values are byte-identical to what is already
  stored in `entity_references`, so this is a no-op on disk — no migration required.
  `CHECKOUT_SOURCE_TYPE` remains a literal: plugin-owned source types are namespaced to
  this plugin and have no core registry entry, since `EntityType` catalogs the shared
  cross-plugin nouns rather than each plugin's own row types.

### Fixed

- **Corrects an inaccurate note shipped in 1.1.2.** That release stated the entity-type
  constants were left plugin-local because "core has no registry for them". That was
  wrong: `App\Support\EntityType` already existed and simply had no adopters. The note
  is corrected in `LoanerRelation`'s docblock and the constants are now aliased to the
  registry as they should have been. Documentation only — the 1.1.2 code was correct
  and no stored data was ever affected.

### Added

- `LoanerRelationVocabTest` gains coverage pinning the literal on-disk entity-type
  strings, asserting the `EntityType` aliasing, and asserting the plugin-owned source
  type is correctly *absent* from the core registry.

## [1.1.2] - 2026-08-17

Source-hygiene release. No behaviour change, no schema change, no stored-data change.

### Changed

- **Relation vocabulary now aliases core.** `LoanerRelation::CHECKED_OUT_TO` and
  `::ADVISED_BY` reference `App\Support\EntityRelation`'s constants instead of
  redeclaring their string literals. Track-B S1 promoted this vocabulary into core with
  byte-identical values, so this is a no-op on disk — every existing
  `entity_references.relation` row is unaffected and no migration is required. The
  `*_SOURCE_TYPE` / `*_TARGET_TYPE` constants stay plugin-local: they are entity-type
  identifiers, not relations, and core has no registry for them.
  `EntityReferenceService::link()` still does not validate against the registry, so this
  remains a canonical vocabulary rather than a gate.

### Fixed

- **Test mocks track the current core `StaffDirectory` seam.** Track-B S4 added a fourth
  `bool $includePii = false` parameter to `StaffDirectory::lookup()`. This plugin carried
  no `StaffDirectory` subclass mock (its cross-plugin tests use `class_exists`
  degradation guards instead), so no mock needed repair — the suite is verified green
  against current core. Recorded here because the sibling plugins in this sweep did
  require the fix.

### Added

- `LoanerRelationVocabTest` pins the literal on-disk relation strings, so a future change
  to a core constant's value cannot silently rewrite the edges this plugin writes.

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
