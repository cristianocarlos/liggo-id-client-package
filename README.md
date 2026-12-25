# liggo/id-client

Tudo o que um produto Liggo (Sendo, Voko, Emisio, Mono) faz com a API do Liggo ID, num pacote só, com o backend Laravel e as telas Inertia/React:

- login: senha, código do 2FA, configuração do 2FA no primeiro login, escolha da conta, renovação do token e sair;
- "Esqueci minha senha" (o pedido do link; a nova senha é criada na gestão da conta do Liggo ID, onde o link abre);
- Meu perfil: nome, troca de e-mail (o pedido, o reenvio e o cancelamento; o link de confirmação abre na gestão da conta do Liggo ID) e troca de senha;
- conferência do access token pelo JWKS, escopos por tela (`liggo.scope`) e `authorize` nas ações sensíveis.

As decisões estão no ADR 0004 do Sendo (`../../sendo/web/docs/adr/0004-liggo-id-no-pacote-id-client.md`), que foi o primeiro produto.

## Requisitos do produto

Laravel 13, Inertia v3 com React 19, TypeScript, Tailwind v4 e Wayfinder (com o alias `@` para `resources/js`), como o Sendo. Espaçamentos no grid de 4px, abaixo de 8px livre (ADR 0024 do Sendo e 0027 do Liggo ID).

## Instalar num produto

1. Composer (no desenvolvimento, o pacote ao lado, por link simbólico):

   ```bash
   composer config repositories.liggo-id-client '{"type": "path", "url": "../id/client-package", "options": {"symlink": true}}'
   composer require "liggo/id-client:*@dev"
   ```

2. `.env`: `LIGGO_ID_API_URL`, `LIGGO_ID_CLIENT_ID`, `LIGGO_ID_CLIENT_SECRET`, `LIGGO_ID_PRODUCT_ID` e `LIGGO_ID_ISSUER` (config `liggo-id`; `php artisan vendor:publish --tag=liggo-id-config` copia o arquivo, se precisar mudar o `home_route`). O `LIGGO_ID_PRODUCT_ID` não tem padrão: sem ele, sem o `client_id` ou sem o segredo, a primeira chamada à API (ou conferência de token) falha com a lista do que falta. Em produção, o `LIGGO_ID_ISSUER` precisa ser o endereço público da API em `https://` (ex.: `https://id-api.liggo.pro`): fora disso, a conferência de token falha dizendo qual variável corrigir.

   Opcionais (ADR 0006 do Sendo):
   - `LIGGO_ID_ALLOW_HTTP_HOSTS`: em produção a API só vale por `https://`; aqui vão os hosts de rede privada que podem ficar em `http://` (ex.: `liggo-id-api.railway.internal`).
   - `LIGGO_ID_LEEWAY` (60): folga, em segundos, na conferência de `exp`, `nbf` e `iat` do token.
   - `LIGGO_ID_THROTTLE_LOGIN` (20), `LIGGO_ID_THROTTLE_FORGOT_PASSWORD` (5) e `LIGGO_ID_THROTTLE_PROFILE` (20): envios por minuto nas rotas do pacote, por IP e e-mail (login e "Esqueci minha senha") ou por IP e sessão (passos do login e Meu perfil), com um teto por IP de 10 vezes o valor.

   O produto precisa de proxies confiáveis certos (o `user_ip` é o `$request->ip()`), sessão cifrada (`SESSION_ENCRYPT=true`) e, com mais de uma réplica, sessão e cache compartilhados (no banco ou no Redis): a renovação do login e a troca de senha rodam sob uma trava no cache, e o login renovado fica no cache, cifrado, pelo tempo de vida da sessão.

3. `routes/web.php`:

   ```php
   use Liggo\IdClient\LiggoId;

   LiggoId::routes();

   Route::middleware('liggo.auth')->group(function (): void {
       Route::get('/', HomeController::class)->name('home');   // a rota do config liggo-id.home_route
       Route::get('leads', ...)->middleware('liggo.scope:leads:read');
   });
   ```

4. `HandleInertiaRequests::share()`: `'auth' => fn (): ?array => app(\Liggo\IdClient\Inertia\SharedAuth::class)->toArray()`.

