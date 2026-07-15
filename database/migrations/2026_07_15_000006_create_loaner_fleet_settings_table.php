<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * loaner_fleet_settings — matches 01-schema.sql column-for-column. Vestigial in the
 * PHP port (settings resolve through core PluginSettings, not this table), but shipped
 * for schema parity with the in-tree plugin. Source column defaults are preserved.
 * tenant_type enum → string; FAIL-CLOSED tenant RLS reproduced verbatim.
 */
return new class extends Migration
{
    private const T = 'loaner_fleet_settings';

    public function up(): void
    {
        if (! Schema::hasTable(self::T)) {
            Schema::create(self::T, function (Blueprint $t) {
                $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
                $t->string('tenant_type');
                $t->uuid('tenant_id');
                $t->integer('daily_mileage_limit_default')->default(100);
                $t->integer('fuel_alert_threshold')->default(2);
                $t->integer('registration_alert_days')->default(30);
                $t->integer('insurance_alert_days')->default(30);
                $t->decimal('mileage_wear_rate_per_mile', 6, 4)->default(0.15);
                $t->decimal('cleaning_cost_per_detail', 8, 2)->default(25);
                $t->timestampsTz();
            });
            DB::statement('CREATE INDEX loaner_fleet_settings_tenant_idx ON public.loaner_fleet_settings USING btree (tenant_type, tenant_id)');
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
