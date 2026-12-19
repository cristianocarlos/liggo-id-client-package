<?php

namespace Liggo\IdClient;

use RuntimeException;

/**
 * A API aceitou o pedido e devolveu um par de tokens novo (troca de senha), mas ele não pôde ser guardado: o access
 * token não passou na conferência. O refresh token antigo já não vale; quem pegar esta exceção encerra os tokens novos
 * na API e tira a pessoa do login, com o aviso.
 */
class TokensNotStoredException extends RuntimeException
{
    public function __construct(public readonly LoginStep $step, LiggoIdException $previous)
    {
        parent::__construct($previous->getMessage(), 0, $previous);
    }

    /**
     * Access token devolvido pela API.
     */
    public function accessToken(): string
    {
        return (string) ($this->step->tokens['access_token'] ?? '');
    }

    /**
     * Refresh token devolvido pela API.
     */
    public function refreshToken(): string
    {
        return (string) ($this->step->tokens['refresh_token'] ?? '');
    }
}
