<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Duplicate-export race guard (T15 contract §0/§2.5, AC-T15-4).
 *
 * `active_key` is a deterministic hash of tenant + requester + report type +
 * filters hash. It is set while an export is queued/running and cleared when the
 * export succeeds or fails, so the unique index allows at most one *active*
 * export per actor/report/filters. Multiple NULL values are permitted by both
 * MySQL and SQLite, so finished exports never block new ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_exports', function (Blueprint $table): void {
            $table->char('active_key', 64)->nullable()->after('filters_hash');
            $table->unique('active_key', 'uq_report_exports_active_key');
        });
    }

    public function down(): void
    {
        Schema::table('report_exports', function (Blueprint $table): void {
            $table->dropUnique('uq_report_exports_active_key');
            $table->dropColumn('active_key');
        });
    }
};
