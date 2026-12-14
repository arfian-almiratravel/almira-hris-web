<?php

namespace App\Providers;

use App\Domain\Approval\SubjectHandlerRegistry;
use App\Domain\Attendance\AttendanceCorrectionHandler;
use App\Domain\Leave\LeaveApprovalHandler;
use App\Models\ReportExport;
use App\Notifications\NotificationOutboxHandlers;
use App\Services\Files\FileOwnerRegistry;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // T13 registers its attendance-correction approval subject here so T12
        // can present/handle instances without importing the T13 domain.
        SubjectHandlerRegistry::register(new AttendanceCorrectionHandler);

        // T14 registers the leave request subject handler for the same reason.
        SubjectHandlerRegistry::register(new LeaveApprovalHandler);

        // T15: report export files are private rows owned by a report export.
        FileOwnerRegistry::register('report_export', ReportExport::class);

        // T15: outbox consumers dispatch the export job and create in-app
        // notifications only after the domain transaction commits.
        NotificationOutboxHandlers::register();
    }
}
