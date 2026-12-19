<?php

namespace Liggo\IdClient;

use RuntimeException;

/**
 * Ponto de entrada do pacote no produto: as rotas do Liggo ID e a rota de início do produto.
 */
class LiggoId
{
    /**
     * Registra as rotas do Liggo ID (login, 2FA, escolha da conta, o pedido do "Esqueci minha senha", Meu perfil e sair),
     * com nomes liggo-id.*. A nova senha e a confirmação do novo e-mail não têm rota: os links dos e-mails abrem na
     * gestão da conta do Liggo ID. Chame no routes/web.php do produto, dentro do grupo web.
     */
    public static function routes(): void
    {
        require __DIR__.'/../routes/liggo-id.php';
    }

    /**
     * Falha cedo, com o que falta, se as credenciais do produto não estão configuradas: sem elas, toda chamada à API
     * seria recusada e todo token, dado como inválido, sem dizer o motivo.
     *
     * @throws RuntimeException
     */
    public static function ensureConfigured(): void
    {
        $missing = array_keys(array_filter([
            'LIGGO_ID_CLIENT_ID' => config('liggo-id.client_id'),
            'LIGGO_ID_CLIENT_SECRET' => config('liggo-id.client_secret'),
            'LIGGO_ID_PRODUCT_ID' => config('liggo-id.product_id'),
        ], fn (mixed $value): bool => $value === null || $value === '' || $value === 0));

        if ($missing !== []) {
            throw new RuntimeException('Liggo ID sem configuração: preencha '.implode(', ', $missing).' (config liggo-id, valores da tela Produtos do Liggo ID).');
        }
    }

    /**
     * Nome da rota de início do produto, para onde a pessoa vai depois de entrar (config liggo-id.home_route).
     */
    public static function homeRoute(): string
    {
        return (string) config('liggo-id.home_route', 'home');
    }
}
