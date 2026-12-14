<?php

namespace Tests\Feature\Http;

use App\Http\Requests\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class ListQueryTest extends HttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/__http/list', function (Request $request) {
            return response()->json(ListQuery::parse($request, ['name', 'created_at'], 'name'));
        });
    }

    public function test_defaults_are_sort_name_ascending_and_per_page_25(): void
    {
        $response = $this->get('/__http/list');

        $response->assertOk()->assertJson([
            'sort' => 'name',
            'direction' => 'asc',
            'per_page' => 25,
        ]);
    }

    public function test_allowlisted_sort_direction_and_per_page_are_accepted(): void
    {
        $response = $this->get('/__http/list?sort=created_at&direction=desc&per_page=100');

        $response->assertOk()->assertJson([
            'sort' => 'created_at',
            'direction' => 'desc',
            'per_page' => 100,
        ]);
    }

    public function test_unknown_sort_is_rejected_with_422(): void
    {
        $this->get('/__http/list?sort=password')
            ->assertStatus(422)
            ->assertSee('data-error-page="422"', false);
    }

    public function test_invalid_direction_is_rejected_with_422(): void
    {
        $this->get('/__http/list?direction=sideways')
            ->assertStatus(422)
            ->assertSee('data-error-page="422"', false);
    }

    public function test_array_sort_input_is_rejected_with_422(): void
    {
        $this->get('/__http/list?sort[]=name')
            ->assertStatus(422);
    }

    public function test_per_page_above_the_maximum_is_rejected_with_422(): void
    {
        $this->get('/__http/list?per_page=101')->assertStatus(422);
    }

    public function test_non_integer_or_zero_per_page_is_rejected_with_422(): void
    {
        $this->get('/__http/list?per_page=abc')->assertStatus(422);
        $this->get('/__http/list?per_page=0')->assertStatus(422);
    }

    public function test_invalid_list_query_returns_a_safe_json_error_for_json_requests(): void
    {
        $response = $this->getJson('/__http/list?sort=password');

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Parameter permintaan tidak valid. Periksa filter dan coba lagi.');
        $this->assertStringNotContainsString('password', (string) $response->getContent());
    }

    public function test_default_sort_must_be_one_of_the_allowed_sort_keys(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        // A typo in the controller default is a programming error and must not
        // silently fall back to a non-allowlisted column.
        ListQuery::parse(Request::create('/__http/list'), ['name', 'created_at'], 'nmae');
    }
}
