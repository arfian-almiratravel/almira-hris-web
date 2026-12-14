<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T13 attendance corrections (data dictionary §3, A06/A07).
 *
 * A correction is an approval subject (T12). Only `draft` rows can be edited/
 * submitted; approval effects are applied by the T13 subject handler, which
 * creates a new immutable event and never mutates the original.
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

        Schema::create('attendance_corrections', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $ulid($table, 'employee_id');
            $ulid($table, 'attendance_event_id', true);
            $table->string('correction_type', 30);
            $table->date('work_date');
            $table->json('old_values')->nullable();
            $table->json('new_values');
            $table->string('reason', 200);
            $table->string('status', 20)->default('draft');
            $ulid($table, 'requested_by_membership_id');
            $ulid($table, 'approved_by_membership_id', true);
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'employee_id', 'work_date'], 'idx_attendance_corrections_employee_date');
            $table->index(['tenant_id', 'status', 'created_at'], 'idx_attendance_corrections_status');
            $table->index(['tenant_id', 'attendance_event_id'], 'idx_attendance_corrections_event');

            $table->foreign('tenant_id', 'fk_attendance_corrections_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'employee_id'], 'fk_attendance_corrections_employee')
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'attendance_event_id'], 'fk_attendance_corrections_event')
                ->references(['tenant_id', 'id'])
                ->on('attendance_events')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'requested_by_membership_id'], 'fk_attendance_corrections_requester')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'approved_by_membership_id'], 'fk_attendance_corrections_approver')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `attendance_corrections` ADD CONSTRAINT `chk_attendance_corrections_type` CHECK (`correction_type` IN ('add', 'edit', 'void'))");
            DB::statement("ALTER TABLE `attendance_corrections` ADD CONSTRAINT `chk_attendance_corrections_status` CHECK (`status` IN ('draft', 'submitted', 'approved', 'rejected', 'applied', 'cancelled'))");
            DB::statement('ALTER TABLE `attendance_corrections` ADD CONSTRAINT `chk_attendance_corrections_version` CHECK (`version` >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
    }
};
