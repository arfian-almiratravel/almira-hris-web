<?php

namespace Tests\Integration\Audit;

use App\Models\TenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use RuntimeException;
use Tests\TestCase;

/**
 * MySQL base for T10 transaction/lock integration tests.
 *
 * Guards on `mysql` + `almira_test` so it can never touch the development
 * `almira` database. Uses DatabaseMigrations (not RefreshDatabase) so
 * transaction commit/rollback is real rather than a wrapping savepoint.
 */
abstract class AuditMySqlTestCase extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        TenantContext::clear();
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
                'Refusing to run T10 MySQL integration tests against %s/%s. Use almira_test only.',
                $connection,
                $database,
            ));
        }

        return $app;
    }
}
