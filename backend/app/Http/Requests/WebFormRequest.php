<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Base Form Request for server-rendered web forms.
 *
 * Web form validation must not return an HTML 422 page: the browser is sent
 * back (302) to the form with per-field errors and the submitted old input so
 * the user can correct the form. The dedicated 422 error page is reserved for
 * invalid GET list/filter query parameters (see {@see ListQuery}).
 *
 * Authorization failures are always a 403, never a redirect or a silent no-op.
 * Controllers must still declare the Form Request and the Policy; this class
 * only fixes the response contract.
 */
abstract class WebFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Redirect back with errors + old input for web forms; keep the framework
     * JSON contract for callers that explicitly expect JSON.
     */
    protected function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);

            return;
        }

        throw (new ValidationException($validator))
            ->errorBag($this->errorBag)
            ->redirectTo($this->getRedirectUrl());
    }

    protected function failedAuthorization(): void
    {
        throw new AccessDeniedHttpException('Akses ditolak.');
    }
}
