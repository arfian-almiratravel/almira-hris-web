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

        Schema::create('memberships', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id', 26);
            $ulid($table, 'tenant_id', 26);
            $ulid($table, 'user_id', 26);
            $ulid($table, 'employee_id', 26, true);
            $table->string('status', 20)->default('invited');
            $table->dateTime('joined_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'user_id']);
            $table->unique(['tenant_id', 'employee_id']);
            $table->index(['tenant_id', 'status']);

            $table->foreign('tenant_id', 'fk_memberships_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign('user_id', 'fk_memberships_user')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
            $table->foreign(['tenant_id', 'employee_id'], 'fk_memberships_employee')
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `memberships` ADD CONSTRAINT `chk_memberships_status` CHECK (`status` IN ('invited', 'active', 'inactive'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }
};
