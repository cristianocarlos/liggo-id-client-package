<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Liggo\IdClient\Http\Requests\Auth\ChooseAccountRequest;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LoginStep;

/**
 * Escolha da conta, quando a pessoa usa o produto em mais de uma.
 */
class ChooseAccountController extends LoginStepController
{
    public function create(): Response|RedirectResponse
    {
        $step = $this->pendingStep(LoginStep::ACCOUNT_SELECTION_REQUIRED);

        if ($step === null || $step->accounts === null) {
            return $this->restart();
        }

        return Inertia::render('liggo-id/auth/ChooseAccount', [
            'accounts' => array_map(fn (array $account): array => [
                'id' => (int) $account['id'],
                'name' => (string) $account['name'],
                'role' => ['id' => (int) $account['role']['id'], 'name' => (string) $account['role']['name']],
            ], $step->accounts),
        ]);
    }

    public function store(ChooseAccountRequest $request): RedirectResponse
    {
        $step = $this->pendingStep(LoginStep::ACCOUNT_SELECTION_REQUIRED);

        if ($step === null) {
            return $this->restart();
        }

        try {
            return $this->next($this->client->chooseAccount((string) $step->challengeToken, $request->integer('account_id'), (string) $request->ip()));
        } catch (LiggoIdException $exception) {
            return $this->refused($exception, 'account_id');
        }
    }
}
