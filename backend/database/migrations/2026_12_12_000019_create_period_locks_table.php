<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T13 monthly period locks (data dictionary §3, A06).
 *
 * One row per tenant/month. Unlock keeps the same row and records actor/time/
 * reason; re-lock reuses that row. The domain service enforces the invariant
 * that period_end is the last day of period_start's month.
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

        Schema::create('period_locks', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20)->default('locked');
            $ulid($table, 'locked_by_membership_id', true);
            $table->dateTime('locked_at', 3)->nullable();
            $ulid($table, 'unlocked_by_membership_id', true);
            $table->dateTime('unlocked_at', 3)->nullable();
            $table->string('unlock_reason', 200)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'period_start'], 'uq_period_locks_tenant_period');
            $table->index(['tenant_id', 'status'], 'idx_period_locks_status');

            $table->foreign('tenant_id', 'fk_period_locks_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'locked_by_membership_id'], 'fk_period_locks_locked_by')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'unlocked_by_membership_id'], 'fk_period_locks_unlocked_by')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `period_locks` ADD CONSTRAINT `chk_period_locks_status` CHECK (`status` IN ('locked', 'unlocked'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('period_locks');
    }
};
