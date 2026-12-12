<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Liggo ID
    |--------------------------------------------------------------------------
    |
    | API do Liggo ID, onde o produto faz o login (senha, 2FA, escolha da conta,
    | refresh e logout), o "Esqueci minha senha" e o Meu perfil, e de onde lê o
    | JWKS para conferir o access token.
    | O client_id e o segredo são os do produto, gerados na tela Produtos do
    | Liggo ID.
    |
    */

    'api_url' => rtrim((string) env('LIGGO_ID_API_URL', 'http://apid.liggo-pro.test'), '/'),
    'client_id' => env('LIGGO_ID_CLIENT_ID'),
    'client_secret' => env('LIGGO_ID_CLIENT_SECRET'),
    'product_id' => (int) env('LIGGO_ID_PRODUCT_ID', 1),
    // Valor esperado na claim iss do access token.
    'issuer' => env('LIGGO_ID_ISSUER', 'http://apid.liggo-pro.test'),

    // Rota de início do produto: para onde a pessoa vai depois de entrar e o "voltar" das telas do pacote.
    'home_route' => 'home',

];
