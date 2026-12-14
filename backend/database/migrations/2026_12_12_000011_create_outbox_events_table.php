<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Transactional outbox (A08, AC-P18-3/6, AC-X14).
 *
 * Rows are written inside the domain transaction and published *after* commit.
 * Payload stays minimal and redacted (no PII, token, or raw body).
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

        Schema::create('outbox_events', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id', 26);
            $table->string('event_type', 80);
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->dateTime('available_at', 3);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->dateTime('published_at', 3)->nullable();
            $table->dateTime('created_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status', 'available_at']);

            $table->foreign('tenant_id', 'fk_outbox_events_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `outbox_events` ADD CONSTRAINT `chk_outbox_events_status` CHECK (`status` IN ('pending', 'processing', 'published', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
    }
};
