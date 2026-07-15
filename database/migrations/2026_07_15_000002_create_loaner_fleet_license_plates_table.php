<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * loaner_fleet_license_plates — matches 01-schema.sql column-for-column.
 * tenant_type enum → string; FAIL-CLOSED tenant RLS reproduced verbatim from
 * core's enforce_real_rls (see the vehicles migration for the full rationale).
 */
return new class extends Migration
{
    private const T = 'loaner_fleet_license_plates';

    public function up(): void
    {
        if (! Schema::hasTable(self::T)) {
            Schema::create(self::T, function (Blueprint $t) {
                $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
                $t->string('tenant_type');
                $t->uuid('tenant_id');
                $t->text('state');
                $t->text('tag_number');
                $t->text('display_label')->nullable();
                $t->text('plate_type')->nullable();
                $t->text('status')->default('available');
                $t->uuid('assigned_staff_id')->nullable();
                $t->text('assigned_staff_name')->nullable();
                $t->uuid('reserved_checkout_id')->nullable();
                $t->timestampTz('registration_expires_at')->nullable();
                $t->timestampTz('issued_at')->nullable();
                $t->text('notes')->nullable();
                $t->timestampsTz();
            });
            DB::statement('CREATE INDEX loaner_fleet_license_plates_status_idx ON public.loaner_fleet_license_plates USING btree (status)');
            DB::statement('CREATE INDEX loaner_fleet_license_plates_tag_idx ON public.loaner_fleet_license_plates USING btree (state, tag_number)');
            DB::statement('CREATE INDEX loaner_fleet_license_plates_tenant_idx ON public.loaner_fleet_license_plates USING btree (tenant_type, tenant_id)');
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
