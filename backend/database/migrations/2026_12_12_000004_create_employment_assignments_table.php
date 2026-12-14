<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * MySQL cannot express "no overlapping effective ranges per employee" as a
     * constraint. The assignment service must close the previous row and open
     * the next one inside a single transaction; `(tenant_id, employee_id,
     * effective_from)` is unique so one employee cannot have two assignments
     * starting on the same date. Date-range overlap across different start
     * dates is still enforced by the service.
     */
    public function up(): void
    {
        $mysql = Schema::getConnection()->getDriverName() === 'mysql';

        $ulid = static function (Blueprint $table, string $column, int $length = 26, bool $nullable = false) use ($mysql) {
            $definition = $table->char($column, $length);

            if ($mysql) {
                $definition->charset('ascii')->collation('ascii_bin');
            }

            if ($nullable) {
                $definition->nullable();
            }

            return $definition;
        };
        Schema::create('employment_assignments', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id', 26);
            $ulid($table, 'tenant_id', 26);
            $ulid($table, 'employee_id', 26);
            $ulid($table, 'org_unit_id', 26);
            $ulid($table, 'job_position_id', 26);
            $ulid($table, 'job_level_id', 26, true);
            $ulid($table, 'grade_id', 26, true);
            $ulid($table, 'manager_employee_id', 26, true);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'employee_id', 'effective_from'], 'unq_assignments_employee_effective_from');
            $table->index(['tenant_id', 'manager_employee_id'], 'idx_assignments_manager');

            $table->foreign('tenant_id', 'fk_assignments_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'employee_id'], 'fk_assignments_employee')
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'org_unit_id'], 'fk_assignments_org_unit')
                ->references(['tenant_id', 'id'])
                ->on('org_units')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'job_position_id'], 'fk_assignments_job_position')
                ->references(['tenant_id', 'id'])
                ->on('job_positions')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'job_level_id'], 'fk_assignments_job_level')
                ->references(['tenant_id', 'id'])
                ->on('job_levels')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'grade_id'], 'fk_assignments_grade')
                ->references(['tenant_id', 'id'])
                ->on('grades')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'manager_employee_id'], 'fk_assignments_manager')
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employment_assignments');
    }
};
