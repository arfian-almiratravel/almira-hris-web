<?php

namespace App\Http\Requests\Organization;

use App\Domain\Employee\MasterRules;
use App\Policies\OrganizationPolicy;
use Illuminate\Foundation\Http\FormRequest;

class MasterUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(OrganizationPolicy::class)->manage($user);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return MasterRules::rules((string) $this->route('master'), (string) $this->route('record'));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return MasterRules::messages();
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');
        $name = $this->input('name');
        $parent = $this->input('parent_id');

        $this->merge([
            'code' => is_string($code) ? strtoupper(trim($code)) : $code,
            'name' => is_string($name) ? trim($name) : $name,
            'parent_id' => $parent === '' ? null : $parent,
        ]);
    }
}
