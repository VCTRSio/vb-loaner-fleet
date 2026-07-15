<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * loaner_fleet_cost_entries — matches 01-schema.sql column-for-column.
 * No updated_at (the LoanerCostEntry model sets UPDATED_AT = null). amount is
 * numeric(10,2). FAIL-CLOSED tenant RLS reproduced verbatim from enforce_real_rls.
 */
return new class extends Migration
{
    private const T = 'loaner_fleet_cost_entries';

    public function up(): void
    {
        if (! Schema::hasTable(self::T)) {
            Schema::create(self::T, function (Blueprint $t) {
                $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
                $t->string('tenant_type');
                $t->uuid('tenant_id');
                $t->uuid('vehicle_id');
                $t->uuid('checkout_id')->nullable();
                $t->text('cost_type');
                $t->decimal('amount', 10, 2);
                $t->text('description')->nullable();
                $t->timestampTz('occurred_at')->nullable();
                $t->uuid('created_by')->nullable();
                $t->timestampTz('created_at')->nullable();
            });
            DB::statement('CREATE INDEX loaner_fleet_cost_tenant_idx ON public.loaner_fleet_cost_entries USING btree (tenant_type, tenant_id)');
            DB::statement('CREATE INDEX loaner_fleet_cost_vehicle_idx ON public.loaner_fleet_cost_entries USING btree (vehicle_id)');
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
