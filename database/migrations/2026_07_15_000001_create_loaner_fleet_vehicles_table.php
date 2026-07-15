<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * loaner_fleet_vehicles — matches docker/postgres/init/01-schema.sql column-for-column.
 * Sanctioned divergence: tenant_type native pg enum → string (the RLS predicate casts
 * (tenant_type)::text, so it is enum/string agnostic). The in-tree schema shipped a
 * FAIL-OPEN baseline policy; as an extracted plugin we reproduce the platform's
 * FAIL-CLOSED tenant RLS verbatim from core's enforce_real_rls (a clean external
 * install is never swept by that core migration, so skipping RLS would leave the
 * table with no tenant isolation).
 */
return new class extends Migration
{
    private const T = 'loaner_fleet_vehicles';

    public function up(): void
    {
        if (! Schema::hasTable(self::T)) {
            Schema::create(self::T, function (Blueprint $t) {
                $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
                $t->string('tenant_type');
                $t->uuid('tenant_id');
                $t->text('vin')->nullable();
                $t->text('license_plate')->nullable();
                $t->text('make');
                $t->text('model');
                $t->text('year');
                $t->text('color')->nullable();
                $t->integer('current_odometer')->default(0);
                $t->integer('fuel_level')->default(8);
                $t->text('cleaning_status')->default('clean');
                $t->text('loaner_bay')->nullable();
                $t->text('status')->default('available');
                $t->timestampTz('registration_expires_at')->nullable();
                $t->timestampTz('insurance_expires_at')->nullable();
                $t->text('notes')->nullable();
                $t->boolean('is_active')->default(true);
                $t->timestampsTz(); // created_at/updated_at supplied by Eloquent
                $t->uuid('active_license_plate_id')->nullable();
                $t->timestampTz('deleted_at')->nullable();
                $t->uuid('deleted_by_id')->nullable();
                $t->text('delete_reason')->nullable();
                $t->timestampTz('edited_at')->nullable();
                $t->uuid('edited_by_id')->nullable();
                $t->integer('edit_count')->default(0);
            });
            DB::statement('CREATE INDEX idx_loaner_fleet_vehicles_active ON public.loaner_fleet_vehicles USING btree (tenant_type, tenant_id) WHERE deleted_at IS NULL');
            DB::statement('CREATE INDEX loaner_fleet_vehicles_plate_idx ON public.loaner_fleet_vehicles USING btree (license_plate)');
            DB::statement('CREATE INDEX loaner_fleet_vehicles_status_idx ON public.loaner_fleet_vehicles USING btree (status)');
            DB::statement('CREATE INDEX loaner_fleet_vehicles_tenant_idx ON public.loaner_fleet_vehicles USING btree (tenant_type, tenant_id)');
        }
        $this->applyRls();
    }

    private function applyRls(): void
    {
        $t = self::T;
        $predicate = <<<'SQL'
            current_setting('app.bypass_rls', true) = '1'
            OR ( (tenant_type)::text = current_setting('app.tenant_type', true)
                 AND (tenant_id)::text = NULLIF(current_setting('app.tenant_id', true), '') )
        SQL;
        DB::unprepared("ALTER TABLE public.{$t} ENABLE ROW LEVEL SECURITY;");
        DB::unprepared("DROP POLICY IF EXISTS {$t}_tenant_isolation ON public.{$t};");
        DB::unprepared("CREATE POLICY {$t}_tenant_isolation ON public.{$t} USING ({$predicate});");
        DB::unprepared("ALTER TABLE public.{$t} FORCE ROW LEVEL SECURITY;");
        DB::unprepared(<<<SQL
            DO \$\$ BEGIN
              IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'app_user') THEN
                EXECUTE 'GRANT SELECT, INSERT, UPDATE, DELETE ON public.{$t} TO app_user';
                EXECUTE 'GRANT USAGE, SELECT, UPDATE ON ALL SEQUENCES IN SCHEMA public TO app_user';
              END IF;
            END \$\$;
        SQL);
    }

    public function down(): void
    {
        $t = self::T;
        DB::unprepared("ALTER TABLE public.{$t} NO FORCE ROW LEVEL SECURITY;");
        DB::unprepared("DROP POLICY IF EXISTS {$t}_tenant_isolation ON public.{$t};");
        Schema::dropIfExists(self::T);
    }
};
