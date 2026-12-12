<?php

namespace Liggo\IdClient;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Chamadas à API do Liggo ID. Os passos do login, o refresh, a redefinição de senha e a confirmação do e-mail vão com
 * as credenciais do produto (Basic) e o IP da pessoa (user_ip); me e logout, com o access token (Bearer); authorize e
 * o Meu perfil, com o Bearer e as credenciais do produto no corpo.
 * Recusas da API e falhas de conexão viram LiggoIdException (com os erros por campo, se a API validou).
 */
class LiggoIdClient
{
    private const TIMEOUT_SECONDS = 10;

    /**
     * Primeiro passo: e-mail e senha.
     */
    public function login(string $email, string $password, string $userIp): LoginStep
    {
        return $this->step('v1/auth/login', [
            'email' => $email,
            'password' => $password,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * Código do 2FA (também confirma a configuração do 2FA).
     */
    public function twoFactor(string $challengeToken, string $code, string $userIp): LoginStep
    {
        return $this->step('v1/auth/two-factor', [
            'challenge_token' => $challengeToken,
            'code' => $code,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * Escolha da conta, quando a pessoa tem acesso ao produto em mais de uma.
     */
    public function chooseAccount(string $challengeToken, int $accountId, string $userIp): LoginStep
    {
        return $this->step('v1/auth/account', [
            'challenge_token' => $challengeToken,
            'account_id' => $accountId,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * Troca o refresh token por tokens novos.
     */
    public function refresh(string $refreshToken, string $userIp): LoginStep
    {
        return $this->step('v1/auth/refresh', [
            'refresh_token' => $refreshToken,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * Pede o e-mail com o link para criar uma nova senha. A API responde igual exista ou não o e-mail.
     */
    public function forgotPassword(string $email, string $userIp): void
    {
        $this->asProduct('v1/auth/password/forgot', [
            'email' => $email,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * Confere o link de nova senha. Lança LiggoIdException (invalid_token) se não vale mais.
     *
     * @return array{email: string}
     */
    public function checkPasswordResetToken(string $token): array
    {
        $response = $this->asProduct('v1/auth/password/token', ['token' => $token]);

        return [
            'email' => (string) $response->json('email', ''),
        ];
    }

    /**
     * Grava a nova senha pelo link. Lança LiggoIdException com invalid_token ou com os erros da senha.
     */
    public function resetPassword(string $token, string $password, string $passwordConfirmation, string $userIp): void
    {
        $this->asProduct('v1/auth/password/reset', [
            'token' => $token,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * Confere o convite do link do e-mail. Lança LiggoIdException (invalid_invitation_token ou account_suspended) se
     * não vale.
     *
     * @return array{first_name: string, email: string, account_name: string, needs_password: bool}
     */
    public function checkInvitationToken(string $token, string $userIp): array
    {
        $response = $this->asProduct('v1/auth/invitation/token', ['token' => $token, 'user_ip' => $userIp]);

        return [
            'first_name' => (string) $response->json('first_name', ''),
            'email' => (string) $response->json('email', ''),
            'account_name' => (string) $response->json('account_name', ''),
            'needs_password' => (bool) $response->json('needs_password', false),
        ];
    }

    /**
     * Aceita o convite, criando a senha de quem ainda não tem (sem senha, só aceita). Lança LiggoIdException com o erro
     * do convite ou com os erros da senha.
     */
    public function acceptInvitation(string $token, ?string $password, ?string $passwordConfirmation, string $userIp): void
    {
        $this->asProduct('v1/auth/invitation/accept', array_filter([
            'token' => $token,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
            'user_ip' => $userIp,
        ], fn (?string $value): bool => $value !== null));
    }

    /**
     * Confere na hora se o token ainda tem todos os escopos pedidos. Lança LiggoIdException se recusar.
     *
     * @param  list<string>  $scopes
     */
    public function authorize(string $accessToken, array $scopes): void
    {
        $this->send(fn (): Response => $this->http()
            ->withToken($accessToken)
            ->post('v1/auth/authorize', [
                'client_id' => config('liggo-id.client_id'),
                'client_secret' => config('liggo-id.client_secret'),
                'scopes' => $scopes,
                'match' => 'all',
            ]));
    }

    /**
     * A pessoa do token: nome, e-mail, 2FA e a troca de e-mail pendente (Meu perfil).
     *
     * @return array{name: string, email: string, mfa_enabled: bool, pending_email: array{email: string, expires_at: string}|null}
     */
    public function me(string $accessToken): array
    {
        $response = $this->send(fn (): Response => $this->http()->withToken($accessToken)->get('v1/auth/me'));
        $pending = $response->json('pending_email');

        return [
            'name' => (string) $response->json('user.name', ''),
            'email' => (string) $response->json('user.email', ''),
            'mfa_enabled' => (bool) $response->json('user.mfa_enabled', false),
            'pending_email' => is_array($pending) ? [
                'email' => (string) ($pending['email'] ?? ''),
                'expires_at' => (string) ($pending['expires_at'] ?? ''),
            ] : null,
        ];
    }

    /**
     * Troca o nome da pessoa.
     */
    public function updateProfile(string $accessToken, string $name, string $userIp): void
    {
        $this->asPerson('put', 'v1/auth/profile', $accessToken, ['name' => $name, 'user_ip' => $userIp]);
    }

    /**
     * Troca a senha. A API gira o refresh token do login atual com a senha nova e devolve o par novo.
     */
    public function changePassword(string $accessToken, string $refreshToken, string $currentPassword, string $password, string $passwordConfirmation, string $userIp): LoginStep
    {
        return LoginStep::fromResponse((array) $this->asPerson('put', 'v1/auth/profile/password', $accessToken, [
            'current_password' => $currentPassword,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
            'refresh_token' => $refreshToken,
            'user_ip' => $userIp,
        ])->json());
    }

    /**
     * Pede a troca do e-mail: o Liggo ID manda o link de confirmação para o novo endereço.
     */
    public function requestEmailChange(string $accessToken, string $email, string $currentPassword, string $userIp): void
    {
        $this->asPerson('post', 'v1/auth/profile/email', $accessToken, [
            'email' => $email,
            'current_password' => $currentPassword,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * Manda de novo o link da troca pendente. Devolve o novo endereço.
     */
    public function resendEmailChange(string $accessToken, string $userIp): string
    {
        $response = $this->asPerson('post', 'v1/auth/profile/email/resend', $accessToken, ['user_ip' => $userIp]);

        return (string) $response->json('pending_email.email', '');
    }

    /**
     * Cancela a troca de e-mail pendente.
     */
    public function cancelEmailChange(string $accessToken, string $userIp): void
    {
        $this->asPerson('delete', 'v1/auth/profile/email', $accessToken, ['user_ip' => $userIp]);
    }

    /**
     * Confere o link de confirmação do e-mail. Lança LiggoIdException (invalid_email_change_token) se não vale mais.
     *
     * @return array{name: string, current_email: string, new_email: string}
     */
    public function checkEmailChangeToken(string $token, string $userIp): array
    {
        $response = $this->asProduct('v1/auth/email/token', ['token' => $token, 'user_ip' => $userIp]);

        return [
            'name' => (string) $response->json('name', ''),
            'current_email' => (string) $response->json('current_email', ''),
            'new_email' => (string) $response->json('new_email', ''),
        ];
    }

    /**
     * Confirma o novo e-mail pelo link. Devolve o e-mail que passou a valer.
     */
    public function confirmEmailChange(string $token, string $userIp): string
    {
        return (string) $this->asProduct('v1/auth/email/confirm', ['token' => $token, 'user_ip' => $userIp])->json('email', '');
    }

    /**
     * Encerra o login no Liggo ID. Falhas são ignoradas: a sessão local sai de qualquer jeito.
     */
    public function logout(string $accessToken, string $refreshToken): void
    {
        try {
            $this->http()
                ->withToken($accessToken)
                ->post('v1/auth/logout', ['refresh_token' => $refreshToken]);
        } catch (ConnectionException) {
            // Sem resposta da API: nada a fazer.
        }
    }

    /**
     * Chaves públicas que assinam o access token.
     *
     * @return array<string, mixed>
     */
    public function jwks(): array
    {
        return $this->send(fn (): Response => $this->http()->get('.well-known/jwks.json'))->json() ?? [];
    }

    /**
     * Um passo do login, com as credenciais do produto.
     *
     * @param  array<string, mixed>  $payload
     */
    private function step(string $path, array $payload): LoginStep
    {
        return LoginStep::fromResponse((array) $this->asProduct($path, $payload)->json());
    }

    /**
     * POST com as credenciais do produto (Basic).
     *
     * @param  array<string, mixed>  $payload
     */
    private function asProduct(string $path, array $payload): Response
    {
        return $this->send(fn (): Response => $this->http()
            ->withBasicAuth((string) config('liggo-id.client_id'), (string) config('liggo-id.client_secret'))
            ->post($path, $payload));
    }

    /**
     * Chamada em nome da pessoa: Bearer dela e as credenciais do produto no corpo (o Authorization já leva o Bearer).
     *
     * @param  'put'|'post'|'delete'  $method
     * @param  array<string, mixed>  $payload
     */
    private function asPerson(string $method, string $path, string $accessToken, array $payload): Response
    {
        return $this->send(fn (): Response => $this->http()
            ->withToken($accessToken)
            ->send(strtoupper($method), $path, ['json' => [
                'client_id' => config('liggo-id.client_id'),
                'client_secret' => config('liggo-id.client_secret'),
                ...$payload,
            ]]));
    }

    /**
     * Faz a chamada e transforma recusa ou falha de conexão em LiggoIdException.
     *
     * @param  callable(): Response  $call
     */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw LiggoIdException::unreachable();
        }

        if ($response->failed()) {
            throw new LiggoIdException(
                (string) $response->json('message', 'O Liggo ID recusou o pedido.'),
                (string) $response->json('error', 'unexpected_response'),
                $response->status(),
                array_values((array) $response->json('missing_scopes', [])),
                $this->validationErrors($response),
            );
        }

        return $response;
    }

    /**
     * Erros de validação da API (padrão do Laravel: errors com a lista de mensagens de cada campo).
     *
     * @return array<string, list<string>>
     */
    private function validationErrors(Response $response): array
    {
        $errors = $response->json('errors');

        if (! is_array($errors)) {
            return [];
        }

        $fields = [];

        foreach ($errors as $field => $messages) {
            $fields[(string) $field] = array_values(array_map('strval', (array) $messages));
        }

        return $fields;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl((string) config('liggo-id.api_url'))
            ->acceptJson()
            ->asJson()
            ->timeout(self::TIMEOUT_SECONDS);
    }
}
