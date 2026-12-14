<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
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

        Schema::create('org_units', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id', 26);
            $ulid($table, 'tenant_id', 26);
            $ulid($table, 'parent_id', 26, true);
            $table->string('type', 20);
            $table->string('code', 30);
            $table->string('name', 150);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->dateTime('archived_at', 3)->nullable();

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'parent_id']);

            $table->foreign('tenant_id', 'fk_org_units_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'parent_id'], 'fk_org_units_parent')
                ->references(['tenant_id', 'id'])
                ->on('org_units')
                ->restrictOnDelete();
        });

        Schema::create('job_positions', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id', 26);
            $ulid($table, 'tenant_id', 26);
            $table->string('code', 30);
            $table->string('name', 150);
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->dateTime('archived_at', 3)->nullable();

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);

            $table->foreign('tenant_id', 'fk_job_positions_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
        });

        Schema::create('job_levels', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id', 26);
            $ulid($table, 'tenant_id', 26);
            $table->string('code', 30);
            $table->string('name', 100);
            $table->smallInteger('rank')->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->dateTime('archived_at', 3)->nullable();

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);

            $table->foreign('tenant_id', 'fk_job_levels_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
        });

        Schema::create('grades', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id', 26);
            $ulid($table, 'tenant_id', 26);
            $table->string('code', 30);
            $table->string('name', 100);
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->dateTime('archived_at', 3)->nullable();

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);

            $table->foreign('tenant_id', 'fk_grades_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `org_units` ADD CONSTRAINT `chk_org_units_type` CHECK (`type` IN ('branch', 'department', 'division', 'team'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('grades');
        Schema::dropIfExists('job_levels');
        Schema::dropIfExists('job_positions');
        Schema::dropIfExists('org_units');
    }
};
