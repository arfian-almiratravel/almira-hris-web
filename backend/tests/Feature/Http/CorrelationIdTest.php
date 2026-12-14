<?php

namespace Tests\Feature\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;

class CorrelationIdTest extends HttpTestCase
{
    private const ULID_PATTERN = '/^[0-9A-HJKMNP-TV-Z]{26}$/';

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/__http/correlation-attribute', function (Request $request) {
            return response()->json([
                'correlation_id' => $request->attributes->get('correlation_id'),
            ]);
        });

        Route::middleware('web')->get('/__http/correlation-500', function (): void {
            throw new RuntimeException('correlation-test-failure');
        });
    }

    public function test_every_request_receives_a_generated_correlation_id_on_stateless_routes(): void
    {
        $response = $this->get('/health');

        $response->assertOk();
        $correlation = $response->headers->get('X-Correlation-Id');

        $this->assertIsString($correlation);
        $this->assertMatchesRegularExpression(self::ULID_PATTERN, $correlation);
    }

    public function test_request_attribute_matches_the_response_correlation_header(): void
    {
        $response = $this->get('/__http/correlation-attribute');

        $response->assertOk();
        $correlation = $response->headers->get('X-Correlation-Id');

        $this->assertIsString($correlation);
        $response->assertJsonPath('correlation_id', $correlation);
    }

    public function test_trusted_inbound_correlation_header_is_reused(): void
    {
        $response = $this->withHeader('X-Correlation-Id', 'corr-test-abc123')
            ->get('/health');

        $response->assertOk();
        $response->assertHeader('X-Correlation-Id', 'corr-test-abc123');
    }

    public function test_untrusted_inbound_correlation_header_is_ignored(): void
    {
        $response = $this->withHeader('X-Correlation-Id', 'short')
            ->get('/health');

        $correlation = $response->headers->get('X-Correlation-Id');

        $this->assertIsString($correlation);
        $this->assertNotSame('short', $correlation);
        $this->assertMatchesRegularExpression(self::ULID_PATTERN, $correlation);
    }

    public function test_generated_correlation_ids_are_unique_per_request(): void
    {
        $first = $this->get('/health')->headers->get('X-Correlation-Id');
        $second = $this->get('/health')->headers->get('X-Correlation-Id');

        $this->assertIsString($first);
        $this->assertIsString($second);
        $this->assertNotSame($first, $second);
    }

    public function test_error_pages_expose_the_same_correlation_id_as_the_response_header(): void
    {
        $response = $this->get('/__http/correlation-500');

        $response->assertStatus(500);
        $correlation = $response->headers->get('X-Correlation-Id');

        $this->assertIsString($correlation);
        $this->assertMatchesRegularExpression(self::ULID_PATTERN, $correlation);
        $response->assertSee($correlation);
    }

    public function test_trusted_inbound_correlation_is_preserved_on_error_pages_and_json(): void
    {
        $html = $this->withHeader('X-Correlation-Id', 'inbound-corr-0001')
            ->get('/__http/correlation-500');

        $html->assertStatus(500);
        $html->assertHeader('X-Correlation-Id', 'inbound-corr-0001');
        $html->assertSee('inbound-corr-0001');

        $json = $this->withHeader('X-Correlation-Id', 'inbound-corr-0002')
            ->getJson('/__http/correlation-500');

        $json->assertStatus(500);
        $json->assertHeader('X-Correlation-Id', 'inbound-corr-0002');
        $json->assertJsonPath('correlation', 'inbound-corr-0002');
    }
}
