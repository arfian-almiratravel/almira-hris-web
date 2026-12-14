<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * T11 contract §2.3: assignment history renders the master names captured
     * when the assignment was created, so a later master rename does not rewrite
     * history. Columns stay nullable for legacy rows; presenters fall back to the
     * live names when a snapshot is empty.
     */
    public function up(): void
    {
        Schema::table('employment_assignments', function (Blueprint $table): void {
            $table->string('org_unit_name', 150)->nullable()->after('manager_employee_id');
            $table->string('job_position_name', 150)->nullable()->after('org_unit_name');
            $table->string('job_level_name', 100)->nullable()->after('job_position_name');
            $table->string('grade_name', 100)->nullable()->after('job_level_name');
            $table->string('manager_name', 150)->nullable()->after('grade_name');
        });
    }

    public function down(): void
    {
        Schema::table('employment_assignments', function (Blueprint $table): void {
            $table->dropColumn([
                'org_unit_name',
                'job_position_name',
                'job_level_name',
                'grade_name',
                'manager_name',
            ]);
        });
    }
};