5. `vite.config.ts`:

   ```ts
   resolve: {
       alias: { '@liggo-id': fileURLToPath(new URL('./vendor/liggo/id-client/resources/js', import.meta.url)) },
       preserveSymlinks: true,
   },
   ```

   `tsconfig.json`: `"preserveSymlinks": true`, o caminho `"@liggo-id/*": ["./vendor/liggo/id-client/resources/js/*"]` e `vendor/liggo/id-client/resources/js/**/*.ts(x)` no `include`.

6. `app.tsx`:

   ```tsx
   import { configureLiggoId } from '@liggo-id/options';
   import { liggoIdPages } from '@liggo-id/pages';

   // Sem eager: cada tela é um pedaço do build, baixado quando abre (o liggoIdPages também é sem eager).
   const pages = { ...import.meta.glob('./pages/**/*.tsx'), ...liggoIdPages };

   configureLiggoId({ productName: 'Voko', profileAvatar: (name) => <Avatar name={name} /> });

   createInertiaApp({
       resolve: (name) => pages[`./pages/${name}.tsx`]() as never,
       layout: (name) => (name.startsWith('liggo-id/auth/') ? AuthLayout : AppLayout),
       // ...
   });
   ```

   O `AuthLayout` do produto embrulha o do pacote com a marca: `<LiggoIdAuthLayout brand={<><Logo /> Liggo Voko</>}>`. O Meu perfil e o 403 abrem no layout interno do produto, que usa `@liggo-id/components/FlashNotice` e as rotas `@/routes/liggo-id` (`logout`, `profile.edit`).

7. Tipos: o `SharedProps` do produto estende `LiggoIdSharedProps` (`@liggo-id/types`), e o `InertiaConfig` declara `flashDataType: { info?: string; error?: string }`.

8. `resources/css/app.css`:

   ```css
   @import 'tailwindcss';
   @import '../../vendor/liggo/id-client/resources/css/theme.css';
   @source '../../vendor/liggo/id-client/resources/js';

   :root {
       --car: light-dark(#..., #...);      /* destaque do produto */
       --car-ink: light-dark(#..., #...);
       --tint: light-dark(#..., #...);
       --soft: light-dark(#..., #...);
   }
   ```

9. Liggo ID (tela Produtos do `/web`): cadastrar a "URL do produto" (`https://<produto>/login`). Os links de nova senha e de confirmação do novo e-mail abrem na gestão da conta do Liggo ID, que depois lista os produtos da pessoa com esse endereço; o produto não tem página para eles.

## Endereços reservados

O produto não pode criar rotas com estes endereços (as dele, carregadas depois, esconderiam as do pacote sem erro).

| Endereço | Rota | Para quê |
|----------|------|----------|
| `GET/POST /login` | `liggo-id.login`, `liggo-id.login.store` | e-mail e senha |
| `GET/POST /login/two-factor` | `liggo-id.two-factor(.store)` | código do 2FA |
| `GET/POST /login/two-factor/email`, `POST /login/two-factor/email/resend` | `liggo-id.two-factor.email(.store/.resend)` | código enviado ao e-mail antes do primeiro cadastro do 2FA |
| `GET/POST /login/two-factor/setup` | `liggo-id.two-factor.setup(.store)` | configuração do 2FA |
| `GET/POST /login/account` | `liggo-id.account.choose(.store)` | escolha da conta |
| `GET/POST /login/forgot-password` | `liggo-id.password.request`, `liggo-id.password.email` | "Esqueci minha senha" |
| `GET/PUT /profile` | `liggo-id.profile.edit`, `liggo-id.profile.update` | Meu perfil e o nome |
| `PUT /profile/password` | `liggo-id.profile.password.update` | troca de senha |
| `POST/DELETE /profile/email`, `POST /profile/email/resend` | `liggo-id.profile.email.*` | troca de e-mail |
| `POST /logout` | `liggo-id.logout` | sair (fora do `liggo.auth`: sai mesmo com a API fora do ar) |

## Quando a API falha

