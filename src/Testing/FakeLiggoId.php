<?php

namespace Liggo\IdClient\Testing;

use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Liggo\IdClient\LiggoSession;

/**
 * API do Liggo ID de mentira para os testes dos produtos: par RSA de teste, JWKS, access tokens assinados e Http::fake.
 * A API fica em http://id-api.liggo-pro.test, com o emissor http://id-api.liggo-pro.test e o produto 1 (o phpunit.xml do produto põe esses
 * valores nas variáveis LIGGO_ID_*). Os escopos dos tokens vêm de fakeLiggoIdScopes(), que o produto sobrescreve.
 */
trait FakeLiggoId
{
    /**
     * Chaves de integração aceitas pelo /v1/integration/verify de mentira (fakeIntegrationKey), por "client_id:segredo".
     *
     * @var array<string, array{id: int, name: string}>
     */
    private array $fakeIntegrationKeys = [];

    /**
     * Chamadas recebidas pelo POST /v1/usage-report de mentira (fakeUsageReport), na ordem em que chegaram.
     *
     * @var list<array{date: string, accounts: list<array{account_id: int, quantity: int|float}>}>
     */
    private array $fakeUsageReportCalls = [];

    /**
     * Como o /v1/usage-report de mentira responde: contas recusadas e status de falha (null = responde normalmente).
     * null antes do primeiro fakeUsageReport.
     *
     * @var array{rejected: list<int>, failure: int|null}|null
     */
    private ?array $fakeUsageReportState = null;

    /**
     * Pacote ativo de cada conta no GET /v1/package de mentira (fakePackage), por account_id: null = sem pacote ativo.
     * Conta fora da lista também vem sem pacote.
     *
     * @var array<int, array{quota: int, price: string, on_demand_price: string}|null>
     */
    private array $fakePackages = [];

    /** Status de falha do GET /v1/package de mentira (null = responde normalmente). */
    private ?int $fakePackageFailure = null;

