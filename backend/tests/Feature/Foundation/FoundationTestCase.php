<?php

namespace Tests\Feature\Foundation;

use App\Models\TenantContext;
use Illuminate\Foundation\Application;
use Tests\TestCase;

/**
 * Feature/model tests run on an isolated SQLite :memory: database so the
 * development MySQL schema is never touched. MySQL constraints are proven in
 * tests/Integration/Foundation instead.
 *
 * These T05/T06-era tests are system-level fixtures and deliberately run with
 * the explicit no-tenant bypass. T07 Authorization tests clear it again in
 * their own setUp so policy/tenant fail-closed behaviour is still proven.
 */
abstract class FoundationTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TenantContext::withoutTenantScope();
    }

    protected function tearDown(): void
    {
        TenantContext::clear();

        parent::tearDown();
    }

    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('database.connections.sqlite.foreign_key_constraints', true);

        return $app;
    }
}
