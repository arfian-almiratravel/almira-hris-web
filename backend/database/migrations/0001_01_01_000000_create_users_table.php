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

        Schema::create('users', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id', 26);
            $table->string('name', 150);
            $table->string('email', 190)->unique();
            $table->string('password', 255);
            $table->string('status', 20)->default('active');
            $table->dateTime('last_login_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `users` ADD CONSTRAINT `chk_users_status` CHECK (`status` IN ('active', 'inactive'))");
        }

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email', 190)->primary();
            $table->string('token');
            $table->dateTime('created_at', 3)->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) use ($ulid) {
            $table->string('id')->primary();
            $ulid($table, 'user_id', 26, true)->index();
            // Session tenant/membership FKs are deferred to T06 lifecycle work;
            // tenant/membership context is attached after login (A10).
            $ulid($table, 'tenant_id', 26, true)->index();
            $ulid($table, 'membership_id', 26, true)->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->dateTime('authenticated_at', 3)->nullable();
            $table->dateTime('absolute_expires_at', 3)->nullable();
            $table->integer('last_activity')->index();
        });

        Schema::table('sessions', function (Blueprint $table) {
            $table->foreign('user_id', 'fk_sessions_user')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
