<?php

namespace Liggo\IdClient\Testing;

use Carbon\CarbonImmutable;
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
     * @var list<list<array{account_id: int, start: string, quantity: int|float, details?: array<mixed>|null}>>
     */
    private array $fakeUsageReportCalls = [];

    /**
     * Como o /v1/usage-report de mentira responde: contas recusadas (unknown_cycle) e status de falha (null = responde
     * normalmente). null antes do primeiro fakeUsageReport.
     *
     * @var array{rejected: list<int>, failure: int|null}|null
     */
    private ?array $fakeUsageReportState = null;

    /**
     * Consumo já reportado ao /v1/usage-report de mentira, por "account_id|start".
     *
     * @var array<string, string>
     */
    private array $fakeReportedUsage = [];

    /**
     * Ciclos encerrados do GET /v1/cycles/unreported de mentira (fakeUnreportedCycles): saem da lista depois de
     * reportados ao /v1/usage-report de mentira.
     *
     * @var list<array{account_id: int, start: string, end: string}>
     */
    private array $fakeEndedCycles = [];

    /** Status de falha do GET /v1/cycles/unreported de mentira (null = responde normalmente). */
    private ?int $fakeUnreportedCyclesFailure = null;

    /** O GET /v1/cycles/unreported de mentira já está no Http::fake. */
    private bool $fakeUnreportedCyclesRegistered = false;

    /**
     * Chamadas recebidas pelo GET /v1/cycles/unreported de mentira, pelo until de cada uma, na ordem em que chegaram.
     *
     * @var list<string>
     */
    private array $fakeUnreportedCyclesCalls = [];

    /**
     * Ciclos em curso do GET /v1/cycles/open de mentira (fakeOpenCycles): saem da lista depois de receberem o parcial
     * no /v1/partial-usage de mentira.
     *
     * @var list<array{account_id: int, start: string, end: string, credit_costs?: array<string, string>}>
     */
    private array $fakeOpenCycles = [];

    /** O GET /v1/cycles/open e o POST /v1/partial-usage de mentira já estão no Http::fake. */
    private bool $fakeOpenCyclesRegistered = false;

    /** Status de falha do /v1/cycles/open e do /v1/partial-usage de mentira (null = respondem normalmente). */
    private ?int $fakeOpenCyclesFailure = null;

    /**
     * Consumo parcial recebido pelo /v1/partial-usage de mentira, por "account_id|start" (o último de cada ciclo).
     *
     * @var array<string, string>
     */
    private array $fakePartialUsage = [];

    /**
     * Chamadas recebidas pelo POST /v1/partial-usage de mentira, na ordem em que chegaram.
     *
     * @var list<list<array{account_id: int, start: string, quantity: int|float}>>
     */
    private array $fakePartialUsageCalls = [];

    /**
     * Pacote e ciclo de cada conta no GET /v1/package de mentira (fakePackage), por account_id: null = sem contrato hoje.
     * Conta fora da lista também vem sem pacote.
     *
     * @var array<int, array{package: array{quota: int, price: string, on_demand_price: string, credit_costs: array<string, string>}, cycle: array{start: string, end: string}}|null>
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
     * POST /v1/usage-report de mentira: grava cada chamada (fakeUsageReportCalls) e responde 200 com o resultado de cada
     * ciclo do lote, como a API: created no primeiro report, unchanged com o mesmo consumo, updated com outro; ou
     * rejected unknown_cycle para as contas em $rejected. Com $failure (ex.: 503), responde com esse status sem gravar a
     * chamada. Chamado de novo, troca só as respostas (o Http::fake fica o primeiro).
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

            $cycles = array_map(fn (array $cycle): array => [...$cycle, 'account_id' => (int) $cycle['account_id']], (array) $request['cycles']);
            $this->fakeUsageReportCalls[] = $cycles;

            return Http::response(['results' => array_map(function (array $cycle) use ($rejected): array {
                // Como a API: os créditos voltam em texto com 4 casas.
                $quantity = number_format($cycle['quantity'], 4, '.', '');

                if (in_array($cycle['account_id'], $rejected, true)) {
                    return self::fakeRejected($cycle, $quantity);
                }

                $key = $cycle['account_id'].'|'.$cycle['start'];
                $status = match ($this->fakeReportedUsage[$key] ?? null) {
                    null => 'created',
                    $quantity => 'unchanged',
                    default => 'updated',
                };
                $this->fakeReportedUsage[$key] = $quantity;
                $ended = array_values(array_filter($this->fakeEndedCycles, fn (array $known): bool => $known['account_id'] === $cycle['account_id'] && $known['start'] === (string) $cycle['start']));
                $end = $ended === [] ? CarbonImmutable::parse((string) $cycle['start'])->addMonthNoOverflow()->toDateString() : $ended[0]['end'];

                return [
                    'account_id' => $cycle['account_id'],
                    ...self::fakeCycleAndPackage(['start' => (string) $cycle['start'], 'end' => $end, ...($ended === [] ? [] : $ended[0])]),
                    'status' => $status,
                    'quantity' => $quantity,
                ];
            }, $cycles)]);
        }]);
    }

    /**
     * Chamadas recebidas pelo POST /v1/usage-report de mentira, com os ciclos de cada uma, na ordem em que chegaram.
     *
     * @return list<list<array{account_id: int, start: string, quantity: int|float, details?: array<mixed>|null}>>
     */
    protected function fakeUsageReportCalls(): array
    {
        return $this->fakeUsageReportCalls;
    }

    /**
     * GET /v1/cycles/unreported de mentira: responde 200 com os ciclos de $cycles que terminaram até o until (end <=
     * until) e ainda não foram reportados ao /v1/usage-report de mentira, do fim mais antigo, até $limit. Cada ciclo sai
     * com o credit_costs dele ({} se não vier). Com $failure (ex.: 503), responde com esse status sem gravar a chamada.
     * Chamado de novo, soma os ciclos e troca a falha (o Http::fake fica o primeiro).
     *
     * @param  list<array{account_id: int, start: string, end: string, credit_costs?: array<string, string>}>  $cycles
     */
    protected function fakeUnreportedCycles(array $cycles = [], ?int $failure = null, int $limit = 500): void
    {
        array_push($this->fakeEndedCycles, ...$cycles);
        $this->fakeUnreportedCyclesFailure = $failure;

        if ($this->fakeUnreportedCyclesRegistered) {
            return;
        }

        $this->fakeUnreportedCyclesRegistered = true;

        Http::fake(['http://id-api.liggo-pro.test/v1/cycles/unreported*' => function (Request $request) use ($limit) {
            if ($this->fakeUnreportedCyclesFailure !== null) {
                return Http::response(['message' => 'O Liggo ID está indisponível.', 'error' => 'server_error'], $this->fakeUnreportedCyclesFailure);
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $until = (string) ($query['until'] ?? '');
            $this->fakeUnreportedCyclesCalls[] = $until;

            $unreported = array_values(array_filter(
                $this->fakeEndedCycles,
                fn (array $cycle): bool => $cycle['end'] <= $until && ! isset($this->fakeReportedUsage[$cycle['account_id'].'|'.$cycle['start']]),
            ));
            usort($unreported, fn (array $a, array $b): int => $a['end'] <=> $b['end']);

            return Http::response(['cycles' => array_map(
                fn (array $cycle): array => ['account_id' => $cycle['account_id'], ...self::fakeCycleAndPackage($cycle)],
                array_slice($unreported, 0, $limit),
            )]);
        }]);
    }

    /**
     * Chamadas recebidas pelo GET /v1/cycles/unreported de mentira, pelo until de cada uma, na ordem em que chegaram.
     *
     * @return list<string>
     */
    protected function fakeUnreportedCyclesCalls(): array
    {
        return $this->fakeUnreportedCyclesCalls;
    }

    /**
     * GET /v1/cycles/open e POST /v1/partial-usage de mentira: a lista responde com os ciclos de $cycles que ainda não
     * receberam parcial (cada um com o credit_costs dele, {} se não vier), até $limit; o envio grava cada chamada
     * (fakePartialUsageCalls) e responde recorded para os ciclos da lista e rejected unknown_cycle para os outros. Com
     * $failure (ex.: 503), os dois respondem com esse status. Chamado de novo, soma os ciclos e troca a falha.
     *
     * @param  list<array{account_id: int, start: string, end: string, credit_costs?: array<string, string>}>  $cycles
     */
    protected function fakeOpenCycles(array $cycles = [], ?int $failure = null, int $limit = 500): void
    {
        array_push($this->fakeOpenCycles, ...$cycles);
        $this->fakeOpenCyclesFailure = $failure;

        if ($this->fakeOpenCyclesRegistered) {
            return;
        }

        $this->fakeOpenCyclesRegistered = true;
        $unavailable = fn () => Http::response(['message' => 'O Liggo ID está indisponível.', 'error' => 'server_error'], $this->fakeOpenCyclesFailure);

        Http::fake([
            'http://id-api.liggo-pro.test/v1/cycles/open*' => function () use ($limit, $unavailable) {
                if ($this->fakeOpenCyclesFailure !== null) {
                    return $unavailable();
                }

                $open = array_values(array_filter(
                    $this->fakeOpenCycles,
                    fn (array $cycle): bool => ! isset($this->fakePartialUsage[$cycle['account_id'].'|'.$cycle['start']]),
                ));

                return Http::response(['cycles' => array_map(
                    fn (array $cycle): array => ['account_id' => $cycle['account_id'], ...self::fakeCycleAndPackage($cycle)],
                    array_slice($open, 0, $limit),
                )]);
            },
            'http://id-api.liggo-pro.test/v1/partial-usage' => function (Request $request) use ($unavailable) {
                if ($this->fakeOpenCyclesFailure !== null) {
                    return $unavailable();
                }

                $cycles = array_map(fn (array $cycle): array => [...$cycle, 'account_id' => (int) $cycle['account_id']], (array) $request['cycles']);
                $this->fakePartialUsageCalls[] = $cycles;

                return Http::response(['results' => array_map(function (array $cycle): array {
                    $quantity = number_format($cycle['quantity'], 4, '.', '');
                    $known = array_values(array_filter($this->fakeOpenCycles, fn (array $open): bool => $open['account_id'] === $cycle['account_id'] && $open['start'] === (string) $cycle['start']));

                    if ($known === []) {
                        return self::fakeRejected($cycle, $quantity);
                    }

                    $this->fakePartialUsage[$cycle['account_id'].'|'.$cycle['start']] = $quantity;

                    return ['account_id' => $cycle['account_id'], ...self::fakeCycleAndPackage($known[0]), 'status' => 'recorded', 'quantity' => $quantity];
                }, $cycles)]);
            },
        ]);
    }

    /**
     * Chamadas recebidas pelo POST /v1/partial-usage de mentira, com os ciclos de cada uma, na ordem em que chegaram.
     *
     * @return list<list<array{account_id: int, start: string, quantity: int|float}>>
     */
    protected function fakePartialUsageCalls(): array
    {
        return $this->fakePartialUsageCalls;
    }

    /**
     * GET /v1/package de mentira: responde 200 com o pacote da conta (quota e preços, com os preços padrão do teste, e os
     * créditos por tipo, {} se não vierem) e o ciclo de hoje, ou null nos dois. Sem $cycle, o ciclo é o mês do calendário
     * de hoje em São Paulo. Com $failure (ex.: 503), responde com esse status. Chamado de novo, soma a conta e troca a
     * falha (o Http::fake fica o primeiro).
     *
     * @param  array{start: string, end: string}|null  $cycle
     * @param  array<string, string>  $creditCosts  pelo valor de UsageType, em texto com 4 casas ("0.2500")
     */
    protected function fakePackage(int $accountId = 1, ?int $quota = 20000, ?int $failure = null, ?array $cycle = null, array $creditCosts = []): void
    {
        $month = CarbonImmutable::now('America/Sao_Paulo')->startOfMonth();
        $this->fakePackages[$accountId] = $quota === null ? null : self::fakeCycleAndPackage([
            ...($cycle ?? ['start' => $month->toDateString(), 'end' => $month->addMonth()->toDateString()]),
            'quota' => $quota,
            'credit_costs' => $creditCosts,
        ]);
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

            $found = $this->fakePackages[$accountId] ?? null;

            return Http::response(['account_id' => $accountId, 'cycle' => $found['cycle'] ?? null, 'package' => $found['package'] ?? null]);
        }]);
    }

    /**
     * O ciclo e o pacote no formato das respostas da API (ADR 0018 da API do Liggo ID), com os preços padrão do teste e
     * a quota padrão quando o ciclo de mentira não traz.
     *
     * @param  array{start: string, end: string, quota?: int, credit_costs?: array<string, string>}  $cycle
     * @return array{cycle: array{start: string, end: string}, package: array{quota: int, price: string, on_demand_price: string, credit_costs: object}}
     */
    private static function fakeCycleAndPackage(array $cycle): array
    {
        return [
            'cycle' => ['start' => $cycle['start'], 'end' => $cycle['end']],
            'package' => ['quota' => $cycle['quota'] ?? 20000, 'price' => '490.00', 'on_demand_price' => '0.0350', 'credit_costs' => (object) ($cycle['credit_costs'] ?? [])],
        ];
    }

    /**
     * Ciclo recusado como a API devolve: só o que veio no lote, sem fim nem pacote.
     *
     * @param  array{account_id: int, start: string}  $cycle
     * @return array{account_id: int, cycle: array{start: string}, status: string, quantity: string, error: string, message: string}
     */
    private static function fakeRejected(array $cycle, string $quantity): array
    {
        return [
            'account_id' => $cycle['account_id'],
            'cycle' => ['start' => (string) $cycle['start']],
            'status' => 'rejected',
            'quantity' => $quantity,
            'error' => 'unknown_cycle',
            'message' => 'A conta não tem ciclo neste produto com esse início.',
        ];
    }
}
