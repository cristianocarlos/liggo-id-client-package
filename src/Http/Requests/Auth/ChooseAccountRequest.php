<?php

namespace Liggo\IdClient\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Liggo\IdClient\LiggoSession;

class ChooseAccountRequest extends FormRequest
{
    /**
     * A conta tem que estar entre as oferecidas no passo pendente.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $accountIds = array_map(
            fn (array $account): int => (int) $account['id'],
            app(LiggoSession::class)->pendingStep()?->accounts ?? [],
        );

        return [
            'account_id' => ['required', 'integer', Rule::in($accountIds)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_id.in' => 'Escolha uma das contas da lista.',
        ];
    }
}
