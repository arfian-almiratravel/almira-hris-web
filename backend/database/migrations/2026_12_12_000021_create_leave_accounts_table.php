<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T14 leave accounts (data dictionary §4, A07).
 *
 * One account per employee/policy/period. `opening_balance` is the period
 * grant and `balance_cache` is a cache of `opening + SUM(ledger.delta)`; the
 * ledger is authoritative and the cache is reconciled inside the same
 * transaction after every ledger write.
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

        Schema::create('leave_accounts', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $ulid($table, 'employee_id');
            $ulid($table, 'leave_policy_id');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('unit', 10)->default('day');
            $table->decimal('opening_balance', 10, 2);
            $table->decimal('balance_cache', 10, 2);
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(
                ['tenant_id', 'employee_id', 'leave_policy_id', 'period_start', 'period_end'],
                'uq_leave_accounts_scope',
            );
            $table->index(['tenant_id', 'employee_id', 'period_start'], 'idx_leave_accounts_employee_period');

            $table->foreign('tenant_id', 'fk_leave_accounts_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'employee_id'], 'fk_leave_accounts_employee')
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'leave_policy_id'], 'fk_leave_accounts_policy')
                ->references(['tenant_id', 'id'])
                ->on('leave_policies')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `leave_accounts` ADD CONSTRAINT `chk_leave_accounts_unit` CHECK (`unit` IN ('day'))");
            DB::statement('ALTER TABLE `leave_accounts` ADD CONSTRAINT `chk_leave_accounts_period` CHECK (`period_end` >= `period_start`)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_accounts');
    }
};
