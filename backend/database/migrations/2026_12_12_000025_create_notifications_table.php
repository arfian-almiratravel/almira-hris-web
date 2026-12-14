<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T15 in-app notifications (data dictionary §6, AC-T15-2/3, AC-P18-3).
 *
 * Laravel's notifications table plus a mandatory `tenant_id`. The primary key
 * stays a UUID CHAR(36) as the documented framework exception to the ULID rule.
 * Notifications are written only by the outbox consumer, after the domain
 * transaction commits, and carry a minimal non-PII payload.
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

        Schema::create('notifications', function (Blueprint $table) use ($ulid) {
            $table->uuid('id')->primary();
            $ulid($table, 'tenant_id');
            $table->string('type');
            $table->string('notifiable_type');
            $ulid($table, 'notifiable_id');
            $table->json('data');
            $table->dateTime('read_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->index(
                ['tenant_id', 'notifiable_type', 'notifiable_id', 'read_at'],
                'idx_notifications_tenant_notifiable_read',
            );

            $table->foreign('tenant_id', 'fk_notifications_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
