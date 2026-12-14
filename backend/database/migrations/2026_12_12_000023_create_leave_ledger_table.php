<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T14 leave ledger (data dictionary §4, A07).
 *
 * Append-only authoritative balance movement. `(tenant_id, event_key)` is
 * unique so approving, cancelling or reversing twice can never double-post.
 * `balance_after` is the running balance snapshot for audit; the account cache
 * is reconciled from the sum of deltas.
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

        Schema::create('leave_ledger', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $ulid($table, 'leave_account_id');
            $ulid($table, 'leave_request_id', 26, true);
            $table->string('event_key', 100);
            $table->decimal('delta', 10, 2);
            $table->decimal('balance_after', 10, 2);
            $table->string('source_type', 30);
            $ulid($table, 'created_by_membership_id', 26, true);
            $table->dateTime('created_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'event_key'], 'uq_leave_ledger_event_key');
            $table->index(['tenant_id', 'leave_account_id', 'created_at'], 'idx_leave_ledger_account');
            $table->index(['tenant_id', 'leave_request_id'], 'idx_leave_ledger_request');

            $table->foreign('tenant_id', 'fk_leave_ledger_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'leave_account_id'], 'fk_leave_ledger_account')
                ->references(['tenant_id', 'id'])
                ->on('leave_accounts')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'leave_request_id'], 'fk_leave_ledger_request')
                ->references(['tenant_id', 'id'])
                ->on('leave_requests')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'created_by_membership_id'], 'fk_leave_ledger_actor')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `leave_ledger` ADD CONSTRAINT `chk_leave_ledger_source` CHECK (`source_type` IN ('approval', 'cancellation', 'reversal', 'accrual', 'adjustment'))");
            DB::statement('ALTER TABLE `leave_ledger` ADD CONSTRAINT `chk_leave_ledger_delta` CHECK (`delta` <> 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_ledger');
    }
};
