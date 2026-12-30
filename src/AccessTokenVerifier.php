<?php

namespace Liggo\IdClient;

use Carbon\CarbonImmutable;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use OpenSSLAsymmetricKey;
use stdClass;
use Throwable;

/**
 * Confere o access token do Liggo ID localmente: assinatura RS256 pelas chaves do JWKS,
 * typ at+jwt, emissor (iss), produto (aud = product:{id}) e validade (exp, com a folga liggo-id.leeway).
 * O JWKS fica uma hora em cache; um kid desconhecido (chave trocada) faz buscar de novo uma vez.
 * Só um JWKS que dá chaves RS256 vai para o cache e vira o último bom. Não conseguir um JWKS válido (API fora do ar,
 * 403 ou 404 num deploy, página de proxy) é falha da infraestrutura, nunca do login: valem as chaves do último bom
 * (até duas horas depois da última busca boa), que a busca seguinte só tenta trocar depois de um minuto; sem elas, a falha sai como passageira (503, sem deslogar).
 * O invalid_token fica para o token que um JWKS válido recusa.
 */
class AccessTokenVerifier
{
    private const CACHE_KEY = 'liggo-id.jwks';

    private const LAST_KNOWN_KEY = 'liggo-id.jwks.last-known';

    private const CACHE_SECONDS = 3600;

    /**
     * Quanto o último JWKS bom vale depois da última busca que deu certo. Ele só serve para conferir os access tokens
     * emitidos antes de uma queda da API, que vencem em 15 minutos; com prazo, a chave trocada numa emergência não
     * volta a valer para sempre quando a API cair. Renovado a cada busca boa, que acontece pelo menos a cada CACHE_SECONDS.
     */
    private const LAST_KNOWN_SECONDS = 7200;

    /** Depois de uma busca que falhou, o último bom fica no cache por este tempo, para não esperar a API a cada pedido. */
    private const RETRY_SECONDS = 60;

    private const TYPE = 'at+jwt';

    public function __construct(private LiggoIdClient $client) {}

    /**
     * Confere o token e devolve as claims. Lança LiggoIdException (invalid_token) se não valer.
     * Se o JWKS não puder ser buscado, a LiggoIdException do cliente segue adiante.
     */
    public function verify(string $jwt): VerifiedToken
    {
        LiggoId::ensureConfigured();

        $keys = $this->keys();

        if (! array_key_exists((string) $this->keyId($jwt), $keys)) {
            Cache::forget(self::CACHE_KEY);
            $keys = $this->keys();
        }

        // A folga do firebase/php-jwt é global: a anterior volta no fim, para não mudar outras conferências do processo.
        $previousLeeway = JWT::$leeway;

        try {
            // O JWT::decode só preenche o cabeçalho num stdClass já criado.
            $headers = new stdClass;
            JWT::$leeway = (int) config('liggo-id.leeway', 60);
            $claims = JWT::decode($jwt, $keys, $headers);
        } catch (Throwable) {
            throw $this->invalid();
        } finally {
            JWT::$leeway = $previousLeeway;
        }

        if (($headers->typ ?? null) !== self::TYPE
            || ($claims->iss ?? null) !== config('liggo-id.issuer')
            || ! in_array('product:'.config('liggo-id.product_id'), (array) ($claims->aud ?? []), true)
            || ! isset($claims->exp, $claims->sub, $claims->account_id)) {
            throw $this->invalid();
        }

        return new VerifiedToken(
            userId: (string) $claims->sub,
            name: (string) ($claims->name ?? ''),
            email: (string) ($claims->email ?? ''),
            accountId: (int) $claims->account_id,
            roleName: (string) ($claims->role_name ?? ''),
            scopes: array_values(array_filter(explode(' ', (string) ($claims->scope ?? '')))),
            expiresAt: CarbonImmutable::createFromTimestamp((int) $claims->exp),
        );
    }

    /**
     * Esquece o JWKS em cache e o último bom: a próxima conferência busca na API. Para a troca de chave de emergência
     * (`php artisan liggo-id:forget-jwks` em cada produto), porque reiniciar o produto não limpa um cache no banco.
     */
    public static function forgetKeys(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::LAST_KNOWN_KEY);
    }

    /**
     * Chaves do JWKS (em cache), indexadas pelo kid.
     *
     * @return array<string, Key>
     */
    private function keys(): array
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            $keys = self::parse($cached);

            if ($keys !== null) {
                return $keys;
            }
        }

        try {
            $jwks = $this->client->jwks();
        } catch (LiggoIdException $exception) {
            return $this->lastKnownKeys($exception);
        }

        $keys = self::parse($jwks);

        if ($keys === null) {
            return $this->lastKnownKeys(LiggoIdException::unexpectedResponse());
        }

        Cache::put(self::CACHE_KEY, $jwks, self::CACHE_SECONDS);
        Cache::put(self::LAST_KNOWN_KEY, $jwks, self::LAST_KNOWN_SECONDS);

        return $keys;
    }

    /**
     * Chaves do último JWKS bom, quando a busca falhou; sem ele, a falha segue como passageira, para a tela dizer que o
     * Liggo ID está indisponível em vez de tirar a pessoa do login.
     *
     * @return array<string, Key>
     */
    private function lastKnownKeys(LiggoIdException $failure): array
    {
        $lastKnown = Cache::get(self::LAST_KNOWN_KEY);
        $keys = is_array($lastKnown) ? self::parse($lastKnown) : null;

        Log::warning('JWKS do Liggo ID indisponível ou inválido: '.($keys === null ? 'sem chaves conhecidas.' : 'seguem as últimas chaves conhecidas.'), [
            'error' => $failure->error,
            'status' => $failure->status,
        ]);

        if ($keys === null) {
            throw $failure->isTransient() ? $failure : LiggoIdException::unexpectedResponse();
        }

        Cache::put(self::CACHE_KEY, $lastKnown, self::RETRY_SECONDS);

        return $keys;
    }

    /**
     * Chaves RS256 do JWKS, ou null se ele não tiver nenhuma que sirva.
     *
     * @param  array<string, mixed>  $jwks
     * @return array<string, Key>|null
     */
    private static function parse(array $jwks): ?array
    {
        try {
            // O parseKeySet aceita uma chave simétrica (kty oct) com RS256; só vale a pública RSA.
            $keys = array_filter(JWK::parseKeySet($jwks, 'RS256'), fn (Key $key): bool => $key->getKeyMaterial() instanceof OpenSSLAsymmetricKey);
        } catch (Throwable) {
            return null;
        }

        return $keys === [] ? null : $keys;
    }

    /**
     * kid do cabeçalho do JWT, sem conferir nada ainda.
     */
    private function keyId(string $jwt): ?string
    {
        $header = json_decode((string) JWT::urlsafeB64Decode(explode('.', $jwt)[0]), true);

        return is_array($header) && is_string($header['kid'] ?? null) ? $header['kid'] : null;
    }

    private function invalid(): LiggoIdException
    {
        return new LiggoIdException('Seu login não é mais válido. Entre de novo.', 'invalid_token', 401);
    }
}
