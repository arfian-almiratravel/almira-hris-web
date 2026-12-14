<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T14 leave requests (data dictionary §4, A07, T14 contract).
 *
 * A request snapshots its policy version and policy fields so later policy
 * changes never rewrite history. The requester membership is the employee's
 * membership used for approval routing; `requested_by_membership_id` records
 * the actor (HR on-behalf) for audit. `version` is the optimistic lock used by
 * draft updates, submit and cancel.
 */
return new class extends Migration
{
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

        Schema::create('leave_requests', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $ulid($table, 'employee_id');
            $ulid($table, 'leave_account_id');
            $ulid($table, 'leave_policy_id');
            $table->unsignedInteger('leave_policy_version');
            $ulid($table, 'requester_membership_id');
            $ulid($table, 'requested_by_membership_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('duration_type', 20);
            $table->string('half_day_period', 10)->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->decimal('quantity', 10, 2);
            $table->string('unit', 10)->default('day');
            $table->string('request_type', 30);
            $table->string('reason', 200)->default('');
            $table->string('status', 30)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->json('policy_snapshot');
            $table->dateTime('submitted_at', 3)->nullable();
            $table->dateTime('decided_at', 3)->nullable();
            $table->string('cancellation_reason', 200)->nullable();
            $table->dateTime('cancelled_at', 3)->nullable();
            $ulid($table, 'cancelled_by_membership_id', 26, true);
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'employee_id', 'start_date'], 'idx_leave_requests_employee_period');
            $table->index(['tenant_id', 'status', 'submitted_at'], 'idx_leave_requests_status');
            $table->index(['tenant_id', 'leave_account_id', 'status'], 'idx_leave_requests_account');
            $table->index(['tenant_id', 'leave_policy_id'], 'idx_leave_requests_policy');

            $table->foreign('tenant_id', 'fk_leave_requests_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'employee_id'], 'fk_leave_requests_employee')
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'leave_account_id'], 'fk_leave_requests_account')
                ->references(['tenant_id', 'id'])
                ->on('leave_accounts')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'leave_policy_id'], 'fk_leave_requests_policy')
                ->references(['tenant_id', 'id'])
                ->on('leave_policies')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'requester_membership_id'], 'fk_leave_requests_requester')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'requested_by_membership_id'], 'fk_leave_requests_actor')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'cancelled_by_membership_id'], 'fk_leave_requests_cancelled_by')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `leave_requests` ADD CONSTRAINT `chk_leave_requests_status` CHECK (`status` IN ('draft', 'submitted', 'awaiting_approval', 'approved', 'rejected', 'cancelled', 'reversed'))");
            DB::statement("ALTER TABLE `leave_requests` ADD CONSTRAINT `chk_leave_requests_duration` CHECK (`duration_type` IN ('full_day', 'half_day', 'hour'))");
            DB::statement("ALTER TABLE `leave_requests` ADD CONSTRAINT `chk_leave_requests_type` CHECK (`request_type` IN ('leave', 'sick', 'other'))");
            DB::statement("ALTER TABLE `leave_requests` ADD CONSTRAINT `chk_leave_requests_unit` CHECK (`unit` IN ('day'))");
            DB::statement('ALTER TABLE `leave_requests` ADD CONSTRAINT `chk_leave_requests_period` CHECK (`end_date` >= `start_date`)');
            DB::statement('ALTER TABLE `leave_requests` ADD CONSTRAINT `chk_leave_requests_quantity` CHECK (`quantity` > 0)');
            DB::statement('ALTER TABLE `leave_requests` ADD CONSTRAINT `chk_leave_requests_version` CHECK (`version` >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
