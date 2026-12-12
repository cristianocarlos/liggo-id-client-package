<?php

namespace Liggo\IdClient\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Só confere que os campos vieram. A regra da senha e a confirmação são da API do Liggo ID,
 * e os erros dela voltam para os campos.
 */
class ResetPasswordRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string'],
            'password_confirmation' => ['required', 'string'],
        ];
    }
}
