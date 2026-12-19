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

    'api_url' => rtrim((string) env('LIGGO_ID_API_URL', 'http://id-api.liggo-pro.test'), '/'),
    'client_id' => env('LIGGO_ID_CLIENT_ID'),
    'client_secret' => env('LIGGO_ID_CLIENT_SECRET'),
    // Sem padrão: um produto com o id de outro aceitaria os tokens do outro. Vazio, a primeira chamada falha com o
    // que falta (LiggoId::ensureConfigured).
    'product_id' => env('LIGGO_ID_PRODUCT_ID') === null || env('LIGGO_ID_PRODUCT_ID') === '' ? null : (int) env('LIGGO_ID_PRODUCT_ID'),
    // Valor esperado na claim iss do access token.
    'issuer' => env('LIGGO_ID_ISSUER', 'http://id-api.liggo-pro.test'),

    // Rota de início do produto: para onde a pessoa vai depois de entrar e o "voltar" das telas do pacote.
    'home_route' => 'home',

    // Em produção, a API só por https://. Hosts que podem ficar em http:// mesmo em produção, separados por vírgula:
    // só rede privada entre os serviços (ex.: liggo-id-api.railway.internal), nunca a internet. O client_secret e as
    // senhas vão nessas chamadas.
    'allow_http_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('LIGGO_ID_ALLOW_HTTP_HOSTS', ''))))),

    // Folga, em segundos, na conferência de exp, nbf e iat do access token, para relógios um pouco fora de hora.
    'leeway' => (int) env('LIGGO_ID_LEEWAY', 60),

    // Envios por minuto nas rotas do pacote, por IP e e-mail (login e "Esqueci minha senha") ou por IP e sessão (passos
    // do login e Meu perfil): muita gente atrás do mesmo IP (NAT de uma empresa) não divide o limite. Cada IP tem
    // ainda um teto de 10 vezes o valor, que protege a cota do produto na API (600 por minuto para todos) de um script.
    'throttle' => [
        'login' => (int) env('LIGGO_ID_THROTTLE_LOGIN', 20),
        'forgot_password' => (int) env('LIGGO_ID_THROTTLE_FORGOT_PASSWORD', 5),
        'profile' => (int) env('LIGGO_ID_THROTTLE_PROFILE', 20),
    ],

];
