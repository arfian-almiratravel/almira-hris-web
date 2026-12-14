<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\TenantSelectionController;
use App\Http\Controllers\Web\ApprovalController;
use App\Http\Controllers\Web\AttendanceController;
use App\Http\Controllers\Web\ComponentCatalogController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\EmployeeController;
use App\Http\Controllers\Web\LeaveController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\OrganizationController;
use App\Http\Controllers\Web\ReportController;
use App\Models\ReportExport;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (config('local_auth.enabled', false) && app()->environment(['local', 'testing'])) {
        return redirect()->route('app.dashboard');
    }

    return view('welcome');
});

/*
 * Development aid only. The component catalog is part of T09 and is available
 * only in local/testing. The welcome page checks Route::has() before linking.
 */
if (app()->environment(['local', 'testing'])) {
    Route::get('/design-system', [ComponentCatalogController::class, 'index'])
        ->name('design-system.index');
}

/*
 * Authentication (A10). Guest-only routes never expose tenant/domain data;
 * logout and tenant selection require an authenticated session.
 */
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'show'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'show'])
        ->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

Route::middleware(['auth', 'session.absolute'])->group(function () {
    // Multi-tenant users choose an active membership before tenant-scoped
    // middleware is applied (AC-P01-6).
    Route::get('/login/tenant', [TenantSelectionController::class, 'show'])
        ->name('login.tenant');
    Route::post('/login/tenant', [TenantSelectionController::class, 'store'])
        ->name('login.tenant.store');

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});

/*
 * Authenticated web application shell. Domain routes (employees, approvals,
 * attendance, leave, reports) are registered by their own feature tasks; T08
 * only establishes the protected landing page and the shared middleware stack.
 */
