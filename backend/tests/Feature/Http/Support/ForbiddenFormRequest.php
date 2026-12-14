<?php

namespace Tests\Feature\Http\Support;

use App\Http\Requests\WebFormRequest;

class ForbiddenFormRequest extends WebFormRequest
{
    public function authorize(): bool
    {
        return false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
        ];
    }
}
