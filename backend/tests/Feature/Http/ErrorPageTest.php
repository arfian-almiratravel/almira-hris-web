<?php

namespace Tests\Feature\Http;

use Illuminate\Support\Facades\Route;
use RuntimeException;

class ErrorPageTest extends HttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/__http/throw-500', function (): void {
            throw new RuntimeException('SQLSTATE[HY000] super-secret-pii /srv/app/internal.php');
        });

        Route::middleware('web')->get('/__http/error/{status}', function (int $status): void {
            abort($status);
        });
    }

    /**
     * @return array<int, string>
     */
    private function expectedTitles(): array
    {
        return [
            403 => 'Akses ditolak',
            404 => 'Halaman tidak ditemukan',
            409 => 'Data telah berubah',
            422 => 'Permintaan tidak valid',
        ];
    }

    public function test_html_error_pages_render_for_each_standard_status(): void
    {
        foreach ($this->expectedTitles() as $status => $title) {
            $response = $this->get('/__http/error/'.$status);

            $response->assertStatus($status);
            $response->assertSee('data-error-page="'.$status.'"', false);
            $response->assertSee($title);
            $response->assertDontSee('SQLSTATE');
            $response->assertDontSee('vendor/');
        }
    }

    public function test_server_error_hides_exception_details(): void
    {
        $response = $this->get('/__http/throw-500');

        $response->assertStatus(500);
        $response->assertSee('data-error-page="500"', false);
        $response->assertSee('Terjadi kesalahan');
        $response->assertDontSee('SQLSTATE');
        $response->assertDontSee('super-secret-pii');
        $response->assertDontSee('RuntimeException');
        $response->assertDontSee('/srv/app/internal.php');
    }

    public function test_json_is_returned_only_for_json_requests_with_a_safe_message(): void
    {
        $response = $this->getJson('/__http/error/403');

        $response->assertStatus(403);
        $this->assertStringContainsString('application/json', (string) $response->headers->get('content-type'));
        $response->assertJsonPath('message', 'Anda tidak memiliki izin untuk membuka halaman ini.');

        $error = $this->getJson('/__http/throw-500');

        $error->assertStatus(500);
        $error->assertJsonPath('message', 'Terjadi kesalahan pada server. Silakan coba lagi nanti.');
        $this->assertStringNotContainsString('SQLSTATE', (string) $error->getContent());
        $this->assertStringNotContainsString('super-secret-pii', (string) $error->getContent());
    }
}
