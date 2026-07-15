<?php

declare(strict_types=1);

/**
 * Cross-tenant isolation proof on the plugin's OWN table, enforced by Postgres
 * FORCE ROW LEVEL SECURITY as the non-superuser app_user (pgsql_app) — NOT by the
 * Eloquent tenant scope.
 *
 * WHY THE DDL RUNS ON A COMMITTED CLONE CONNECTION
 * ------------------------------------------------
 * The suite runs under DatabaseTransactions, which wraps only the DEFAULT (pgsql,
 * superuser) connection. If the plugin's table DDL ran there, the CREATE/INSERT
 * would be invisible to the SEPARATE app_user session (uncommitted) and applyRls()'s
 * ALTER TABLE would hold an ACCESS EXCLUSIVE lock for the whole test. So the DDL +
 * seed run on `pgsql_ddl` — a clone of the pgsql (superuser) config that
 * DatabaseTransactions never wraps, hence autocommits. The superuser bypasses RLS,
 * so it seeds both tenants; a committed bypass-sanity count of 2 first proves the
 * rows genuinely exist and WOULD be returned absent RLS. Cleanup drops the tables.
 */

use App\Support\Rls\TenantGuc;
use App\Support\Scopes\TenantScope;
use App\Support\SystemContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

require_once __DIR__.'/lf_bootstrap.php';

afterEach(fn () => TenantGuc::clear());

it('enforces cross-tenant isolation on loaner_fleet_vehicles under app_user FORCE RLS', function () {
    config(['database.connections.pgsql_ddl' => config('database.connections.pgsql')]);
    DB::purge('pgsql_ddl');

    $a = (string) Str::uuid();
    $b = (string) Str::uuid();

    $seedRow = fn (string $tid): array => [
        'id' => (string) Str::uuid(),
        'tenant_type' => 'rooftop',
        'tenant_id' => $tid,
        'make' => 'Honda',
        'model' => 'Civic',
        'year' => '2023',
        'current_odometer' => 5000,
        'fuel_level' => 8,
        'cleaning_status' => 'clean',
        'status' => 'available',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ];

    $priorDefault = config('database.default');

    try {
        // Run the plugin migrations on the committed clone: creates the six tables
        // with the fail-closed policy, FORCE RLS, and app_user grants.
        config(['database.default' => 'pgsql_ddl']);
        DB::purge('pgsql_ddl');
        lfRunMigrations();

        // Seed one vehicle per tenant (superuser bypasses RLS) — committed.
        DB::connection('pgsql_ddl')->table('loaner_fleet_vehicles')->insert([$seedRow($a), $seedRow($b)]);

        // Sanity / anti-false-pass: both rows are really there absent RLS.
        $committed = DB::connection('pgsql_ddl')->table('loaner_fleet_vehicles')
            ->whereIn('tenant_id', [$a, $b])->pluck('tenant_id')->all();
        expect($committed)->toHaveCount(2);

        // Read as tenant A on the app_user connection. TenantScope is removed, so the
        // ONLY surviving filter is Postgres FORCE RLS keyed off the app.tenant_id GUC.
        config(['database.default' => 'pgsql_app']);
        DB::purge('pgsql_app');

        $seen = SystemContext::runAsTenant('rooftop', $a, fn () => LoanerVehicle::on('pgsql_app')
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('tenant_id', [$a, $b])
            ->pluck('tenant_id')->all());

        expect($seen)->toHaveCount(1);   // exactly one row visible…
        expect($seen)->each->toBe($a);   // …and it is tenant A — B invisible under app_user RLS
    } finally {
        TenantGuc::clear();
        foreach ([
            'loaner_fleet_vehicles', 'loaner_fleet_license_plates', 'loaner_fleet_checkouts',
            'loaner_fleet_cost_entries', 'loaner_fleet_documents', 'loaner_fleet_settings',
        ] as $t) {
            DB::connection('pgsql_ddl')->statement("DROP TABLE IF EXISTS {$t} CASCADE");
        }
        config(['database.default' => $priorDefault]);
        DB::purge('pgsql_app');
        DB::purge('pgsql_ddl');
    }
});
