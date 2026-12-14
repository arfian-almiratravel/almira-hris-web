<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T15 fixed report export jobs (contract §0/§2.5, AC-T15-1/2/4, AC-P18-4).
 *
 * One row per CSV export. `status` is the authoritative job state (never a
 * notification payload). The file is a private `file_objects` row created only
 * after the job succeeds. Rows are tenant-scoped and use ULIDs.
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

        Schema::create('report_exports', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $ulid($table, 'requested_by_membership_id');
            $table->string('report_type', 20);
            $table->string('format', 10)->default('csv');
            $table->json('filters');
            $table->char('filters_hash', 64);
            $table->string('requested_scope', 20)->nullable();
            $table->char('requested_scope_hash', 64)->nullable();
            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $ulid($table, 'correlation_id', 26, true);
            $table->dateTime('started_at', 3)->nullable();
            $table->dateTime('finished_at', 3)->nullable();
            $table->dateTime('expires_at', 3)->nullable();
            $ulid($table, 'file_id', 26, true);
            $table->string('error_message', 255)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status', 'created_at'], 'idx_report_exports_status');
            $table->index(['tenant_id', 'requested_by_membership_id', 'created_at'], 'idx_report_exports_owner');

            $table->foreign('tenant_id', 'fk_report_exports_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'requested_by_membership_id'], 'fk_report_exports_requester')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'file_id'], 'fk_report_exports_file')
                ->references(['tenant_id', 'id'])
                ->on('file_objects')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `report_exports` ADD CONSTRAINT `chk_report_exports_status` CHECK (`status` IN ('queued', 'running', 'succeeded', 'failed'))");
            DB::statement("ALTER TABLE `report_exports` ADD CONSTRAINT `chk_report_exports_type` CHECK (`report_type` IN ('attendance', 'leave'))");
            DB::statement("ALTER TABLE `report_exports` ADD CONSTRAINT `chk_report_exports_format` CHECK (`format` IN ('csv'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
    }
};
