<?php

namespace Liggo\IdClient;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Chamadas à API do Liggo ID. Os passos do login, o refresh e o "Esqueci minha senha" vão com as credenciais do
 * produto (Basic) e o IP da pessoa (user_ip); me e logout, com o access token (Bearer); authorize e
 * o Meu perfil, com o Bearer e as credenciais do produto no corpo. A chave de integração e o report de uso vão só
 * com as credenciais do produto.
 * Recusas da API e falhas de conexão viram LiggoIdException (com os erros por campo, se a API validou). Resposta de
 * sucesso sem o corpo esperado (sem JSON, sem status) vira LiggoIdException passageira (unexpected_response, 502), não
 * recusa do login.
 */
class LiggoIdClient
{
    /** Espera máxima para abrir a conexão: sem conexão, a API certamente não recebeu o pedido. */
    private const CONNECT_TIMEOUT_SECONDS = 5;

    /** Espera máxima do pedido inteiro, com a conexão. */
    private const TIMEOUT_SECONDS = 10;

    /** Prazo de resposta da consulta do pacote: ela roda na montagem da tela, que não pode ficar presa. */
    private const PACKAGE_TIMEOUT_SECONDS = 3;

    /** Prazo do logout na API, em segundos (conexão e resposta): o "Sair" não fica parado com a API fora do ar. */
    private const LOGOUT_TIMEOUT_SECONDS = 2;

