<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit trail (A08, AC-P18-1/2, AC-X13).
 *
 * `tenant_id`/`actor_membership_id` are nullable for pre-auth or failed-login
 * events that have no trusted tenant yet. Values are never stored here: only
 * field names in `changed_fields`, never NIK/NPWP/token/password/body.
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

        Schema::create('audit_events', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id', 26, true);
            $ulid($table, 'actor_membership_id', 26, true);
            $table->string('action', 80);
            $table->string('entity_type', 50)->nullable();
            $ulid($table, 'entity_id', 26, true);
            $table->string('outcome', 20);
            $ulid($table, 'correlation_id', 26, true);
            $table->json('changed_fields')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->dateTime('created_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'action']);
            $table->index(['tenant_id', 'entity_type', 'entity_id']);
            $table->index('correlation_id');

            $table->foreign('tenant_id', 'fk_audit_events_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign('actor_membership_id', 'fk_audit_events_actor')
                ->references('id')
                ->on('memberships')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `audit_events` ADD CONSTRAINT `chk_audit_events_outcome` CHECK (`outcome` IN ('success', 'denied', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
