<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * loaner_fleet_checkouts — matches 01-schema.sql column-for-column.
 * tenant_type enum → string; NOT NULL DEFAULT now() timestamp columns become
 * nullable-no-default (Eloquent supplies the values). FAIL-CLOSED tenant RLS
 * reproduced verbatim from core's enforce_real_rls.
 */
return new class extends Migration
{
    private const T = 'loaner_fleet_checkouts';

    public function up(): void
    {
        if (! Schema::hasTable(self::T)) {
            Schema::create(self::T, function (Blueprint $t) {
                $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
                $t->string('tenant_type');
                $t->uuid('tenant_id');
                $t->uuid('vehicle_id');
                $t->text('checkout_type')->default('customer');
                $t->uuid('customer_id')->nullable();
                $t->text('customer_name')->nullable();
                $t->text('customer_phone')->nullable();
                $t->text('customer_email')->nullable();
                $t->uuid('employee_id')->nullable();
                $t->text('employee_name')->nullable();
                $t->uuid('service_advisor_id')->nullable();
                $t->text('service_advisor_name')->nullable();
                $t->text('ro_number')->nullable();
                $t->integer('odometer_out');
                $t->integer('odometer_in')->nullable();
                $t->integer('fuel_level_out');
                $t->integer('fuel_level_in')->nullable();
                $t->text('cleaning_status_in')->nullable();
                $t->timestampTz('checked_out_at')->nullable();
                $t->timestampTz('expected_return_at')->nullable();
                $t->timestampTz('checked_in_at')->nullable();
                $t->integer('miles_driven')->nullable();
                $t->integer('daily_mileage_limit')->default(100);
                $t->boolean('mileage_exceeded')->default(false);
                $t->text('status')->default('active');
                $t->text('notes')->nullable();
                $t->timestampsTz();
                $t->uuid('license_plate_id')->nullable();
                $t->text('license_plate_label')->nullable();
                $t->text('license_plate_state')->nullable();
                $t->text('license_plate_tag_number')->nullable();
                $t->timestampTz('deleted_at')->nullable();
                $t->uuid('deleted_by_id')->nullable();
                $t->text('delete_reason')->nullable();
                $t->timestampTz('edited_at')->nullable();
                $t->uuid('edited_by_id')->nullable();
                $t->integer('edit_count')->default(0);
            });
            DB::statement('CREATE INDEX idx_loaner_fleet_checkouts_active ON public.loaner_fleet_checkouts USING btree (tenant_type, tenant_id) WHERE deleted_at IS NULL');
            DB::statement('CREATE INDEX loaner_fleet_checkouts_status_idx ON public.loaner_fleet_checkouts USING btree (status)');
            DB::statement('CREATE INDEX loaner_fleet_checkouts_tenant_idx ON public.loaner_fleet_checkouts USING btree (tenant_type, tenant_id)');
            DB::statement('CREATE INDEX loaner_fleet_checkouts_vehicle_idx ON public.loaner_fleet_checkouts USING btree (vehicle_id)');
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
