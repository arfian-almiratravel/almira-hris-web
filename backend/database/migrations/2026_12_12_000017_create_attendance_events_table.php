<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T13 append-only attendance events (data dictionary §3, A06).
 *
 * The original event is immutable. Corrections are new rows with
 * `source=correction` and `corrects_event_id`; `client_event_id` is unique per
 * tenant so a web/import retry can never create a duplicate. `external_id`
 * deduplicates CSV import rows.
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

        Schema::create('attendance_events', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $ulid($table, 'employee_id');
            $table->string('client_event_id', 64);
            $table->string('external_id', 64)->nullable();
            $table->string('event_type', 20);
            $table->dateTime('occurred_at', 3);
            $table->dateTime('received_at', 3);
            $table->date('work_date');
            $table->string('source', 20);
            $table->string('source_ip', 45)->nullable();
            $table->string('source_user_agent', 255)->nullable();
            $ulid($table, 'corrects_event_id', true);
            $table->string('status', 20)->default('recorded');
            $table->dateTime('created_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'client_event_id'], 'uq_attendance_events_client_event');
            $table->unique(['tenant_id', 'external_id'], 'uq_attendance_events_external');
            $table->index(['tenant_id', 'employee_id', 'work_date'], 'idx_attendance_events_employee_date');
            $table->index(['tenant_id', 'work_date', 'event_type'], 'idx_attendance_events_date_type');
            $table->index(['tenant_id', 'corrects_event_id'], 'idx_attendance_events_corrects');

            $table->foreign('tenant_id', 'fk_attendance_events_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'employee_id'], 'fk_attendance_events_employee')
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'corrects_event_id'], 'fk_attendance_events_corrects')
                ->references(['tenant_id', 'id'])
                ->on('attendance_events')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `attendance_events` ADD CONSTRAINT `chk_attendance_events_type` CHECK (`event_type` IN ('clock_in', 'clock_out'))");
            DB::statement("ALTER TABLE `attendance_events` ADD CONSTRAINT `chk_attendance_events_source` CHECK (`source` IN ('web', 'manual', 'import', 'correction'))");
            DB::statement("ALTER TABLE `attendance_events` ADD CONSTRAINT `chk_attendance_events_status` CHECK (`status` IN ('recorded'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_events');
    }
};
