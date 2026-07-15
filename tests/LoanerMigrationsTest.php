<?php

use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/lf_bootstrap.php';

const LF_TABLES = [
    'loaner_fleet_vehicles',
    'loaner_fleet_license_plates',
    'loaner_fleet_checkouts',
    'loaner_fleet_cost_entries',
    'loaner_fleet_documents',
    'loaner_fleet_settings',
];

it('creates all six loaner_fleet tables', function () {
    lfRunMigrations();
    foreach (LF_TABLES as $t) {
        expect(Schema::hasTable($t))->toBeTrue("missing table {$t}");
    }
});

it('creates the checkouts + vehicles tables with expected columns', function () {
    lfRunMigrations();

    expect(Schema::hasColumns('loaner_fleet_vehicles', [
        'id', 'tenant_type', 'tenant_id', 'vin', 'license_plate', 'make', 'model', 'year',
        'current_odometer', 'fuel_level', 'cleaning_status', 'status', 'is_active',
        'active_license_plate_id', 'deleted_at', 'edit_count',
    ]))->toBeTrue();

    expect(Schema::hasColumns('loaner_fleet_checkouts', [
        'id', 'tenant_type', 'tenant_id', 'vehicle_id', 'checkout_type', 'customer_name',
        'odometer_out', 'fuel_level_out', 'checked_out_at', 'expected_return_at',
        'daily_mileage_limit', 'mileage_exceeded', 'status', 'license_plate_id', 'edit_count',
    ]))->toBeTrue();

    expect(Schema::hasColumns('loaner_fleet_cost_entries', [
        'id', 'tenant_type', 'tenant_id', 'vehicle_id', 'checkout_id', 'cost_type', 'amount', 'occurred_at', 'created_by',
    ]))->toBeTrue();
});

it('applies the fail-closed tenant_isolation policy + FORCE on every table', function () {
    lfRunMigrations();
    foreach (LF_TABLES as $t) {
        $pol = \DB::selectOne('SELECT polname FROM pg_policy WHERE polrelid = ?::regclass', ["public.{$t}"]);
        expect($pol?->polname)->toBe("{$t}_tenant_isolation", "policy missing on {$t}");
        $forced = \DB::selectOne('SELECT relforcerowsecurity FROM pg_class WHERE oid = ?::regclass', ["public.{$t}"]);
        expect($forced?->relforcerowsecurity)->toBeTrue("FORCE RLS not set on {$t}");
    }
});

it('is idempotent — running migrations twice does not error', function () {
    lfRunMigrations();
    lfRunMigrations();
    expect(Schema::hasTable('loaner_fleet_vehicles'))->toBeTrue();
});
