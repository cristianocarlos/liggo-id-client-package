<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Liggo\IdClient\AccessTokenVerifier;
use Liggo\IdClient\LiggoId;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LiggoSession;
use Liggo\IdClient\LoginStep;

/**
 * Base das telas do login: decide para onde ir depois de cada passo e trata as recusas da API.
 */
abstract class LoginStepController
{
    public function __construct(
        protected LiggoIdClient $client,
        protected LiggoSession $session,
        protected AccessTokenVerifier $verifier,
    ) {}

    /**
     * Destino pelo status do passo: entra (authenticated) ou guarda o passo e abre a tela dele. Se o token do passo
     * authenticated não passa na conferência, os tokens recebidos são encerrados na API e a pessoa volta ao login com o
     * aviso.
     */
    protected function next(LoginStep $step): RedirectResponse
    {
        if ($step->isAuthenticated()) {
            $accessToken = (string) ($step->tokens['access_token'] ?? '');

            try {
                $token = $this->verifier->verify($accessToken);
            } catch (LiggoIdException $exception) {
                $this->client->logout($accessToken, (string) ($step->tokens['refresh_token'] ?? ''));

                return $this->restart($exception->getMessage());
            }

            $this->session->signIn($step, $token);

            return redirect()->route(LiggoId::homeRoute());
        }

        $route = match ($step->status) {
            LoginStep::TWO_FACTOR_REQUIRED => 'liggo-id.two-factor',
            LoginStep::EMAIL_VERIFICATION_REQUIRED => 'liggo-id.two-factor.email',
            LoginStep::TWO_FACTOR_SETUP_REQUIRED => 'liggo-id.two-factor.setup',
            LoginStep::ACCOUNT_SELECTION_REQUIRED => 'liggo-id.account.choose',
            default => null,
        };

        if ($route === null) {
            $this->session->forgetPendingStep();

            return back()->withErrors(['email' => 'O Liggo ID respondeu de um jeito inesperado. Tente de novo.']);
        }

        $this->session->storePendingStep($step);

        return redirect()->route($route);
    }

    /**
     * Recusa da API: erro no campo do formulário, ou, com o challenge vencido, volta ao login com o aviso.
     */
    protected function refused(LiggoIdException $exception, string $field): RedirectResponse
    {
        if ($exception->error === 'invalid_challenge') {
            return $this->restart($exception->getMessage());
        }

        return back()->withErrors([$field => $exception->getMessage()]);
    }

    /**
     * Passo pendente, se for um dos esperados pela tela.
     */
    protected function pendingStep(string ...$statuses): ?LoginStep
    {
        $step = $this->session->pendingStep();

        return $step !== null && in_array($step->status, $statuses, true) && $step->challengeToken !== null ? $step : null;
    }

    /**
     * Esquece o passo pendente e volta ao login (com aviso, se houver).
     */
    protected function restart(?string $error = null): RedirectResponse
    {
        $this->session->forgetPendingStep();

        if ($error !== null) {
            Inertia::flash('error', $error);
        }

        return redirect()->route('liggo-id.login');
    }
}
