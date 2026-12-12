<?php

namespace Liggo\IdClient\Http\Requests\Profile;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Meu perfil: pedido de troca do e-mail, com a senha atual. Se o endereço está livre e é diferente do atual quem
 * confere é a API do Liggo ID.
 */
class StoreEmailChangeRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'current_password' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Informe um e-mail válido.',
            'email.email' => 'Informe um e-mail válido.',
            'current_password.required' => 'Informe a senha atual.',
        ];
    }

    /**
     * O novo e-mail, sem espaços e em minúsculas.
     */
    public function newEmail(): string
    {
        return $this->string('email')->trim()->lower()->toString();
    }
}
