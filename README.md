# Loaner Fleet

**Service loaner and courtesy vehicle fleet for VCTRbase.** Vehicle registry,
customer/employee checkouts, license-plate pool, mileage & fuel tracking,
compliance documents, and per-vehicle cost reporting.

**Verified · by Carmelo Santana.** First-party, signed, PHP-native plugin.
Slug `vb-loaner-fleet` · namespace `Vctrs\Plugins\VbLoanerFleet`. Ships from outside
the monorepo and is autoloaded by `App\Plugins\RuntimeAutoloader`. Its release ZIP is
signed with the VCTRS Ed25519 key (`keyId vctrs-ed25519-2026`), so it installs as
**Verified** and its server code boots under the `signed_first_party` trust tier.
**Touches no core files.**

## What it does (v1.0)

- **Fleet** — loaner vehicle registry with status (available / checked-out /
  maintenance / flagged), odometer, fuel level, cleaning status and bay
  (`LoanerVehicle`, `FleetController`, `VehicleController`).
- **Checkout & check-in** — customer or employee checkouts with plate reservation,
  a check-in flow that computes miles driven, flips vehicle status, and inserts
  mileage-wear + cleaning cost entries (`CheckoutController`, `CheckinController`).
- **License plates** — the dealership plate pool with staff assignment and
  reservation lifecycle (`LoanerLicensePlate`, `PlateController`).
- **Documents & costs** — registration/insurance documents with expiry tracking and
  a per-vehicle monthly cost report (`DocumentController`, `CostEntryController`,
  `CostReportController`).
- **Overview & widgets** — a fleet dashboard and four widgets: active checkouts,
  fleet status, checkouts this week, overdue returns.
- **Crons** — daily document-expiry sweep, hourly overdue-return sweep, and a monthly
  per-tenant cost report.

## Install

Loaner Fleet is distributed through the VCTRbase marketplace as a **signed release
artifact**. Install it from **Dashboard → Marketplace** (or the plugin admin at
`/dashboard/plugins`): pick Loaner Fleet, and the platform downloads the release ZIP,
verifies its Ed25519 signature against the trusted keyring, and boots the server code
under the `signed_first_party` trust tier.

## Usage

Once enabled, the dashboard UI lives under `/dashboard/plugins/vb-loaner-fleet/view`
(an ESM module UI) and is tenant-scoped and permission-gated. Its data path is the
session-authed JSON surface under `/api/v1/loaner-fleet`.

Permissions: `loaner.fleet.view.rooftop`, `loaner.fleet.manage.rooftop`,
`loaner.checkout.create.rooftop`, `loaner.reports.view.rooftop`,
`loaner.settings.write.rooftop`, `loaner.admin.manage.rooftop`.

## Notable divergences from the in-monorepo plugin

Extracting Loaner Fleet out of the monorepo forces deliberate divergences from the
in-tree `plugins/loaner-fleet`. Each is faithful to the platform contract but must be
reproduced standalone.

1. **Migrations reproduce fail-closed tenant RLS.** As an extracted plugin, Loaner
   Fleet owns its own schema. Its six migrations recreate the platform's row-level-
   security posture: every table carries `tenant_type`/`tenant_id` and
   `FORCE ROW LEVEL SECURITY` with a fail-closed tenant-isolation policy, so a query
   without a tenant GUC set returns nothing rather than everything (the in-tree schema
   shipped a fail-OPEN baseline; a clean external install is never swept by core's
   `enforce_real_rls`, so the plugin reproduces the closed policy itself).

2. **`/api/v1/loaner-fleet/*` returns the canonical ApiResponse envelope,
   session-authed via the `session-api` group.** The browser-facing API surface is
   served through the host's `session-api` middleware group (Sanctum SPA-cookie +
   tenant context + the RLS tenant GUC), and every response is wrapped in the
   canonical `ApiResponse` envelope so the shared `@vctrs/plugin-ui` client kit can
   consume it. The four retired Inertia pages (fleet, checkout, history, plates) are
   internal views of a single ESM module bundle.

3. **In-process sibling couplings are guarded.** inventory-hub (VIN lookup),
   staff-hub (assignable staff / plate assignment) and gamification (checkout award)
   stay in the monorepo and resolve in-process at runtime; each call site is guarded
   with `class_exists()` so a host without the sibling degrades gracefully (empty
   list / null / skipped award) rather than fataling.

4. **Admin actions return JSON, not `back()`.** The vehicle/checkout admin
   controllers extend the plugin's own JSON admin base (a faithful copy of core's
   `PluginAdminController` flow that returns `ApiResponse::success` instead of a
   redirect), reusing the core `AdminManageable` trait methods.

## Migrations & upgrades

The genesis migrations open with an adopt-existing guard
(`if (! Schema::hasTable('<table>'))`) so first-install is idempotent and a host that
already owns the loaner_fleet tables (e.g. one that previously ran the in-monorepo
`plugins/loaner-fleet`) **adopts** them — data preserved — rather than dropping and
recreating. The fail-closed RLS block runs unconditionally so it applies on every
substrate.

**Upgrade policy:** never mutate a genesis migration to evolve the schema. Ship every
future schema change as a **new, additive, dated migration**, each idempotent.

## License

AGPLv3 with a plugin-API exception, mirroring the VCTRbase platform license — see
[`LICENSE`](LICENSE). Copyright (C) 2026 VCTRS LLC; author Carmelo Santana.
