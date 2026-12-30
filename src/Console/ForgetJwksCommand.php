<?php

namespace Liggo\IdClient\Console;

use Illuminate\Console\Command;
use Liggo\IdClient\AccessTokenVerifier;

/**
 * Troca de chave de emergência no Liggo ID: esquece o JWKS em cache e o último bom, e a próxima conferência de token
 * busca as chaves na API. Rode em cada produto logo depois de tirar a chave vazada do JWKS da API.
 */
class ForgetJwksCommand extends Command
{
    protected $signature = 'liggo-id:forget-jwks';

    protected $description = 'Esquece as chaves do Liggo ID guardadas no cache (troca de chave de emergência)';

    public function handle(): int
    {
        AccessTokenVerifier::forgetKeys();

        $this->info('Chaves do Liggo ID esquecidas: a próxima conferência de token busca o JWKS na API.');

        return self::SUCCESS;
    }
}
