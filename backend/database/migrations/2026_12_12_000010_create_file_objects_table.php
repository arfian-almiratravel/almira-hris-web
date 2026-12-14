<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Private file metadata (A07/A08, AC-X07, AC-P07-4).
 *
 * The bytes live on a private disk; `storage_key` is never exposed to clients.
 * `scan_status` gates downloads: only `clean` files are ever served.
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

        Schema::create('file_objects', function (Blueprint $table) use ($ulid) {
            $ulid($table, 'id');
            $ulid($table, 'tenant_id');
            $table->string('owner_type', 50);
            $ulid($table, 'owner_id');
            $table->string('storage_disk', 30)->default('local');
            $table->string('storage_key', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum_sha256', 64)->nullable();
            $table->string('scan_status', 20)->default('pending');
            $table->string('visibility', 20)->default('private');
            $table->dateTime('expires_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);

            $table->primary('id');
            $table->unique(['tenant_id', 'id']);
            $table->unique('storage_key');
            $table->index(['tenant_id', 'owner_type', 'owner_id']);
            $table->index(['tenant_id', 'scan_status', 'expires_at']);

            $table->foreign('tenant_id', 'fk_file_objects_tenant')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
        });

        if ($mysql) {
            DB::statement("ALTER TABLE `file_objects` ADD CONSTRAINT `chk_file_objects_scan` CHECK (`scan_status` IN ('pending', 'clean', 'rejected'))");
            DB::statement("ALTER TABLE `file_objects` ADD CONSTRAINT `chk_file_objects_visibility` CHECK (`visibility` IN ('private'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('file_objects');
    }
};
