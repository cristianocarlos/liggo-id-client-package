<?php

namespace Liggo\IdClient\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Aceite do convite. A senha só vem de quem ainda não tem login; se ela é exigida, a regra e a confirmação são da API
 * do Liggo ID, e os erros dela voltam para os campos.
 */
class AcceptInvitationRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => ['nullable', 'string'],
            'password_confirmation' => ['nullable', 'string'],
        ];
    }

    public function password(): ?string
    {
        return $this->filled('password') ? $this->string('password')->toString() : null;
    }

    public function passwordConfirmation(): ?string
    {
        return $this->filled('password_confirmation') ? $this->string('password_confirmation')->toString() : null;
    }
}