    /** O GET /v1/package de mentira já está no Http::fake. */
    private bool $fakePackageRegistered = false;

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
            'iss' => 'http://id-api.liggo-pro.test',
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
     * Http::fake com o JWKS em http://id-api.liggo-pro.test/.well-known/jwks.json mais as respostas dadas.
     *
     * @param  array<string, mixed>  $responses
     */
    protected function fakeApi(array $responses = []): void
    {
        Http::fake([
            'http://id-api.liggo-pro.test/.well-known/jwks.json' => Http::response($this->jwks()),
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
     * Uma chave de integração da conta que o /v1/integration/verify de mentira aceita: devolve o client_id e o segredo
     * (no formato do Liggo ID). Outras chaves recebem 401 invalid_integration_key. Pode ser chamado mais de uma vez,
     * para chaves de contas diferentes.
     *
     * @return array{client_id: string, client_secret: string}
     */
    protected function fakeIntegrationKey(int $accountId = 1, string $accountName = 'Horizonte Telecom'): array
    {
        $key = [
            'client_id' => 'lgc_'.bin2hex(random_bytes(16)),
            'client_secret' => 'lgcs_'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='),
        ];
        $this->fakeIntegrationKeys[$key['client_id'].':'.$key['client_secret']] = ['id' => $accountId, 'name' => $accountName];

        Http::fake(['http://id-api.liggo-pro.test/v1/integration/verify' => function (Request $request) {
            $account = $this->fakeIntegrationKeys[$request['account_client_id'].':'.$request['account_client_secret']] ?? null;

            return $account === null
                ? Http::response(['message' => 'Chave de integração inválida ou revogada, de outro produto, ou de uma conta que não contrata o produto.', 'error' => 'invalid_integration_key'], 401)
                : Http::response(['account' => $account]);
        }]);

        return $key;
    }

    /**
     * Http::fake com /v1/auth/password/forgot respondendo como num pedido que dá certo ("Esqueci minha senha").
     * As respostas dadas substituem a padrão (mesmo endereço).
     *
     * @param  array<string, mixed>  $responses
     */
    protected function fakeForgotPasswordApi(array $responses = []): void
    {
        $this->fakeApi([
            ...$responses,
            'http://id-api.liggo-pro.test/v1/auth/password/forgot' => $responses['http://id-api.liggo-pro.test/v1/auth/password/forgot']
                ?? Http::response(['message' => 'Se o e-mail tiver acesso, enviamos o link.'], 202),
        ]);
    }

    /**
     * POST /v1/usage-report de mentira: grava cada chamada (fakeUsageReportCalls) e responde 200 com created para cada
     * conta do lote, ou rejected no_package para as contas em $rejected. Com $failure (ex.: 503), responde com esse
     * status sem gravar a chamada. Chamado de novo, troca só as respostas (o Http::fake fica o primeiro).
     *
     * @param  list<int>  $rejected
     */
    protected function fakeUsageReport(array $rejected = [], ?int $failure = null): void
    {
        $registered = $this->fakeUsageReportState !== null;
        $this->fakeUsageReportState = ['rejected' => $rejected, 'failure' => $failure];

        if ($registered) {
            return;
        }

        Http::fake(['http://id-api.liggo-pro.test/v1/usage-report' => function (Request $request) {
            ['rejected' => $rejected, 'failure' => $failure] = $this->fakeUsageReportState;

            if ($failure !== null) {
                return Http::response(['message' => 'O Liggo ID está indisponível.', 'error' => 'server_error'], $failure);
            }

            $accounts = array_map(
                fn (array $account): array => ['account_id' => (int) $account['account_id'], 'quantity' => $account['quantity']],
                (array) $request['accounts'],
            );
            $this->fakeUsageReportCalls[] = ['date' => (string) $request['date'], 'accounts' => $accounts];
            // Como a API: os créditos voltam em texto com 4 casas.
            $accounts = array_map(fn (array $account): array => [...$account, 'quantity' => number_format($account['quantity'], 4, '.', '')], $accounts);

            return Http::response([
                'date' => (string) $request['date'],
                'results' => array_map(fn (array $account): array => in_array($account['account_id'], $rejected, true)
                    ? [...$account, 'status' => 'rejected', 'error' => 'no_package', 'message' => 'A conta não tem pacote ativo neste produto, nem consumo gravado antes deste dia de onde copiar o pacote.']
                    : [...$account, 'status' => 'created', 'package' => ['quota' => 20000, 'price' => '490.00', 'on_demand_price' => '0.0350']],
                    $accounts),
            ]);
        }]);
    }

    /**
     * Chamadas recebidas pelo POST /v1/usage-report de mentira, na ordem em que chegaram.
     *
     * @return list<array{date: string, accounts: list<array{account_id: int, quantity: int|float}>}>
     */
    protected function fakeUsageReportCalls(): array
    {
        return $this->fakeUsageReportCalls;
    }

    /**
     * GET /v1/package de mentira: responde 200 com o pacote da conta (quota e preços, com os preços padrão do teste) ou
     * null. Com $failure (ex.: 503), responde com esse status. Chamado de novo, soma a conta e troca a falha (o Http::fake
     * fica o primeiro).
     */
    protected function fakePackage(int $accountId = 1, ?int $quota = 20000, ?int $failure = null): void
    {
        $this->fakePackages[$accountId] = $quota === null ? null : ['quota' => $quota, 'price' => '490.00', 'on_demand_price' => '0.0350'];
        $this->fakePackageFailure = $failure;

        if ($this->fakePackageRegistered) {
            return;
        }

        $this->fakePackageRegistered = true;

        Http::fake(['http://id-api.liggo-pro.test/v1/package*' => function (Request $request) {
            if ($this->fakePackageFailure !== null) {
                return Http::response(['message' => 'O Liggo ID está indisponível.', 'error' => 'server_error'], $this->fakePackageFailure);
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $accountId = (int) ($query['account_id'] ?? 0);

            return Http::response(['account_id' => $accountId, 'package' => $this->fakePackages[$accountId] ?? null]);
        }]);
    }
}
