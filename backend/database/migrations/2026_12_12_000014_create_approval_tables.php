<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T12 approval engine schema (data dictionary §5).
 *
 * One approval instance per request/step, one decision per instance, and
 * time-bound per-feature delegations. All identifiers are ULID CHAR(26),
 * tenant-owned rows are unique on `(tenant_id, id)`, and risky relations use
 * composite tenant FKs so a row can never point across tenants.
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

        Schema::create('approval_rules', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $table->string('feature', 30);
            $table->unsignedInteger('version');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'feature', 'version']);
            $table->index(['tenant_id', 'feature', 'is_active', 'effective_from'], 'idx_approval_rules_active');

            $table->foreign('tenant_id', 'fk_approval_rules_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `approval_rules` ADD CONSTRAINT `chk_approval_rules_feature` CHECK (`feature` IN ('leave', 'attendance_correction'))");
            DB::statement('ALTER TABLE `approval_rules` ADD CONSTRAINT `chk_approval_rules_version` CHECK (`version` >= 1)');
        }

        Schema::create('approval_steps', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $ulid($table, 'approval_rule_id');
            $table->unsignedSmallInteger('sequence');
            $table->string('approver_type', 20);
            $ulid($table, 'approver_role_id', 26, true);
            $ulid($table, 'approver_user_id', 26, true);
            $table->boolean('is_required')->default(true);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['approval_rule_id', 'sequence'], 'uq_approval_steps_rule_sequence');
            $table->index(['tenant_id', 'approval_rule_id']);

            $table->foreign('tenant_id', 'fk_approval_steps_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'approval_rule_id'], 'fk_approval_steps_rule')
                ->references(['tenant_id', 'id'])
                ->on('approval_rules')
                ->cascadeOnDelete();
            $table->foreign('approver_role_id', 'fk_approval_steps_role')
                ->references('id')
                ->on('roles')
                ->restrictOnDelete();
            $table->foreign('approver_user_id', 'fk_approval_steps_user')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `approval_steps` ADD CONSTRAINT `chk_approval_steps_type` CHECK (`approver_type` IN ('manager', 'role', 'user'))");
            DB::statement('ALTER TABLE `approval_steps` ADD CONSTRAINT `chk_approval_steps_sequence` CHECK (`sequence` >= 1)');
        }

        Schema::create('approval_instances', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $table->string('approvable_type', 50);
            $ulid($table, 'approvable_id');
            $ulid($table, 'approval_rule_id');
            $table->unsignedInteger('approval_rule_version');
            $table->unsignedSmallInteger('step_sequence');
            $ulid($table, 'resolved_approver_membership_id', 26, true);
            $table->string('resolved_from', 20);
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(
                ['tenant_id', 'approvable_type', 'approvable_id', 'step_sequence'],
                'uq_approval_instances_subject_step',
            );
            $table->index(['tenant_id', 'status', 'created_at'], 'idx_approval_instances_status');
            $table->index(['tenant_id', 'resolved_approver_membership_id', 'status'], 'idx_approval_instances_approver');

            $table->foreign('tenant_id', 'fk_approval_instances_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'approval_rule_id'], 'fk_approval_instances_rule')
                ->references(['tenant_id', 'id'])
                ->on('approval_rules')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'resolved_approver_membership_id'], 'fk_approval_instances_approver')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `approval_instances` ADD CONSTRAINT `chk_approval_instances_status` CHECK (`status` IN ('pending', 'approved', 'rejected', 'cancelled'))");
            DB::statement("ALTER TABLE `approval_instances` ADD CONSTRAINT `chk_approval_instances_resolved_from` CHECK (`resolved_from` IN ('manager', 'hr', 'admin'))");
            DB::statement('ALTER TABLE `approval_instances` ADD CONSTRAINT `chk_approval_instances_version` CHECK (`version` >= 1)');
            DB::statement('ALTER TABLE `approval_instances` ADD CONSTRAINT `chk_approval_instances_step` CHECK (`step_sequence` >= 1)');
            DB::statement('ALTER TABLE `approval_instances` ADD CONSTRAINT `chk_approval_instances_rule_version` CHECK (`approval_rule_version` >= 1)');
        }

        Schema::create('delegations', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $ulid($table, 'delegator_membership_id');
            $ulid($table, 'delegate_membership_id');
            $table->string('feature', 30);
            $table->dateTime('starts_at', 3);
            $table->dateTime('ends_at', 3);
            $table->string('status', 20)->default('active');
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'delegate_membership_id', 'feature', 'status'], 'idx_delegations_delegate');
            $table->index(['tenant_id', 'delegator_membership_id', 'feature', 'status'], 'idx_delegations_delegator');

            $table->foreign('tenant_id', 'fk_delegations_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'delegator_membership_id'], 'fk_delegations_delegator')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'delegate_membership_id'], 'fk_delegations_delegate')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `delegations` ADD CONSTRAINT `chk_delegations_feature` CHECK (`feature` IN ('leave', 'attendance_correction'))");
            DB::statement("ALTER TABLE `delegations` ADD CONSTRAINT `chk_delegations_status` CHECK (`status` IN ('active', 'revoked', 'expired'))");
            DB::statement('ALTER TABLE `delegations` ADD CONSTRAINT `chk_delegations_window` CHECK (`ends_at` > `starts_at`)');
        }

        Schema::create('approval_decisions', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $ulid($table, 'approval_instance_id');
            $ulid($table, 'approver_membership_id');
            $ulid($table, 'acted_for_membership_id', 26, true);
            $ulid($table, 'delegation_id', 26, true);
            $table->string('decision', 20);
            $table->string('reason', 200)->nullable();
            $table->dateTime('decided_at', 3);
            $table->unsignedInteger('version');

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'approval_instance_id'], 'uq_approval_decisions_instance');
            $table->index(['tenant_id', 'decided_at']);

            $table->foreign('tenant_id', 'fk_approval_decisions_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'approval_instance_id'], 'fk_approval_decisions_instance')
                ->references(['tenant_id', 'id'])
                ->on('approval_instances')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'approver_membership_id'], 'fk_approval_decisions_approver')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'acted_for_membership_id'], 'fk_approval_decisions_acted_for')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'delegation_id'], 'fk_approval_decisions_delegation')
                ->references(['tenant_id', 'id'])
                ->on('delegations')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `approval_decisions` ADD CONSTRAINT `chk_approval_decisions_decision` CHECK (`decision` IN ('approved', 'rejected', 'cancelled'))");
            DB::statement('ALTER TABLE `approval_decisions` ADD CONSTRAINT `chk_approval_decisions_version` CHECK (`version` >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_decisions');
        Schema::dropIfExists('delegations');
        Schema::dropIfExists('approval_instances');
        Schema::dropIfExists('approval_steps');
        Schema::dropIfExists('approval_rules');
    }
};
