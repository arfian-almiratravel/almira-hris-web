<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotency records (AC-P07-3, AC-X03, AC-P18).
 *
 * A retried operation with the same key + payload replays the stored result; a
 * different payload hash for the same key is a conflict (409 at the HTTP layer).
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

        Schema::create('idempotency_records', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $ulid($table, 'actor_membership_id');
            $table->string('operation', 80);
            $table->string('idempotency_key', 100);
            $table->char('request_hash', 64);
            $table->string('result_type', 50)->nullable();
            $ulid($table, 'result_id', 26, true);
            $table->dateTime('created_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(
                ['tenant_id', 'actor_membership_id', 'operation', 'idempotency_key'],
                'uq_idempotency_scope_key',
            );
            $table->index(['tenant_id', 'operation', 'created_at']);

            $table->foreign('tenant_id', 'fk_idempotency_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'actor_membership_id'], 'fk_idempotency_actor')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_records');
    }
};
