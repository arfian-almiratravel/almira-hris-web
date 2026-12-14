<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T13 schedule assignments (data dictionary §3, A06).
 *
 * One row per employee/work date. Status transitions (scheduled/changed/
 * cancelled) are recorded on the same row so history is not hard deleted and
 * the unique `(tenant, employee, work_date)` invariant always holds.
 */
return new class extends Migration
{
    public function up(): void
    {
        $mysql = Schema::getConnection()->getDriverName() === 'mysql';

        $ulid = static function (Blueprint $table, string $column, bool $nullable = false) use ($mysql) {
            $definition = $table->char($column, 26);

            if ($mysql) {
                $definition->charset('ascii')->collation('ascii_bin');
            }

            if ($nullable) {
                $definition->nullable();
            }

            return $definition;
        };

        Schema::create('schedule_assignments', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $ulid($table, 'employee_id');
            $ulid($table, 'shift_id');
            $table->date('work_date');
            $table->string('status', 20)->default('scheduled');
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'employee_id', 'work_date'], 'uq_schedule_assignments_employee_date');
            $table->index(['tenant_id', 'work_date', 'status'], 'idx_schedule_assignments_date');
            $table->index(['tenant_id', 'shift_id'], 'idx_schedule_assignments_shift');

            $table->foreign('tenant_id', 'fk_schedule_assignments_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'employee_id'], 'fk_schedule_assignments_employee')
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'shift_id'], 'fk_schedule_assignments_shift')
                ->references(['tenant_id', 'id'])
                ->on('shifts')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `schedule_assignments` ADD CONSTRAINT `chk_schedule_assignments_status` CHECK (`status` IN ('scheduled', 'changed', 'cancelled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_assignments');
    }
};
