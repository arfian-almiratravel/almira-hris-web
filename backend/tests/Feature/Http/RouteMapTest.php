<?php

namespace Tests\Feature\Http;

use Illuminate\Support\Facades\Route;

class RouteMapTest extends HttpTestCase
{
    public function test_app_dashboard_route_is_registered_with_the_protected_stack(): void
    {
        $route = Route::getRoutes()->getByName('app.dashboard');

        $this->assertNotNull($route);
        $this->assertSame('app', $route->uri());

        $middleware = $route->gatherMiddleware();

        foreach (['web', 'auth', 'membership.active', 'session.absolute', 'tenant.context'] as $expected) {
            $this->assertContains($expected, $middleware, "app.dashboard is missing [{$expected}] middleware.");
        }
    }

    public function test_guest_is_redirected_from_the_dashboard_route_to_login(): void
    {
        $this->assertGuest();

        $this->get('/app')->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_baseline_public_routes_are_preserved(): void
    {
        $this->assertTrue(Route::has('login'));
        $this->assertTrue(Route::has('login.store'));
        $this->assertTrue(Route::has('logout'));
        $this->assertTrue(Route::has('design-system.index'));
        $this->assertTrue(Route::has('health'));

        $this->get('/')->assertOk();
        $this->get('/health')->assertOk()->assertJson(['status' => 'ok']);
    }

    public function test_t11_employee_and_organization_routes_use_the_protected_stack(): void
    {
        $expected = [
            'employees.index',
            'employees.create',
            'employees.create.step',
            'employees.create.step.store',
            'employees.store',
            'employees.show',
            'employees.edit',
            'employees.update',
            'employees.archive',
            'employees.assignments.store',
            'employees.invitations.store',
            'employees.invitations.revoke',
            'organization.index',
            'organization.structure',
            'organization.statuses',
            'organization.masters.index',
            'organization.masters.create',
            'organization.masters.store',
            'organization.masters.edit',
            'organization.masters.update',
            'organization.masters.archive',
        ];

        foreach ($expected as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Missing T11 route [{$name}].");

            $middleware = $route->gatherMiddleware();

            foreach (['web', 'auth', 'membership.active', 'session.absolute', 'tenant.context'] as $expectedMiddleware) {
                $this->assertContains(
                    $expectedMiddleware,
                    $middleware,
                    "{$name} is missing [{$expectedMiddleware}] middleware.",
                );
            }
        }
    }

    public function test_t12_approval_routes_use_the_protected_stack(): void
    {
        $expected = [
            'approvals.index',
            'approvals.show',
            'approvals.approve',
            'approvals.reject',
            'approvals.cancel',
        ];

        foreach ($expected as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Missing T12 route [{$name}].");

            $middleware = $route->gatherMiddleware();

            foreach (['web', 'auth', 'membership.active', 'session.absolute', 'tenant.context'] as $expectedMiddleware) {
                $this->assertContains(
                    $expectedMiddleware,
                    $middleware,
                    "{$name} is missing [{$expectedMiddleware}] middleware.",
                );
            }
        }
    }

    public function test_t13_attendance_routes_use_the_protected_stack(): void
    {
        $expected = [
            'attendance.index',
            'attendance.clock.show',
            'attendance.clock.store',
            'attendance.schedule',
            'attendance.shifts',
            'attendance.corrections.create',
            'attendance.corrections.store',
            'attendance.corrections.show',
            'attendance.corrections.edit',
            'attendance.corrections.update',
            'attendance.corrections.submit',
            'attendance.period-locks.index',
            'attendance.period-locks.store',
            'attendance.period-locks.unlock',
        ];

        foreach ($expected as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Missing T13 route [{$name}].");

            $middleware = $route->gatherMiddleware();

            foreach (['web', 'auth', 'membership.active', 'session.absolute', 'tenant.context'] as $expectedMiddleware) {
                $this->assertContains(
                    $expectedMiddleware,
                    $middleware,
                    "{$name} is missing [{$expectedMiddleware}] middleware.",
                );
            }
        }
    }

    public function test_t15_report_and_notification_routes_use_the_protected_stack(): void
    {
        $expected = [
            'reports.index',
            'reports.attendance',
            'reports.leave',
            'reports.exports.store',
            'reports.exports.show',
            'reports.exports.download',
            'reports.jobs',
            'reports.jobs.retry',
            'notifications.index',
            'notifications.read',
            'notifications.read-all',
            'notifications.open',
        ];

        foreach ($expected as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Missing T15 route [{$name}].");

            $middleware = $route->gatherMiddleware();

            foreach (['web', 'auth', 'membership.active', 'session.absolute', 'tenant.context'] as $expectedMiddleware) {
                $this->assertContains(
                    $expectedMiddleware,
                    $middleware,
                    "{$name} is missing [{$expectedMiddleware}] middleware.",
                );
            }
        }
    }

    public function test_unimplemented_domain_production_routes_are_absent(): void
    {
        // T11–T15 production routes are expected. Payroll/report builder and
        // other deferred domains must stay absent until their own tasks land.
        $forbiddenPrefixes = [
            'payroll',
            'report-builder',
            'assets',
            'reimbursements',
        ];

        $productionRoutes = collect(Route::getRoutes()->getRoutes());

        foreach ($productionRoutes as $route) {
            $uri = $route->uri();

            foreach ($forbiddenPrefixes as $prefix) {
                $this->assertFalse(
                    $uri === $prefix || str_starts_with($uri, $prefix.'/'),
                    "Unimplemented domain route [{$uri}] must not be registered yet.",
                );
            }
        }
    }

    public function test_design_system_catalogue_is_not_available_in_production(): void
    {
        $original = $this->app['env'];

        try {
            $this->app['env'] = 'production';

            $this->get(route('design-system.index'))->assertNotFound();
        } finally {
            $this->app['env'] = $original;
        }
    }
}
