<?php

namespace Liggo\IdClient;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;

/**
 * Login no Liggo ID guardado na sessão: o passo pendente (2FA, configuração do 2FA ou escolha da conta)
 * e, depois de entrar, os tokens, o vencimento do access token e a conta.
 */
class LiggoSession
{
    public const PENDING_KEY = 'liggo.pending';

    public const LOGIN_KEY = 'liggo.login';

    public function __construct(private Session $session) {}

    /**
     * Passo do login à espera da pessoa, se houver.
     */
    public function pendingStep(): ?LoginStep
    {
        $step = $this->session->get(self::PENDING_KEY);

        return is_array($step) ? LoginStep::fromResponse($step) : null;
    }

    /**
     * Guarda o passo seguinte do login e troca o id da sessão (apagando a anterior): quem plantou o próprio cookie de
     * sessão no navegador da pessoa não fica com o passo que ela alcançou com a senha ou o código (ADR 0035 do Sendo).
     */
    public function storePendingStep(LoginStep $step): void
    {
        $this->session->regenerate(true);
        $this->session->put(self::PENDING_KEY, array_filter([
            'status' => $step->status,
            'challenge_token' => $step->challengeToken,
            'two_factor_setup' => $step->twoFactorSetup,
            'accounts' => $step->accounts,
        ], fn (mixed $value): bool => $value !== null));
    }

    public function forgetPendingStep(): void
    {
        $this->session->forget(self::PENDING_KEY);
    }

    /**
     * Entra: regenera a sessão (contra fixação) e guarda os tokens do passo authenticated.
     */
    public function signIn(LoginStep $authenticated, VerifiedToken $token): void
    {
        $this->session->forget(self::PENDING_KEY);
        $this->session->regenerate(true);
        $this->storeTokens($authenticated, $token);
    }

    /**
     * Troca os tokens depois de um refresh.
     */
    public function replaceTokens(LoginStep $refreshed, VerifiedToken $token): void
    {
        $this->storeTokens($refreshed, $token);
    }

    /**
     * Tokens, vencimento e conta do login, como ficam na sessão (para passar a renovação a outra requisição).
     *
     * @return array<string, mixed>|null
     */
    public function login(): ?array
    {
        $login = $this->session->get(self::LOGIN_KEY);

        return is_array($login) ? $login : null;
    }

    /**
     * Põe na sessão um login renovado por outra requisição, no formato de login().
     *
     * @param  array<string, mixed>  $login
     */
    public function restoreLogin(array $login): void
    {
        $this->session->put(self::LOGIN_KEY, $login);
    }

    public function accessToken(): ?string
    {
        return $this->session->get(self::LOGIN_KEY.'.access_token');
    }

    public function refreshToken(): ?string
    {
        return $this->session->get(self::LOGIN_KEY.'.refresh_token');
    }

    public function expiresAt(): ?CarbonImmutable
    {
        $timestamp = $this->session->get(self::LOGIN_KEY.'.expires_at');

        return $timestamp === null ? null : CarbonImmutable::createFromTimestamp((int) $timestamp);
    }

    /**
     * Conta em que a pessoa entrou.
     *
     * @return array{id: int, name: string}|null
     */
    public function account(): ?array
    {
        return $this->session->get(self::LOGIN_KEY.'.account');
    }

    /**
     * Sai: apaga tudo da sessão e troca o id e o token CSRF.
     */
    public function signOut(): void
    {
        $this->session->invalidate();
        $this->session->regenerateToken();
    }

    private function storeTokens(LoginStep $step, VerifiedToken $token): void
    {
        $account = $step->tokens['account'] ?? null;

        $this->session->put(self::LOGIN_KEY, [
            'access_token' => (string) $step->tokens['access_token'],
            'refresh_token' => (string) $step->tokens['refresh_token'],
            'expires_at' => $token->expiresAt->getTimestamp(),
            'account' => [
                'id' => $token->accountId,
                'name' => is_array($account) ? (string) ($account['name'] ?? '') : '',
            ],
        ]);
    }
}
