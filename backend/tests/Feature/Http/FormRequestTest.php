<?php

namespace Tests\Feature\Http;

use Illuminate\Support\Facades\Route;
use Tests\Feature\Http\Support\ExampleFormRequest;
use Tests\Feature\Http\Support\ForbiddenFormRequest;

class FormRequestTest extends HttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->post('/__http/form', function (ExampleFormRequest $request) {
            return response('ok');
        });

        Route::middleware('web')->post('/__http/form-forbidden', function (ForbiddenFormRequest $request) {
            return response('unreachable');
        });
    }

    public function test_valid_form_submission_is_accepted(): void
    {
        $this->post('/__http/form', [
            'name' => 'Ayu',
            'email' => 'ayu@example.invalid',
        ])->assertOk()->assertSee('ok');
    }

    public function test_invalid_web_form_redirects_with_errors_and_old_input_instead_of_422(): void
    {
        $response = $this->post('/__http/form', [
            'name' => 'NamaTerlaluPanjang',
            'email' => 'not-an-email',
        ]);

        // Web forms must not render the 422 HTML page; the user is sent back.
        $response->assertStatus(302);
        $response->assertSessionHasErrors(['name', 'email']);
        $response->assertSessionHasInput('name', 'NamaTerlaluPanjang');
        $response->assertSessionHasInput('email', 'not-an-email');
    }

    public function test_missing_fields_redirect_with_field_errors(): void
    {
        $response = $this->post('/__http/form', []);

        $response->assertStatus(302);
        $response->assertSessionHasErrors([
            'name' => 'Nama wajib diisi.',
            'email' => 'Email wajib diisi.',
        ]);
    }

    public function test_authorization_failure_returns_403_not_a_redirect(): void
    {
        $response = $this->post('/__http/form-forbidden', [
            'name' => 'Ayu',
        ]);

        $response->assertForbidden();
        $response->assertSee('Akses ditolak');
        $response->assertDontSee('unreachable');
    }
}
