<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_returns_ok_json(): void
    {
        $response = $this->get('/health');

        $response->assertOk();
        $response->assertExactJson(['status' => 'ok']);
        $response->assertHeader('Content-Type', 'application/json');
    }

    public function test_health_endpoint_is_stateless_and_sets_no_cookies(): void
    {
        $response = $this->get('/health');

        $response->assertOk();
        $response->assertCookieMissing(config('session.cookie'));
        $response->assertCookieMissing('XSRF-TOKEN');
    }

    public function test_health_endpoint_does_not_expose_environment_details(): void
    {
        $response = $this->get('/health');

        $response->assertOk();
        $response->assertDontSee('APP_ENV', false);
        $response->assertDontSee('APP_KEY', false);
        $response->assertDontSee('DB_PASSWORD', false);
    }
}