    /**
     * Primeiro passo: e-mail e senha.
     */
    public function login(string $email, #[\SensitiveParameter] string $password, string $userIp): LoginStep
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
    public function twoFactor(#[\SensitiveParameter] string $challengeToken, #[\SensitiveParameter] string $code, string $userIp): LoginStep
    {
        return $this->step('v1/auth/two-factor', [
            'challenge_token' => $challengeToken,
            'code' => $code,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * Código enviado ao e-mail antes do primeiro cadastro do 2FA (passo email_verification_required).
     */
    public function emailVerification(#[\SensitiveParameter] string $challengeToken, #[\SensitiveParameter] string $code, string $userIp): LoginStep
    {
        return $this->step('v1/auth/email-verification', [
            'challenge_token' => $challengeToken,
            'code' => $code,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * Outro código ao e-mail: devolve o passo email_verification_required com um challenge novo.
     */
    public function resendEmailCode(#[\SensitiveParameter] string $challengeToken, string $userIp): LoginStep
    {
        return $this->step('v1/auth/email-verification/resend', [
            'challenge_token' => $challengeToken,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * Escolha da conta, quando a pessoa tem acesso ao produto em mais de uma.
     */
    public function chooseAccount(#[\SensitiveParameter] string $challengeToken, int $accountId, string $userIp): LoginStep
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
    public function refresh(#[\SensitiveParameter] string $refreshToken, string $userIp): LoginStep
    {
        return $this->step('v1/auth/refresh', [
            'refresh_token' => $refreshToken,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * Pede o e-mail com o link para criar uma nova senha (o link abre na gestão da conta do Liggo ID, não no
     * produto). A API responde igual exista ou não o e-mail.
     */
    public function forgotPassword(string $email, string $userIp): void
    {
        $this->asProduct('v1/auth/password/forgot', [
            'email' => $email,
            'user_ip' => $userIp,
        ]);
    }

    /**
     * De que conta é a chave de integração que o sistema do cliente mandou à API do produto (ADR 0011 da API do Liggo
     * ID): só vale para este produto, com a conta contratando e não suspensa. Recusa (invalid_integration_key, 401) ou
     * falha viram LiggoIdException.
     *
     * @return array{id: int, name: string}
     */
    public function verifyIntegrationKey(string $clientId, #[\SensitiveParameter] string $clientSecret): array
    {
        $response = $this->asProduct('v1/integration/verify', [
            'account_client_id' => $clientId,
            'account_client_secret' => $clientSecret,
        ]);

        $id = $response->json('account.id');

        if (! is_int($id)) {
            throw LiggoIdException::unexpectedResponse();
        }

        return ['id' => $id, 'name' => (string) $response->json('account.name', '')];
    }

    /**
     * Report de uso por ciclo encerrado do produto vendido por pacote (ADR 0013 da API do Liggo ID): o consumo de cada
     * ciclo, em créditos, identificado pela conta e pelo primeiro dia (start, o cycle.start que unreportedCycles devolve). Até 500
     * ciclos por chamada; mandar de novo não tem efeito, e outro consumo para o mesmo ciclo troca o anterior. Devolve o
     * resultado de cada ciclo, na ordem enviada: created, updated, unchanged ou rejected (com error e message:
     * unknown_cycle, cycle_not_ended, cycle_closed); a recusa de um ciclo não é exceção. Lote recusado inteiro (422, 403
     * not_package_product) ou falha viram LiggoIdException.
     *
     * @param  list<array{account_id: int, start: string, quantity: int|float, details?: array<mixed>|null}>  $cycles
     *                                                                                                                 quantity inteiro ou com até 4 casas (0.25)
     * @return list<array{account_id: int, cycle: array{start: string}, status: string, quantity: string, error?: string, message?: string}> quantity em texto com 4 casas ("150.0000").
     */
    public function reportUsage(array $cycles): array
    {
        $results = $this->asProduct('v1/usage-report', ['cycles' => array_values($cycles)])->json('results');

        if (! is_array($results) || ! array_is_list($results)) {
            throw LiggoIdException::unexpectedResponse();
        }

        return array_map(function (mixed $result): array {
            if (! is_array($result) || ! is_int($result['account_id'] ?? null) || ! is_string($result['cycle']['start'] ?? null) || ! is_string($result['status'] ?? null)) {
                throw LiggoIdException::unexpectedResponse();
            }

            return array_filter([
                'account_id' => $result['account_id'],
                'cycle' => ['start' => $result['cycle']['start']],
                'status' => $result['status'],
                'quantity' => (string) ($result['quantity'] ?? '0.0000'),
                'error' => isset($result['error']) ? (string) $result['error'] : null,
                'message' => isset($result['message']) ? (string) $result['message'] : null,
            ], fn (mixed $value): bool => $value !== null);
        }, $results);
    }

    /**
     * Ciclos encerrados sem report de uso do produto vendido por pacote (ADR 0012 da API do Liggo ID): os que
     * terminaram até o dia (end <= until, end exclusivo) e ainda não têm report, do mais antigo, até 500. O dia não
     * pode ser depois de hoje no fuso de São Paulo. Cada ciclo vem com o pacote que valia nele, com os créditos por tipo de
     * consumo (package.credit_costs, ADR 0034 do /web), para o produto contar o consumo com o custo do ciclo, e não com o de hoje.
     * Produto vendido por licença (403 not_package_product), dia recusado (422) ou falha viram LiggoIdException.
     *
     * @param  string  $until  AAAA-MM-DD.
     * @return list<array{account_id: int, cycle: array{start: string, end: string}, package: array{quota: int, price: string, on_demand_price: string, credit_costs: array<string, string>}}>
     *                                                                                                                                                                                         credit_costs pelo valor de UsageType, em texto com 4 casas ("0.2500")
     */
    public function unreportedCycles(string $until): array
    {
        $path = 'v1/cycles/unreported';
        $cycles = $this->send(fn (): Response => $this->http(withCredentials: true)
            ->withBasicAuth((string) config('liggo-id.client_id'), (string) config('liggo-id.client_secret'))
            ->get($path, ['until' => $until]), $path)->json('cycles');

        if (! is_array($cycles) || ! array_is_list($cycles)) {
            throw LiggoIdException::unexpectedResponse();
        }

        return array_map(function (mixed $item): array {
            if (! is_array($item) || ! is_int($item['account_id'] ?? null)) {
                throw LiggoIdException::unexpectedResponse();
            }

            return ['account_id' => $item['account_id'], ...$this->cycleAndPackage($item)];
        }, $cycles);
    }

    /**
     * Ciclos em curso do produto vendido por pacote que ainda não receberam o consumo parcial de hoje (ADR 0017 da API do
     * Liggo ID), até 500. Quem recebe o parcial sai da lista até o dia seguinte: mande e pergunte de novo até a lista vir
     * vazia. Cada ciclo vem com o pacote dele, com os créditos por tipo de consumo (credit_costs). Produto vendido por licença (403
     * not_package_product) ou falha viram LiggoIdException.
     *
     * @return list<array{account_id: int, cycle: array{start: string, end: string}, package: array{quota: int, price: string, on_demand_price: string, credit_costs: array<string, string>}}>
     */
    public function openCycles(): array
    {
        $path = 'v1/cycles/open';
        $cycles = $this->send(fn (): Response => $this->http(withCredentials: true)
            ->withBasicAuth((string) config('liggo-id.client_id'), (string) config('liggo-id.client_secret'))
            ->get($path), $path)->json('cycles');

        if (! is_array($cycles) || ! array_is_list($cycles)) {
            throw LiggoIdException::unexpectedResponse();
        }

        return array_map(function (mixed $item): array {
            if (! is_array($item) || ! is_int($item['account_id'] ?? null)) {
                throw LiggoIdException::unexpectedResponse();
            }

            return ['account_id' => $item['account_id'], ...$this->cycleAndPackage($item)];
        }, $cycles);
    }

    /**
     * Consumo parcial do ciclo em curso (ADR 0017 da API do Liggo ID): quanto cada conta já consumiu no ciclo que ainda
     * não terminou, em créditos, identificado pela conta e pelo primeiro dia (start, o cycle.start que openCycles devolve). Só o
     * último envio vale, e não entra na cobrança: o consumo do ciclo continua indo pelo reportUsage depois do fim. Até
     * 500 ciclos por chamada. Devolve o resultado de cada ciclo, na ordem enviada: recorded ou rejected (com error e
     * message: unknown_cycle, cycle_ended); a recusa de um ciclo não é exceção. Lote recusado inteiro (422, 403
     * not_package_product) ou falha viram LiggoIdException.
     *
     * @param  list<array{account_id: int, start: string, quantity: int|float}>  $cycles  quantity inteiro ou com até 4 casas
     * @return list<array{account_id: int, cycle: array{start: string}, status: string, quantity: string, error?: string, message?: string}>
     */
    public function reportPartialUsage(array $cycles): array
    {
        $results = $this->asProduct('v1/partial-usage', ['cycles' => array_values($cycles)])->json('results');

        if (! is_array($results) || ! array_is_list($results)) {
            throw LiggoIdException::unexpectedResponse();
        }

        return array_map(function (mixed $result): array {
            if (! is_array($result) || ! is_int($result['account_id'] ?? null) || ! is_string($result['cycle']['start'] ?? null) || ! is_string($result['status'] ?? null)) {
                throw LiggoIdException::unexpectedResponse();
            }

            return array_filter([
                'account_id' => $result['account_id'],
                'cycle' => ['start' => $result['cycle']['start']],
                'status' => $result['status'],
                'quantity' => (string) ($result['quantity'] ?? '0.0000'),
                'error' => isset($result['error']) ? (string) $result['error'] : null,
                'message' => isset($result['message']) ? (string) $result['message'] : null,
            ], fn (mixed $value): bool => $value !== null);
        }, $results);
    }

    /**
     * Pacote e ciclo de hoje da conta no produto vendido por pacote (ADRs 0014 e 0012 da API do Liggo ID): a quota, os
     * preços e o ciclo ([start, end), end exclusivo: o dia da renovação), ou null se a conta não contrata hoje (não
     * contrata, ou a assinatura cancelada já terminou). O consumo é contado pelo produto, com os créditos por tipo de
     * consumo do pacote (credit_costs, ADR 0034 do /web; vazio = o pacote não diferencia tipos). Com prazo curto,
     * porque roda na montagem da tela. Produto vendido por licença (403 not_package_product) ou falha viram
     * LiggoIdException.
     *
     * @return array{cycle: array{start: string, end: string}, package: array{quota: int, price: string, on_demand_price: string, credit_costs: array<string, string>}}|null
     */
    public function package(int $accountId): ?array
    {
        $path = 'v1/package';
        $response = $this->send(fn (): Response => $this->http(withCredentials: true)
            ->timeout(self::PACKAGE_TIMEOUT_SECONDS)
            ->withBasicAuth((string) config('liggo-id.client_id'), (string) config('liggo-id.client_secret'))
            ->get($path, ['account_id' => $accountId]), $path);

        $body = $response->json();

        if (! is_array($body) || ! array_key_exists('package', $body)) {
            throw LiggoIdException::unexpectedResponse();
        }

        return $body['package'] === null ? null : $this->cycleAndPackage($body);
    }

    /**
     * Confere na hora se o token ainda tem todos os escopos pedidos. Lança LiggoIdException se recusar.
     *
     * @param  list<string>  $scopes
     */
    public function authorize(#[\SensitiveParameter] string $accessToken, array $scopes): void
    {
        $this->send(fn (): Response => $this->http(withCredentials: true)
            ->withToken($accessToken)
            ->post('v1/auth/authorize', [
                'client_id' => config('liggo-id.client_id'),
                'client_secret' => config('liggo-id.client_secret'),
                'scopes' => $scopes,
                'match' => 'all',
            ]), 'v1/auth/authorize');
    }

    /**
     * A pessoa do token: nome, e-mail, 2FA e a troca de e-mail pendente (Meu perfil).
     *
     * @return array{name: string, email: string, two_factor_enabled: bool, pending_email: array{email: string, expires_at: string}|null}
     */
    public function me(#[\SensitiveParameter] string $accessToken): array
    {
        $response = $this->send(fn (): Response => $this->http()->withToken($accessToken)->get('v1/auth/me'), 'v1/auth/me');
        $pending = $response->json('pending_email');

        return [
            'name' => (string) $response->json('user.name', ''),
            'email' => (string) $response->json('user.email', ''),
            'two_factor_enabled' => (bool) $response->json('user.two_factor_enabled', false),
            'pending_email' => is_array($pending) ? [
                'email' => (string) ($pending['email'] ?? ''),
                'expires_at' => (string) ($pending['expires_at'] ?? ''),
            ] : null,
        ];
    }

    /**
     * Troca o nome da pessoa.
     */
    public function updateProfile(#[\SensitiveParameter] string $accessToken, string $name, string $userIp): void
    {
        $this->asPerson('put', 'v1/auth/profile', $accessToken, ['name' => $name, 'user_ip' => $userIp]);
    }

    /**
     * Troca a senha. A API gira o refresh token do login atual com a senha nova e devolve o par novo.
     */
    public function changePassword(#[\SensitiveParameter] string $accessToken, #[\SensitiveParameter] string $refreshToken, #[\SensitiveParameter] string $currentPassword, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $passwordConfirmation, string $userIp): LoginStep
    {
        return $this->loginStep($this->asPerson('put', 'v1/auth/profile/password', $accessToken, [
            'current_password' => $currentPassword,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
            'refresh_token' => $refreshToken,
            'user_ip' => $userIp,
        ]));
    }

    /**
     * Pede a troca do e-mail: o Liggo ID manda o link de confirmação, que abre na gestão da conta, para o novo
     * endereço.
     */
    public function requestEmailChange(#[\SensitiveParameter] string $accessToken, string $email, #[\SensitiveParameter] string $currentPassword, string $userIp): void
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
    public function resendEmailChange(#[\SensitiveParameter] string $accessToken, string $userIp): string
    {
        $response = $this->asPerson('post', 'v1/auth/profile/email/resend', $accessToken, ['user_ip' => $userIp]);

        return (string) $response->json('pending_email.email', '');
    }

    /**
     * Cancela a troca de e-mail pendente.
     */
    public function cancelEmailChange(#[\SensitiveParameter] string $accessToken, string $userIp): void
    {
        $this->asPerson('delete', 'v1/auth/profile/email', $accessToken, ['user_ip' => $userIp]);
    }

    /**
     * Encerra o login no Liggo ID, com prazo curto: o "Sair" não espera a API. Falhas são ignoradas, porque a sessão
     * local sai de qualquer jeito; só vão para o log, já que o refresh token pode seguir valendo na API até vencer.
     */
    public function logout(#[\SensitiveParameter] string $accessToken, #[\SensitiveParameter] string $refreshToken): void
    {
        try {
            $response = $this->http()
                ->connectTimeout(self::LOGOUT_TIMEOUT_SECONDS)
                ->timeout(self::LOGOUT_TIMEOUT_SECONDS)
                ->withToken($accessToken)
                ->post('v1/auth/logout', ['refresh_token' => $refreshToken]);
        } catch (ConnectionException $exception) {
            Log::warning('Liggo ID não encerrou o login no Sair: sem resposta da API.', ['error' => $exception->getMessage()]);

            return;
        }

        if ($response->failed() || $response->redirect()) {
            Log::warning('Liggo ID não encerrou o login no Sair.', ['status' => $response->status(), 'error' => $response->json('error')]);
        }
    }

    /**
     * Chaves públicas que assinam o access token. Lança LiggoIdException unexpected_response (passageira) se a resposta
     * não for um JWKS com chaves.
     *
     * @return array<string, mixed>
     */
    public function jwks(): array
    {
        $jwks = $this->send(fn (): Response => $this->http()->get('.well-known/jwks.json'), '.well-known/jwks.json')->json();

        // Página de proxy, JSON sem chaves: resposta inesperada, passageira, e não um JWKS vazio.
        if (! is_array($jwks) || ! is_array($jwks['keys'] ?? null) || $jwks['keys'] === []) {
            throw LiggoIdException::unexpectedResponse();
        }

        return $jwks;
    }

    /**
     * Um passo do login, com as credenciais do produto.
     *
     * @param  array<string, mixed>  $payload
     */
    private function step(string $path, array $payload): LoginStep
    {
        return $this->loginStep($this->asProduct($path, $payload));
    }

    /**
     * Passo a partir de uma resposta de sucesso. Sem JSON ou sem status, a resposta não diz nada sobre o login (proxy,
     * página de manutenção): falha passageira, para a renovação não deslogar a pessoa.
     */
    private function loginStep(Response $response): LoginStep
    {
        $body = $response->json();

        if (! is_array($body) || ! is_string($body['status'] ?? null) || $body['status'] === '') {
            throw LiggoIdException::unexpectedResponse();
        }

        return LoginStep::fromResponse($body);
    }

    /**
     * Créditos por tipo de consumo da resposta da API ({"marketing": "1.0000", "transactional": "0.2500"}), na ordem de
     * UsageType e em texto. Tipo que o pacote não usa não vem; tipo que este pacote ainda não conhece é ignorado. Valor
     * fora do formato vira LiggoIdException.
     *
     * @return array<string, string>
     */
    private function creditCosts(mixed $costs): array
    {
        if (! is_array($costs)) {
            throw LiggoIdException::unexpectedResponse();
        }

        $ordered = [];

        foreach (UsageType::cases() as $type) {
            if (! array_key_exists($type->value, $costs)) {
                continue;
            }

            $value = $costs[$type->value];

            if (! is_string($value) || preg_match('/^\d{1,4}\.\d{4}$/', $value) !== 1) {
                throw LiggoIdException::unexpectedResponse();
            }

            $ordered[$type->value] = $value;
        }

        return $ordered;
    }

    /**
     * O ciclo e o pacote dele, no formato de todas as respostas da API (ADR 0018 da API do Liggo ID). Fora do formato
     * vira LiggoIdException.
     *
     * @param  array<mixed>  $item
     * @return array{cycle: array{start: string, end: string}, package: array{quota: int, price: string, on_demand_price: string, credit_costs: array<string, string>}}
     */
    private function cycleAndPackage(array $item): array
    {
        $package = $item['package'] ?? null;

        if (! is_array($package) || ! is_int($package['quota'] ?? null) || ! is_string($package['price'] ?? null) || ! is_string($package['on_demand_price'] ?? null)) {
            throw LiggoIdException::unexpectedResponse();
        }

        return [
            'cycle' => $this->cycle($item['cycle'] ?? null) ?? throw LiggoIdException::unexpectedResponse(),
            'package' => [
                'quota' => $package['quota'],
                'price' => $package['price'],
                'on_demand_price' => $package['on_demand_price'],
                'credit_costs' => $this->creditCosts($package['credit_costs'] ?? []),
            ],
        ];
    }

    /**
     * Ciclo da resposta da API: null se não vier no formato {start, end} com datas AAAA-MM-DD.
     *
     * @return array{start: string, end: string}|null
     */
    private function cycle(mixed $cycle): ?array
    {
        if (! is_array($cycle)) {
            return null;
        }

        foreach (['start', 'end'] as $key) {
            if (! is_string($cycle[$key] ?? null) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $cycle[$key]) !== 1) {
                return null;
            }
        }

        return ['start' => $cycle['start'], 'end' => $cycle['end']];
    }

    /**
     * POST com as credenciais do produto (Basic).
     *
     * @param  array<string, mixed>  $payload
     */
    private function asProduct(string $path, array $payload): Response
    {
        return $this->send(fn (): Response => $this->http(withCredentials: true)
            ->withBasicAuth((string) config('liggo-id.client_id'), (string) config('liggo-id.client_secret'))
            ->post($path, $payload), $path);
    }

    /**
     * Chamada em nome da pessoa: Bearer dela e as credenciais do produto no corpo (o Authorization já leva o Bearer).
     *
     * @param  'put'|'post'|'delete'  $method
     * @param  array<string, mixed>  $payload
     */
    private function asPerson(string $method, string $path, #[\SensitiveParameter] string $accessToken, array $payload): Response
    {
        return $this->send(fn (): Response => $this->http(withCredentials: true)
            ->withToken($accessToken)
            ->send(strtoupper($method), $path, ['json' => [
                'client_id' => config('liggo-id.client_id'),
                'client_secret' => config('liggo-id.client_secret'),
                ...$payload,
            ]]), $path);
    }

    /**
     * Faz a chamada e transforma recusa ou falha de conexão em LiggoIdException. A falha de conexão fica no log, com o
     * endereço e se a conexão chegou a ser aberta (sem o corpo, que leva tokens e senhas): no refresh e na troca de
     * senha, a API pode ter girado o refresh token sem a resposta chegar, e a próxima renovação seria recusada.
     *
     * @param  callable(): Response  $call
     */
    private function send(callable $call, string $path): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException $exception) {
            $connected = ! $exception->getPrevious() instanceof ConnectException;

            Log::warning($connected
                ? 'Liggo ID sem resposta depois de receber o pedido: a API pode ter processado o pedido.'
                : 'Liggo ID inalcançável: o pedido não chegou à API.', [
                    'path' => $path,
                    'connected' => $connected,
                    'error' => $exception->getMessage(),
                ]);

            throw LiggoIdException::unreachable();
        }

        if ($response->redirect()) {
            Log::warning('Liggo ID respondeu com redirecionamento, que não é seguido: confira o liggo-id.api_url e a borda.', [
                'path' => $path,
                'status' => $response->status(),
            ]);

            throw LiggoIdException::unexpectedResponse();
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

    /**
     * Pedido à API, com os prazos de conexão e de resposta separados. Com as credenciais do produto, confere antes que
     * elas estão configuradas. Não segue redirecionamento: um 307 ou 308 de uma borda mal configurada reenviaria a
     * senha e o client_secret para outro host.
     */
    private function http(bool $withCredentials = false): PendingRequest
    {
        $this->ensureSecureApiUrl();

        if ($withCredentials) {
            LiggoId::ensureConfigured();
        }

        return Http::baseUrl((string) config('liggo-id.api_url'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::TIMEOUT_SECONDS)
            ->withoutRedirecting();
    }

    /**
     * Em produção, recusa falar com a API por http://, a não ser num host liberado em liggo-id.allow_http_hosts
     * (rede privada): as credenciais do produto e as senhas iriam abertas pela rede.
     */
    private function ensureSecureApiUrl(): void
    {
        if (! app()->isProduction()) {
            return;
        }

        $url = (string) config('liggo-id.api_url');

        if (str_starts_with($url, 'https://') || in_array(parse_url($url, PHP_URL_HOST), (array) config('liggo-id.allow_http_hosts'), true)) {
            return;
        }

        throw new RuntimeException('LIGGO_ID_API_URL precisa ser https:// em produção (ou um host de rede privada em LIGGO_ID_ALLOW_HTTP_HOSTS).');
    }
}
