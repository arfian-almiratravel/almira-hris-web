<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T13 shift master (data dictionary §3, A06).
 *
 * Shift times are tenant-local. `spans_next_day` marks an overnight shift
 * whose end time falls on the following calendar day. Masters are archived,
 * never hard deleted.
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

        Schema::create('shifts', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $table->string('name', 100);
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('spans_next_day')->default(false);
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->dateTime('archived_at', 3)->nullable();

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'archived_at', 'effective_from'], 'idx_shifts_active');

            $table->foreign('tenant_id', 'fk_shifts_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement('ALTER TABLE `shifts` ADD CONSTRAINT `chk_shifts_break` CHECK (`break_minutes` >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
