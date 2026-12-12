<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Liggo\IdClient\Http\Requests\Auth\TwoFactorRequest;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LoginStep;

/**
 * Código do aplicativo autenticador, para quem já tem o 2FA configurado.
 */
class TwoFactorController extends LoginStepController
{
    public function create(): Response|RedirectResponse
    {
        if ($this->pendingStep(LoginStep::TWO_FACTOR_REQUIRED) === null) {
            return $this->restart();
        }

        return Inertia::render('liggo-id/auth/TwoFactor');
    }

    public function store(TwoFactorRequest $request): RedirectResponse
    {
        $step = $this->pendingStep(LoginStep::TWO_FACTOR_REQUIRED);

        if ($step === null) {
            return $this->restart();
        }

        try {
            return $this->next($this->client->twoFactor((string) $step->challengeToken, $request->string('code')->toString(), (string) $request->ip()));
        } catch (LiggoIdException $exception) {
            return $this->refused($exception, 'code');
        }
    }
}
