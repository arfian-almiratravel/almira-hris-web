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

        Schema::create('employees', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id', 26);
            $ulid($table, 'tenant_id', 26);
            $table->string('employee_number', 50);
            $table->string('full_name', 150);
            $table->string('status', 20)->default('active');
            $table->date('join_date')->nullable();
            $table->date('end_date')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'employee_number']);
            $table->index(['tenant_id', 'status', 'full_name']);

            $table->foreign('tenant_id', 'fk_employees_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `employees` ADD CONSTRAINT `chk_employees_status` CHECK (`status` IN ('active', 'inactive', 'terminated'))");
        }

        Schema::create('employee_private', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id', 26);
            $ulid($table, 'tenant_id', 26);
            $ulid($table, 'employee_id', 26);
            $table->date('birth_date')->nullable();
            $table->string('birth_place', 100)->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('marital_status', 30)->nullable();
            $table->string('religion', 50)->nullable();
            $table->text('nik_encrypted')->nullable();
            $table->text('npwp_encrypted')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 190)->nullable();
            $table->text('address')->nullable();
            $table->json('emergency_contact')->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'employee_id']);

            $table->foreign('tenant_id', 'fk_employee_private_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'employee_id'], 'fk_employee_private_employee')
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employee_private');
        Schema::dropIfExists('employees');
    }
};
