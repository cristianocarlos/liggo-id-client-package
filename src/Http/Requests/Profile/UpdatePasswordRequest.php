<?php

namespace Liggo\IdClient\Http\Requests\Profile;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Meu perfil: troca da senha. Só confere que os campos vieram; a senha atual, a regra da nova senha e a confirmação
 * são conferidas pela API do Liggo ID.
 */
class UpdatePasswordRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string'],
            'password_confirmation' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Informe a senha atual.',
            'password.required' => 'Crie a nova senha.',
            'password_confirmation.required' => 'Repita a nova senha.',
        ];
    }
}
