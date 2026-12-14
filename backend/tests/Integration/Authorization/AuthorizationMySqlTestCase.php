<?php

namespace Tests\Integration\Authorization;

use App\Models\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * MySQL integration base for T07. The application refuses to boot unless the
 * connection is MySQL and the database is exactly `almira_test`; the dev
 * database `almira` is never touched.
 */
abstract class AuthorizationMySqlTestCase extends TestCase
{
    use RefreshDatabase;

    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $connection = (string) $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'mysql' || $database !== 'almira_test') {
            throw new RuntimeException(sprintf(
                'Refusing to run MySQL authorization tests against %s/%s. Use phpunit.mysql.xml (almira_test).',
                $connection,
                $database,
            ));
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        TenantContext::clear();
        $this->seed(PermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();

        parent::tearDown();
    }
}
