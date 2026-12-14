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

        Schema::create('invitations', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id', 26);
            $ulid($table, 'tenant_id', 26);
            $ulid($table, 'membership_id', 26);
            $table->string('email', 190);
            $ulid($table, 'token_hash', 64);
            $table->string('status', 20)->default('invited');
            $table->dateTime('expires_at', 3);
            $table->dateTime('accepted_at', 3)->nullable();
            $ulid($table, 'invited_by_membership_id', 26, true);
            // Generated column enforces "one invited invitation per tenant/email"
            // at DB level. Non-invited rows are NULL, so history is unrestricted.
            $table->string('invited_email', 190)
                ->nullable()
                ->storedAs("case when status = 'invited' then email else null end");
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique('token_hash');
            $table->unique(['tenant_id', 'invited_email'], 'invitations_tenant_id_invited_email_unique');
            $table->index(['tenant_id', 'email', 'status']);

            $table->foreign('tenant_id', 'fk_invitations_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'membership_id'], 'fk_invitations_membership')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'invited_by_membership_id'], 'fk_invitations_invited_by')
                ->references(['tenant_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `invitations` ADD CONSTRAINT `chk_invitations_status` CHECK (`status` IN ('invited', 'accepted', 'revoked', 'expired'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
