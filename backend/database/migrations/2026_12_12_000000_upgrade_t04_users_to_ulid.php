<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Forward-only upgrade for the T04 bigint identity schema.
     *
     * Fresh databases already create the ULID schema in
     * 0001_01_01_000000_create_users_table, so this migration no-ops there.
     * A T04 database has zero user rows by definition (no auth existed), so
     * users/sessions are rebuilt from scratch. If any user row is found the
     * migration refuses to convert instead of corrupting data.
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver !== 'mysql') {
            $type = strtolower((string) Schema::getColumnType('users', 'id'));

            if (in_array($type, ['bigint', 'integer', 'int'], true)) {
                throw new RuntimeException(
                    'Cannot upgrade the T04 users.id column to ULID on '.$driver.'. '
                    .'Reset the non-production database with `php artisan migrate:fresh --seed`.',
                );
            }

            return;
        }

        $column = DB::selectOne(
            'SELECT DATA_TYPE AS data_type, CHARACTER_MAXIMUM_LENGTH AS char_length
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['users', 'id'],
        );

        if ($column === null) {
            return;
        }

        if (strtolower((string) $column->data_type) === 'char' && (int) $column->char_length === 26) {
            return;
        }

        $userCount = DB::table('users')->count();

        if ($userCount > 0) {
            throw new RuntimeException(sprintf(
                'Cannot upgrade users.id from %s to ULID CHAR(26): %d existing user row(s) found. '
                .'T04 had no authentication data, so this non-production database must be reset with '
                .'`php artisan migrate:fresh --seed`; in-place conversion is refused to avoid corruption.',
                $column->data_type,
                $userCount,
            ));
        }

        // T04 sessions are ephemeral (no login flow existed). Drop them before
        // rebuilding users so no FK/index blocks the primary-key change.
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->char('id', 26)->charset('ascii')->collation('ascii_bin');
            $table->string('name', 150);
            $table->string('email', 190)->unique();
            $table->string('password', 255);
            $table->string('status', 20)->default('active');
            $table->dateTime('last_login_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
        });

        DB::statement("ALTER TABLE `users` ADD CONSTRAINT `chk_users_status` CHECK (`status` IN ('active', 'inactive'))");

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->char('user_id', 26)->charset('ascii')->collation('ascii_bin')->nullable()->index();
            // T06 owns session tenant/membership FKs and lifecycle rules.
            $table->char('tenant_id', 26)->charset('ascii')->collation('ascii_bin')->nullable()->index();
            $table->char('membership_id', 26)->charset('ascii')->collation('ascii_bin')->nullable()->index();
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

        // Password reset broker table is empty without users; align its types
        // with the new base schema. If it somehow has rows, leave it untouched.
        if (Schema::hasTable('password_reset_tokens') && DB::table('password_reset_tokens')->count() === 0) {
            Schema::dropIfExists('password_reset_tokens');

            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->string('email', 190)->primary();
                $table->string('token');
                $table->dateTime('created_at', 3)->nullable();
            });
        }
    }

    /**
     * Irreversible by design: ULID is the new baseline. On rollback of the T05
     * batch this is a no-op; re-running `migrate` detects the ULID schema and
     * no-ops again.
     */
    public function down(): void
    {
        //
    }
};
