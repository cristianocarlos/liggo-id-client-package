<?php

namespace Liggo\IdClient;

use Carbon\CarbonImmutable;

/**
 * Claims de um access token já conferido (assinatura, typ, iss, aud e exp).
 */
final readonly class VerifiedToken
{
    /**
     * @param  string  $userId  Pessoa no Liggo ID (sub).
     * @param  list<string>  $scopes  Escopos que o token carrega.
     */
    public function __construct(
        public string $userId,
        public string $name,
        public string $email,
        public int $accountId,
        public string $roleName,
        public array $scopes,
        public CarbonImmutable $expiresAt,
    ) {}

    /**
     * O token tem todos os escopos pedidos.
     */
    public function hasScopes(string ...$scopes): bool
    {
        return array_diff($scopes, $this->scopes) === [];
    }
}
