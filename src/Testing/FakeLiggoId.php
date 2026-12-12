<?php

namespace Liggo\IdClient\Testing;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Liggo\IdClient\LiggoSession;

/**
 * API do Liggo ID de mentira para os testes dos produtos: par RSA de teste, JWKS, access tokens assinados e Http::fake.
 * A API fica em http://apid.test, com o emissor http://apid.test e o produto 1 (o phpunit.xml do produto põe esses
 * valores nas variáveis LIGGO_ID_*). Os escopos dos tokens vêm de fakeLiggoIdScopes(), que o produto sobrescreve.
 */
trait FakeLiggoId
{
    /** Par RSA gerado uma vez por processo (gerar é lento). */
    private static ?string $fakeLiggoIdPrivateKey = null;

    /**
     * Escopos dos tokens de teste. O produto sobrescreve com os escopos das telas dele.
     *
     * @return list<string>
     */
    protected function fakeLiggoIdScopes(): array
    {
        return [];
    }

    private static function fakeLiggoIdPrivateKey(): string
    {
        if (self::$fakeLiggoIdPrivateKey === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $pem);
            self::$fakeLiggoIdPrivateKey = $pem;
        }

        return self::$fakeLiggoIdPrivateKey;
    }

    /**
     * JWKS com a chave pública de teste (kid test-key), no formato da API.
     *
     * @return array{keys: list<array<string, string>>}
     */
    protected function jwks(): array
    {
        $details = openssl_pkey_get_details(openssl_pkey_get_private(self::fakeLiggoIdPrivateKey()));

        return ['keys' => [[
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => 'test-key',
            'n' => JWT::urlsafeB64Encode($details['rsa']['n']),
            'e' => JWT::urlsafeB64Encode($details['rsa']['e']),
        ]]];
    }

    /**
     * Access token assinado com a chave de teste. As claims dadas substituem as padrão.
     *
     * @param  array<string, mixed>  $claims
     * @param  array<string, string>  $headers  Cabeçalho do JWT (padrão typ at+jwt).
     */
    protected function accessToken(array $claims = [], array $headers = ['typ' => 'at+jwt'], string $kid = 'test-key'): string
    {
        $now = time();

        $payload = [
            'iss' => 'http://apid.test',
            'aud' => 'product:1',
            'sub' => (string) Str::uuid(),
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + 900,
            'jti' => (string) Str::uuid(),
            'scope' => implode(' ', $this->fakeLiggoIdScopes()),
            'name' => 'Carlos Mendes',
            'email' => 'carlos.mendes@horizonte.com.br',
            'account_id' => 1,
            'product_id' => 1,
            'role_id' => 1,
            'role_name' => 'Administrador',
            ...$claims,
        ];

        return JWT::encode($payload, self::fakeLiggoIdPrivateKey(), 'RS256', $kid, $headers);
    }

    /**
     * Http::fake com o JWKS em http://apid.test/.well-known/jwks.json mais as respostas dadas.
     *
     * @param  array<string, mixed>  $responses
     */
    protected function fakeApi(array $responses = []): void
    {
        Http::fake([
            'http://apid.test/.well-known/jwks.json' => Http::response($this->jwks()),
            ...$responses,
        ]);
    }

    /**
     * Sessão de quem já entrou, no formato do LiggoSession, para usar com withSession.
     *
     * @param  array<string, mixed>  $claims
     * @return array<string, mixed>
     */
    protected function loggedInSession(array $claims = [], int $expiresIn = 900): array
    {
        $expiresAt = time() + $expiresIn;

        return [LiggoSession::LOGIN_KEY => [
            'access_token' => $this->accessToken(['exp' => $expiresAt, ...$claims]),
            'refresh_token' => 'rt-atual',
            'expires_at' => $expiresAt,
            'account' => ['id' => $claims['account_id'] ?? 1, 'name' => 'Horizonte Telecom'],
        ]];
    }

    /**
     * Corpo da resposta authenticated da API, com access token assinado.
     *
     * @param  array<string, mixed>  $claims
     * @return array<string, mixed>
     */
    protected function authenticatedBody(array $claims = []): array
    {
        return [
            'status' => 'authenticated',
            'token_type' => 'Bearer',
            'access_token' => $this->accessToken($claims),
            'expires_in' => 900,
            'refresh_token' => 'rt',
            'refresh_token_expires_in' => 2592000,
            'scope' => $claims['scope'] ?? implode(' ', $this->fakeLiggoIdScopes()),
            'user' => ['id' => $claims['sub'] ?? (string) Str::uuid(), 'name' => 'Carlos Mendes', 'email' => 'carlos.mendes@horizonte.com.br'],
            'account' => ['id' => $claims['account_id'] ?? 1, 'name' => 'Horizonte Telecom'],
            'product' => ['id' => 1, 'name' => (string) config('app.name')],
            'role' => ['id' => 1, 'name' => $claims['role_name'] ?? 'Administrador'],
        ];
    }

    /**
     * Corpo do 422 de validação da API, no padrão do Laravel.
     *
     * @param  array<string, list<string>>  $errors
     * @return array{message: string, errors: array<string, list<string>>}
     */
    protected function validationErrorBody(array $errors): array
    {
        return ['message' => (string) (array_values($errors)[0][0] ?? 'Os dados enviados são inválidos.'), 'errors' => $errors];
    }

    /**
     * Corpo do 422 da API para link de nova senha usado, cancelado ou vencido.
     *
     * @return array{error: string, message: string}
     */
    protected function invalidPasswordTokenBody(): array
    {
        return ['error' => 'invalid_token', 'message' => 'Este link não vale mais: já foi usado, foi cancelado ou expirou.'];
    }

    /**
     * Corpo do 422 da API quando o produto não tem a página de nova senha cadastrada.
     *
     * @return array{error: string, message: string}
     */
    protected function passwordResetUnavailableBody(): array
    {
        return ['error' => 'password_reset_unavailable', 'message' => 'Este produto não tem a página de nova senha cadastrada no Liggo ID.'];
    }

    /**
     * Corpo do 422 da API para convite usado, cancelado, vencido ou de quem já não está convidado.
     *
     * @return array{error: string, message: string}
     */
    protected function invalidInvitationTokenBody(): array
    {
        return ['error' => 'invalid_invitation_token', 'message' => 'Este convite não vale mais: já foi usado, foi cancelado ou expirou. Peça um novo convite a quem administra a conta.'];
    }

    /**
     * Http::fake com as rotas /v1/auth/invitation/* respondendo como num aceite que dá certo, de quem ainda não tem senha.
     * As respostas dadas substituem as padrão (mesmo endereço).
     *
     * @param  array<string, mixed>  $responses
     */
    protected function fakeInvitationApi(array $responses = []): void
    {
        $this->fakeApi([
            ...$responses,
            'http://apid.test/v1/auth/invitation/token' => $responses['http://apid.test/v1/auth/invitation/token']
                ?? Http::response(['first_name' => 'Pedro', 'email' => 'pedro.alves@horizonte.com.br', 'account_name' => 'Grupo Horizonte', 'needs_password' => true]),
            'http://apid.test/v1/auth/invitation/accept' => $responses['http://apid.test/v1/auth/invitation/accept']
                ?? Http::response(null, 204),
        ]);
    }

    /**
     * Http::fake com as rotas /v1/auth/password/* respondendo como numa redefinição que dá certo.
     * As respostas dadas substituem as padrão (mesmo endereço).
     *
     * @param  array<string, mixed>  $responses
     */
    protected function fakePasswordResetApi(array $responses = []): void
    {
        $this->fakeApi([
            ...$responses,
            'http://apid.test/v1/auth/password/forgot' => $responses['http://apid.test/v1/auth/password/forgot']
                ?? Http::response(['message' => 'Se o e-mail tiver acesso, enviamos o link.'], 202),
            'http://apid.test/v1/auth/password/token' => $responses['http://apid.test/v1/auth/password/token']
                ?? Http::response(['first_name' => 'Carlos', 'email' => 'carlos.mendes@horizonte.com.br']),
            'http://apid.test/v1/auth/password/reset' => $responses['http://apid.test/v1/auth/password/reset']
                ?? Http::response(null, 204),
        ]);
    }
}
