<?php

namespace Tests\Integration\Foundation;

use App\Models\TenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Base class for MySQL integration tests.
 *
 * The application is only allowed to boot when the default connection is MySQL
 * and the database is exactly `almira_test`. This prevents RefreshDatabase from
 * ever wiping the development (`almira`) database.
 */
abstract class MySqlTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // T05 schema/constraint tests are trusted system fixtures spanning
        // tenants; use the explicit no-tenant bypass.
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

        $connection = (string) $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'mysql' || $database !== 'almira_test') {
            throw new RuntimeException(sprintf(
                'Refusing to run MySQL integration tests against %s/%s. Use phpunit.mysql.xml (almira_test).',
                $connection,
                $database,
            ));
        }

        return $app;
    }
}