Route::middleware(['auth', 'membership.active', 'session.absolute', 'tenant.context'])
    ->prefix('app')
    ->name('app.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    });

/*
 * T11 Employee & Organization production routes (contract §1).
 *
 * Same trusted middleware stack as the app shell: auth + active membership +
 * absolute session + tenant context. Static segments are registered before
 * wildcards so `/employees/create` never resolves as `{employee}` and
 * `/organization/structure` wins over `{master}`. ULID route parameters are
 * tenant-scoped by the model global scope; cross-tenant IDs return 404.
 */
Route::middleware(['auth', 'membership.active', 'session.absolute', 'tenant.context'])
    ->group(function () {
        Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('/employees/create', [EmployeeController::class, 'create'])->name('employees.create');
        Route::get('/employees/create/{step}', [EmployeeController::class, 'createStep'])
            ->whereNumber('step')
            ->name('employees.create.step');
        Route::post('/employees/create/{step}', [EmployeeController::class, 'storeStep'])
            ->whereNumber('step')
            ->name('employees.create.step.store');
        Route::delete('/employees/create', [EmployeeController::class, 'cancel'])->name('employees.create.cancel');
        Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');

        Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
        Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
        Route::patch('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::post('/employees/{employee}/archive', [EmployeeController::class, 'archive'])->name('employees.archive');
        Route::post('/employees/{employee}/assignments', [EmployeeController::class, 'storeAssignment'])->name('employees.assignments.store');
        Route::post('/employees/{employee}/invitations', [EmployeeController::class, 'storeInvitation'])->name('employees.invitations.store');
        Route::post('/employees/{employee}/invitations/{invitation}/revoke', [EmployeeController::class, 'revokeInvitation'])
            ->name('employees.invitations.revoke');

        Route::get('/organization', [OrganizationController::class, 'index'])->name('organization.index');
        Route::get('/organization/structure', [OrganizationController::class, 'structure'])->name('organization.structure');
        Route::get('/organization/statuses', [OrganizationController::class, 'statuses'])->name('organization.statuses');

        $masters = ['org-units', 'job-positions', 'job-levels', 'grades'];
        $ulid = '[0-9A-Za-z]{26}';

        Route::get('/organization/{master}', [OrganizationController::class, 'masterIndex'])
            ->whereIn('master', $masters)
            ->name('organization.masters.index');
        Route::get('/organization/{master}/create', [OrganizationController::class, 'masterCreate'])
            ->whereIn('master', $masters)
            ->name('organization.masters.create');
        Route::post('/organization/{master}', [OrganizationController::class, 'masterStore'])
            ->whereIn('master', $masters)
            ->name('organization.masters.store');
        Route::get('/organization/{master}/{record}/edit', [OrganizationController::class, 'masterEdit'])
            ->whereIn('master', $masters)
            ->where('record', $ulid)
            ->name('organization.masters.edit');
        Route::patch('/organization/{master}/{record}', [OrganizationController::class, 'masterUpdate'])
            ->whereIn('master', $masters)
            ->where('record', $ulid)
            ->name('organization.masters.update');
        Route::post('/organization/{master}/{record}/archive', [OrganizationController::class, 'masterArchive'])
            ->whereIn('master', $masters)
            ->where('record', $ulid)
            ->name('organization.masters.archive');
    });

/*
 * T12 Approval production routes (contract §1).
 *
 * Same trusted middleware stack as the other domain screens. The list is
 * restricted to assigned approvers/delegates by the controller/policy; the
 * detail is also readable by the requester. `{approvalInstance}` is ULID and
 * tenant-scoped by the model global scope, so a cross-tenant id is a 404.
 */
Route::middleware(['auth', 'membership.active', 'session.absolute', 'tenant.context'])
    ->group(function () {
        $ulid = '[0-9A-Za-z]{26}';

        Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::get('/approvals/{approvalInstance}', [ApprovalController::class, 'show'])
            ->where('approvalInstance', $ulid)
            ->name('approvals.show');
        Route::post('/approvals/{approvalInstance}/approve', [ApprovalController::class, 'approve'])
            ->where('approvalInstance', $ulid)
            ->name('approvals.approve');
        Route::post('/approvals/{approvalInstance}/reject', [ApprovalController::class, 'reject'])
            ->where('approvalInstance', $ulid)
            ->name('approvals.reject');
        Route::post('/approvals/{approvalInstance}/cancel', [ApprovalController::class, 'cancel'])
            ->where('approvalInstance', $ulid)
            ->name('approvals.cancel');
    });

/*
 * T13 Attendance production routes (contract §1).
 *
 * Same trusted middleware stack as the other domain screens. Static segments
 * are registered before the `{correction}` wildcard; ULID route parameters are
 * tenant-scoped by the model global scope, so cross-tenant ids return 404.
 */
Route::middleware(['auth', 'membership.active', 'session.absolute', 'tenant.context'])
    ->group(function () {
        $ulid = '[0-9A-Za-z]{26}';

        Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::get('/attendance/clock', [AttendanceController::class, 'clockShow'])->name('attendance.clock.show');
        Route::post('/attendance/clock', [AttendanceController::class, 'clockStore'])->name('attendance.clock.store');
        Route::get('/attendance/schedule', [AttendanceController::class, 'schedule'])->name('attendance.schedule');
        Route::get('/attendance/shifts', [AttendanceController::class, 'shifts'])->name('attendance.shifts');

        Route::get('/attendance/corrections/create', [AttendanceController::class, 'correctionCreate'])
            ->name('attendance.corrections.create');
        Route::post('/attendance/corrections', [AttendanceController::class, 'correctionStore'])
            ->name('attendance.corrections.store');
        Route::get('/attendance/corrections/{correction}', [AttendanceController::class, 'correctionShow'])
            ->where('correction', $ulid)
            ->name('attendance.corrections.show');
        Route::get('/attendance/corrections/{correction}/edit', [AttendanceController::class, 'correctionEdit'])
            ->where('correction', $ulid)
            ->name('attendance.corrections.edit');
        Route::patch('/attendance/corrections/{correction}', [AttendanceController::class, 'correctionUpdate'])
            ->where('correction', $ulid)
            ->name('attendance.corrections.update');
        Route::post('/attendance/corrections/{correction}/submit', [AttendanceController::class, 'correctionSubmit'])
            ->where('correction', $ulid)
            ->name('attendance.corrections.submit');

        Route::get('/attendance/period-locks', [AttendanceController::class, 'periodLocks'])
            ->name('attendance.period-locks.index');
        Route::post('/attendance/period-locks', [AttendanceController::class, 'periodLockStore'])
            ->name('attendance.period-locks.store');
        Route::post('/attendance/period-locks/{periodLock}/unlock', [AttendanceController::class, 'periodLockUnlock'])
            ->where('periodLock', $ulid)
            ->name('attendance.period-locks.unlock');
    });

/*
 * T14 Leave production routes (contract §1).
 *
 * Same trusted middleware stack as the other domain screens. The static
 * `/time-off/create` segment is registered before `{leaveRequest}`; ULID
 * parameters are tenant-scoped by the model global scope so a cross-tenant id
 * is a 404. Attachments are downloaded through an authorized controller action
 * that re-checks the scan status and policy at download time.
 */
Route::middleware(['auth', 'membership.active', 'session.absolute', 'tenant.context'])
    ->group(function () {
        $ulid = '[0-9A-Za-z]{26}';

        Route::get('/time-off', [LeaveController::class, 'index'])->name('leave.index');
        Route::get('/time-off/create', [LeaveController::class, 'create'])->name('leave.create');
        Route::post('/time-off', [LeaveController::class, 'store'])->name('leave.store');
        Route::get('/time-off/{leaveRequest}', [LeaveController::class, 'show'])
            ->where('leaveRequest', $ulid)
            ->name('leave.show');
        Route::get('/time-off/{leaveRequest}/edit', [LeaveController::class, 'edit'])
            ->where('leaveRequest', $ulid)
            ->name('leave.edit');
        Route::patch('/time-off/{leaveRequest}', [LeaveController::class, 'update'])
            ->where('leaveRequest', $ulid)
            ->name('leave.update');
        Route::post('/time-off/{leaveRequest}/submit', [LeaveController::class, 'submit'])
            ->where('leaveRequest', $ulid)
            ->name('leave.submit');
        Route::post('/time-off/{leaveRequest}/cancel', [LeaveController::class, 'cancel'])
            ->where('leaveRequest', $ulid)
            ->name('leave.cancel');
        Route::get('/time-off/{leaveRequest}/attachments/{attachment}', [LeaveController::class, 'downloadAttachment'])
            ->where('leaveRequest', $ulid)
            ->name('leave.attachments.download');
    });

/*
 * T15 Reports & Notifications production routes (contract §1).
 *
 * Same trusted middleware stack. Static segments (`attendance`, `leave`,
 * `jobs`, `exports`, `read-all`) are registered before wildcards, and ULID/UUID
 * parameters are tenant-scoped by the model global scope; cross-tenant ids
 * return 404. Downloads recheck permission/expiry/scan in the controller.
 */
Route::middleware(['auth', 'membership.active', 'session.absolute', 'tenant.context'])
    ->group(function () {
        $ulid = '[0-9A-Za-z]{26}';
        $uuid = '[0-9a-fA-F-]{36}';

        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/attendance', [ReportController::class, 'attendance'])->name('reports.attendance');
        Route::get('/reports/leave', [ReportController::class, 'leave'])->name('reports.leave');
        Route::get('/reports/jobs', [ReportController::class, 'jobs'])->name('reports.jobs');
        Route::post('/reports/jobs/{job}/retry', [ReportController::class, 'retryJob'])
            ->where('job', $ulid)
            ->name('reports.jobs.retry');
        Route::get('/reports/exports/{export}', [ReportController::class, 'showExport'])
            ->where('export', $ulid)
            ->name('reports.exports.show');
        Route::get('/reports/exports/{export}/download', [ReportController::class, 'downloadExport'])
            ->where('export', $ulid)
            ->name('reports.exports.download');
        Route::post('/reports/{report}/exports', [ReportController::class, 'requestExport'])
            ->whereIn('report', ReportExport::TYPES)
            ->name('reports.exports.store');

        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])
            ->where('notification', $uuid)
            ->name('notifications.read');
        Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])
            ->where('notification', $uuid)
            ->name('notifications.open');
    });

/*
 * All UI is served by the production routes above.
 */
