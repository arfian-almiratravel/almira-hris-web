<?php

namespace App\Http\Requests\Organization;

use App\Policies\OrganizationPolicy;
use Illuminate\Foundation\Http\FormRequest;

class MasterArchiveRequest extends FormRequest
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
        return [
            'archive_reason' => ['required', 'string', 'max:200'],
            'archive_confirm' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'archive_reason.required' => 'Alasan arsip wajib diisi.',
            'archive_reason.max' => 'Alasan arsip maksimal 200 karakter.',
            'archive_confirm.accepted' => 'Konfirmasi arsip wajib dicentang.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'archive_confirm' => $this->boolean('archive_confirm'),
        ]);
    }
}
