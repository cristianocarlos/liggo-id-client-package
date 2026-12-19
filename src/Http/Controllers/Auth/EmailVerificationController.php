<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Liggo\IdClient\Http\Requests\Auth\TwoFactorRequest;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LoginStep;

/**
 * Primeiro cadastro do 2FA: antes do QR code, o código de 6 dígitos que o Liggo ID mandou ao e-mail da pessoa
 * (ADR 0007 da API). Quem só tem a senha não consegue ligar o 2FA com outro aplicativo.
 */
class EmailVerificationController extends LoginStepController
{
    public function create(): Response|RedirectResponse
    {
        if ($this->pendingStep(LoginStep::EMAIL_VERIFICATION_REQUIRED) === null) {
            return $this->restart();
        }

        return Inertia::render('liggo-id/auth/EmailVerification');
    }

    public function store(TwoFactorRequest $request): RedirectResponse
    {
        $step = $this->pendingStep(LoginStep::EMAIL_VERIFICATION_REQUIRED);

        if ($step === null) {
            return $this->restart();
        }

        try {
            return $this->next($this->client->emailVerification((string) $step->challengeToken, $request->string('code')->toString(), (string) $request->ip()));
        } catch (LiggoIdException $exception) {
            return $this->refused($exception, 'code');
        }
    }

    public function resend(Request $request): RedirectResponse
    {
        $step = $this->pendingStep(LoginStep::EMAIL_VERIFICATION_REQUIRED);

        if ($step === null) {
            return $this->restart();
        }

        try {
            $next = $this->next($this->client->resendEmailCode((string) $step->challengeToken, (string) $request->ip()));
        } catch (LiggoIdException $exception) {
            return $this->refused($exception, 'code');
        }

        Inertia::flash('info', 'Enviamos outro código para o seu e-mail.');

        return $next;
    }
}
