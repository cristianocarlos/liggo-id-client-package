<?php

namespace Liggo\IdClient;

use Carbon\CarbonImmutable;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use stdClass;
use Throwable;

/**
 * Confere o access token do Liggo ID localmente: assinatura RS256 pelas chaves do JWKS,
 * typ at+jwt, emissor (iss), produto (aud = product:{id}) e validade (exp).
 * O JWKS fica uma hora em cache; um kid desconhecido (chave trocada) faz buscar de novo uma vez.
 */
class AccessTokenVerifier
{
    private const CACHE_KEY = 'liggo-id.jwks';

    private const CACHE_SECONDS = 3600;

    private const TYPE = 'at+jwt';

    public function __construct(private LiggoIdClient $client) {}

    /**
     * Confere o token e devolve as claims. Lança LiggoIdException (invalid_token) se não valer.
     * Se o JWKS não puder ser buscado, a LiggoIdException do cliente segue adiante.
     */
    public function verify(string $jwt): VerifiedToken
    {
        $keys = $this->keys();

        if (! array_key_exists((string) $this->keyId($jwt), $keys)) {
            Cache::forget(self::CACHE_KEY);
            $keys = $this->keys();
        }

        try {
            // O JWT::decode só preenche o cabeçalho num stdClass já criado.
            $headers = new stdClass;
            $claims = JWT::decode($jwt, $keys, $headers);
        } catch (Throwable) {
            throw $this->invalid();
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
     * Chaves do JWKS (em cache), indexadas pelo kid.
     *
     * @return array<string, Key>
     */
    private function keys(): array
    {
        $jwks = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => $this->client->jwks());

        try {
            return JWK::parseKeySet($jwks, 'RS256');
        } catch (Throwable) {
            Cache::forget(self::CACHE_KEY);

            throw $this->invalid();
        }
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
