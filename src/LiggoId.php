<?php

namespace Liggo\IdClient;

/**
 * Ponto de entrada do pacote no produto: as rotas do Liggo ID e a rota de início do produto.
 */
class LiggoId
{
    /**
     * Registra as rotas do Liggo ID (login, 2FA, escolha da conta, "Esqueci minha senha", nova senha, confirmação do
     * novo e-mail, Meu perfil e sair), com nomes liggo-id.*. Chame no routes/web.php do produto, dentro do grupo web.
     */
    public static function routes(): void
    {
        require __DIR__.'/../routes/liggo-id.php';
    }

    /**
     * Nome da rota de início do produto, para onde a pessoa vai depois de entrar (config liggo-id.home_route).
     */
    public static function homeRoute(): string
    {
        return (string) config('liggo-id.home_route', 'home');
    }
}