- Recusa do login (refresh recusado, token inválido): o `liggo.auth` tira a pessoa do login e volta à tela de login com o aviso.
- Falha passageira (API fora do ar, 429, 5xx, resposta de sucesso sem o corpo esperado): segue com o token atual enquanto ele valer; sem token válido para seguir (ou sem o JWKS para conferi-lo), responde 503 com o aviso, sem tirar a pessoa do login.
- JWKS: só um JWKS com chaves RSA vai para o cache e vira o último bom. Qualquer resposta ruim da busca (API fora do ar, 403 ou 404, página de proxy, JSON sem chaves) usa o último bom, que fica um minuto no cache antes de tentar de novo; sem ele, é falha passageira (503). Nunca desloga por causa do JWKS.
- Falhas de conexão ficam no log (`warning`) com o endereço e se a conexão chegou a ser aberta, nunca com o corpo (tokens e senhas).
- O `VerifiedToken` fica no container só durante a requisição.

## Identidade da pessoa

Identifique a pessoa pelo `sub` do token (e a conta pelo `account_id`), nunca pelo `email`: o e-mail pode mudar pelo Meu perfil, e o `email` do token só muda no próximo refresh (até 15 minutos).

## O que fica no produto

Marca, cor de destaque, fontes, favicon, título, o layout interno (menu, lateral), o tema claro/escuro (ADR 0008 do Sendo) e as telas do próprio produto. Ações sensíveis conferem o escopo na hora com `LiggoIdClient::authorize()`.

## API do produto chamada pelo cliente

Quando o sistema do cliente chama a API de um produto (ex.: a Sendo API), ele se identifica com a **chave de integração da conta** naquele produto (`lgc_…` e `lgcs_…`), que o gestor gera na tela Produtos da gestão da conta (ADR 0018 do /web). A API do produto pergunta ao Liggo ID de que conta ela é:

```php
$account = app(\Liggo\IdClient\LiggoIdClient::class)->verifyIntegrationKey($clientId, $clientSecret);   // ['id' => 1, 'name' => '…']
```

Só vale para o próprio produto (o das credenciais `LIGGO_ID_CLIENT_*`), com a conta contratando e não suspensa; senão, `LiggoIdException` com `error = invalid_integration_key` (401). Falha passageira (`isTransient()`): o Liggo ID não respondeu. A API do produto pode guardar o resultado por pouco tempo, para não perguntar a cada chamada. Nos testes, `fakeIntegrationKey($accountId, $accountName)` do `FakeLiggoId` devolve uma chave que a API de mentira aceita.

Uma API só de backend usa só o `LiggoIdClient` e o `FakeLiggoId`: sem `LiggoId::routes()`, sem as telas e sem o Vite.

## Report diário de uso

Produto vendido por pacote (Sendo, Voko, Emisio; ADR 0016 do /web) informa, depois da meia-noite, quanto cada conta consumiu no dia anterior (ADR 0014 da API), com as credenciais do produto:

```php
$results = app(\Liggo\IdClient\LiggoIdClient::class)->reportUsage('2026-12-21', [1 => 120, 2 => 35.25]);
// [['account_id' => 1, 'status' => 'created', 'quantity' => '120.0000'], ['account_id' => 2, 'status' => 'rejected', 'quantity' => '35.2500', 'error' => 'no_package', 'message' => '…']]
```

A quantidade é em créditos, inteira ou com até 4 casas (`0.25`), e volta no resultado em texto com 4 casas (`"0.2500"`); o que vale um crédito (ex.: lead único no ciclo) é do produto. A API só aceita o dia anterior no fuso de São Paulo, até 1000 contas por chamada; mandar o mesmo dia de novo não grava duas vezes (`unchanged`, ou `updated` se a quantidade mudou). A recusa de uma conta (`rejected`) sai no resultado dela, não como exceção; lote recusado inteiro (422, `not_package_product` 403) ou falha viram `LiggoIdException`. Chame por um agendador, nunca no caminho de uma ação da pessoa. Nos testes, `fakeUsageReport($rejected, $failure)` do `FakeLiggoId` e `fakeUsageReportCalls()`.

## Pacote e ciclo de hoje da conta

Para mostrar na tela quanto a conta já usou do pacote no ciclo, o produto consulta a quota e o ciclo de hoje (ADRs 0015 e 0016 da API); o consumo ele conta sozinho:

```php
$package = app(\Liggo\IdClient\LiggoIdClient::class)->package($accountId);
// ['quota' => 20000, 'price' => '490.00', 'on_demand_price' => '0.0350', 'cycle' => ['start' => '2026-12-15', 'end' => '2027-01-15']]
// ou null se a conta não contrata hoje
```

`end` é exclusivo: é o dia da renovação. O prazo de resposta é curto (3 s), porque a consulta roda na montagem da tela; guarde a resposta num cache curto, inclusive o `null` e a falha. Produto vendido por licença (`not_package_product` 403), resposta sem o ciclo ou falha viram `LiggoIdException`. Nos testes, `fakePackage($accountId, $quota, $failure, $cycle)` do `FakeLiggoId` (`$quota` null = sem pacote; sem `$cycle`, o mês do calendário de hoje).

## Ciclos das contas num dia

Para deduplicar o consumo pelo ciclo de cada conta (no Sendo, um lead conta uma vez por ciclo), o produto pergunta o ciclo de um lote de contas num dia (ADR 0016 da API):

```php
$cycles = app(\Liggo\IdClient\LiggoIdClient::class)->cycles('2026-12-20', [7, 9, 11]);
// [
//   7 => ['cycle' => ['start' => '2026-12-15', 'end' => '2027-01-15'], 'window' => ['start' => '2026-12-15', 'end' => '2027-01-15']],
//   9 => ['cycle' => null, 'window' => ['start' => '2026-11-30', 'end' => '2026-12-30']],
//   11 => ['cycle' => null, 'window' => null],
// ]
```

Por `account_id`, na ordem enviada. `cycle` é `null` para a conta que não contratava no dia (ou cuja assinatura cancelada já tinha terminado). `window` é onde o produto deduplica o consumo: o ciclo, ou, para quem deixou de contratar e ainda consome, a janela mensal no ritmo do último ciclo que a conta teve; `null` se ela nunca teve ciclo até o dia. Se a renovação do Liggo ID ainda não rodou, vem o ciclo seguinte projetado, o mesmo que a renovação vai gravar. O dia não pode ser depois de hoje no fuso de São Paulo; até 1000 contas por chamada, cada uma uma vez só. Lote recusado (422, `not_package_product` 403) ou falha viram `LiggoIdException`. Nos testes, `fakeCycles($cycles, $failure, $windows)` do `FakeLiggoId` (conta fora de `$cycles` vem sem ciclo, com a janela de `$windows` ou `null`) e `fakeCyclesCalls()`.

## Testes do produto

```php
use Liggo\IdClient\Testing\FakeLiggoId;

trait FakeSendo
{
    use FakeLiggoId;

    protected function fakeLiggoIdScopes(): array
    {
        return ['campaigns:read', 'leads:read'];
    }
}
```

O trait sobe a API de mentira em `http://id-api.liggo-pro.test` (JWKS, tokens assinados com um par RSA de teste, `Http::fake`). O `phpunit.xml` do produto põe `LIGGO_ID_API_URL` e `LIGGO_ID_ISSUER` em `http://id-api.liggo-pro.test`, `LIGGO_ID_PRODUCT_ID` em `1` e um valor qualquer em `LIGGO_ID_CLIENT_ID` e `LIGGO_ID_CLIENT_SECRET` (sem eles, o pacote falha com o que falta).

## Produção

Tudo o que falta para levar o pacote a produção (commit e tag, versão fixada e `vcs` nos produtos, variáveis) fica em `docs/producao.md`, o lugar único das pendências de produção.

## Estrutura

```
src/                    Liggo\IdClient: LiggoIdClient, AccessTokenVerifier, LiggoSession, LoginRenewal, LiggoId (rotas)
src/Http/               controllers (Auth, Profile), middlewares e FormRequests
src/Inertia/SharedAuth  prop compartilhada auth
src/Testing/FakeLiggoId API de mentira para os testes dos produtos
routes/liggo-id.php     rotas, carregadas por LiggoId::routes()
config/liggo-id.php     API, credenciais do produto e home_route
resources/js/           páginas liggo-id/*, AuthLayout, componentes dos formulários, options, types
resources/css/theme.css base de cores comum
```
