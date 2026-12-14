<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T14 leave policies (data dictionary §4, A07).
 *
 * A policy change always creates a new version row; `(tenant_id, code, version)`
 * is unique so historical requests keep their snapshot and balances are never
 * rewritten by an edit. R1 enforces `unit = day`; half-day/hour are modelled
 * and only usable when the policy enables them.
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

        Schema::create('leave_policies', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('balance_type', 20);
            $table->string('unit', 10)->default('day');
            $table->json('accrual_rule')->nullable();
            $table->json('expiry_rule')->nullable();
            $table->boolean('allow_negative')->default(false);
            $table->boolean('allow_half_day')->default(false);
            $table->boolean('allow_hour')->default(false);
            $table->decimal('default_grant', 10, 2)->default(0);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('archived_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code', 'version'], 'uq_leave_policies_code_version');
            $table->index(['tenant_id', 'balance_type', 'effective_from'], 'idx_leave_policies_type');
            $table->index(['tenant_id', 'archived_at'], 'idx_leave_policies_archived');

            $table->foreign('tenant_id', 'fk_leave_policies_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `leave_policies` ADD CONSTRAINT `chk_leave_policies_balance_type` CHECK (`balance_type` IN ('fixed', 'anniversary', 'unlimited'))");
            DB::statement("ALTER TABLE `leave_policies` ADD CONSTRAINT `chk_leave_policies_unit` CHECK (`unit` IN ('day'))");
            DB::statement('ALTER TABLE `leave_policies` ADD CONSTRAINT `chk_leave_policies_version` CHECK (`version` >= 1)');
            DB::statement('ALTER TABLE `leave_policies` ADD CONSTRAINT `chk_leave_policies_grant` CHECK (`default_grant` >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_policies');
    }
};
