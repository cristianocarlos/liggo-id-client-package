# liggo/id-client

Tudo o que um produto Liggo (Sendo, Voko, Noto, Mono) faz com a API do Liggo ID, num pacote só, com o backend Laravel e as telas Inertia/React:

- login: senha, código do 2FA, configuração do 2FA no primeiro login, escolha da conta, renovação do token e sair;
- "Esqueci minha senha" (o pedido do link; a nova senha é criada na gestão da conta do Liggo ID, onde o link abre);
- Meu perfil: nome, troca de e-mail (o pedido, o reenvio e o cancelamento; o link de confirmação abre na gestão da conta do Liggo ID) e troca de senha;
- conferência do access token pelo JWKS, escopos por tela (`liggo.scope`) e `authorize` nas ações sensíveis.

As decisões estão no ADR 0004 do Sendo (`../../sendo/web/docs/adr/0004-liggo-id-no-pacote-id-client.md`), que foi o primeiro produto.

## Requisitos do produto

Laravel 13, Inertia v3 com React 19, TypeScript, Tailwind v4 e Wayfinder (com o alias `@` para `resources/js`), como o Sendo. Espaçamentos no grid de 4px, abaixo de 8px livre (ADR 0014 do Sendo e 0032 do Liggo ID).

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
   laravel({
       // ...
       fonts: [
           // ...
           // Nome do produto no painel do login (a fonte do logo; ADR 0041 do id/web).
           bunny('Gabarito', { weights: [600] }),
       ],
   }),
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

   configureLiggoId({
       productName: 'Voko',
       // Frase embaixo do nome, no painel do login (opcional).
       productTagline: 'As conversas com os seus clientes no WhatsApp, num lugar só.',
       profileAvatar: (name) => <Avatar name={name} />,
   });

   createInertiaApp({
       resolve: (name) => pages[`./pages/${name}.tsx`]() as never,
       layout: (name) => (name.startsWith('liggo-id/auth/') ? AuthLayout : AppLayout),
       // ...
   });
   ```

   O `AuthLayout` do produto embrulha o do pacote com a marca: `<LiggoIdAuthLayout brand={<><Logo /> Liggo Voko</>}>`. A marca vai sem cor própria (`currentColor`): fica branca no painel na cor do produto (ADR 0041 do id/web). O Meu perfil e o 403 abrem no layout interno do produto, que usa `@liggo-id/components/FlashNotice` e as rotas `@/routes/liggo-id` (`logout`, `profile.edit`).

7. Tipos: o `SharedProps` do produto estende `LiggoIdSharedProps` (`@liggo-id/types`), e o `InertiaConfig` declara `flashDataType: { info?: string; error?: string }`.

8. `resources/css/app.css`:

   ```css
   @import 'tailwindcss';
   @import '../../vendor/liggo/id-client/resources/css/theme.css';
   @source '../../vendor/liggo/id-client/resources/js';

   /* A escala da cor do produto (ADR 0040 do id/web): os papéis de clique, seleção, foco, marca e gráfico saem dela. */
   :root {
       --produto-50: #...;
       /* ... */
       --produto-900: #...;
       /* Só em produto de cor clara (laranja, verde, mostarda): */
       /* --sobre-marca: var(--tinta-900); */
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
- JWKS: só um JWKS com chaves RSA vai para o cache e vira o último bom. Qualquer resposta ruim da busca (API fora do ar, 403 ou 404, página de proxy, JSON sem chaves) usa o último bom, que fica um minuto no cache antes de tentar de novo e vale até duas horas depois da última busca boa; sem ele, é falha passageira (503). Nunca desloga por causa do JWKS.
- Troca de chave de emergência no Liggo ID: depois de tirar a chave vazada do JWKS da API, rode `php artisan liggo-id:forget-jwks` em cada produto (reiniciar não limpa o cache no banco).
- O cliente HTTP não segue redirecionamento: um 3xx da API é resposta inesperada (passageira) e fica no log, para a senha e o `client_secret` não irem a outro host.
- Falhas de conexão ficam no log (`warning`) com o endereço e se a conexão chegou a ser aberta, nunca com o corpo (tokens e senhas).
- O `VerifiedToken` fica no container só durante a requisição.

## Identidade da pessoa

Identifique a pessoa pelo `sub` do token (e a conta pelo `account_id`), nunca pelo `email`: o e-mail pode mudar pelo Meu perfil, e o `email` do token só muda no próximo refresh (até 15 minutos).

## O que fica no produto

Marca, cor de destaque, fontes, favicon, título, o layout interno (menu, lateral), o tema claro/escuro (ADR 0011 do Sendo) e as telas do próprio produto. Ações sensíveis conferem o escopo na hora com `LiggoIdClient::authorize()`.

## API do produto chamada pelo cliente

Quando o sistema do cliente chama a API de um produto (ex.: a Sendo API), ele se identifica com a **chave de integração da conta** naquele produto (`lgc_…` e `lgcs_…`), que o gestor gera na tela Produtos da gestão da conta (ADR 0019 do /web). A API do produto pergunta ao Liggo ID de que conta ela é:

```php
$account = app(\Liggo\IdClient\LiggoIdClient::class)->verifyIntegrationKey($clientId, $clientSecret);   // ['id' => 1, 'name' => '…']
```

Só vale para o próprio produto (o das credenciais `LIGGO_ID_CLIENT_*`), com a conta contratando e não suspensa; senão, `LiggoIdException` com `error = invalid_integration_key` (401). Falha passageira (`isTransient()`): o Liggo ID não respondeu. A API do produto pode guardar o resultado por pouco tempo, para não perguntar a cada chamada. Nos testes, `fakeIntegrationKey($accountId, $accountName)` do `FakeLiggoId` devolve uma chave que a API de mentira aceita.

Uma API só de backend usa só o `LiggoIdClient` e o `FakeLiggoId`: sem `LiggoId::routes()`, sem as telas e sem o Vite.

## Report de uso por ciclo encerrado

Produto vendido por pacote (Sendo, Voko, Noto; ADR 0017 do /web) informa o consumo de cada ciclo que terminou (ADRs 0012 e 0013 da API), com as credenciais do produto: pergunta os ciclos sem report e manda o consumo de cada um.

```php
$client = app(\Liggo\IdClient\LiggoIdClient::class);
$cycles = $client->unreportedCycles('2026-12-20');
// [['account_id' => 1, 'cycle' => ['start' => '2026-11-15', 'end' => '2026-12-15'],
//   'package' => ['quota' => 20000, 'price' => '490.00', 'on_demand_price' => '0.0350', 'credit_costs' => ['marketing' => '1.0000', 'transactional' => '0.2500']]], …]

$results = $client->reportUsage([
    ['account_id' => 1, 'start' => '2026-11-15', 'quantity' => 21350],
    ['account_id' => 2, 'start' => '2026-11-20', 'quantity' => 0],
]);
// [['account_id' => 1, 'cycle' => ['start' => '2026-11-15'], 'status' => 'created', 'quantity' => '21350.0000'], ['account_id' => 2, …]]
```

`unreportedCycles($until)` devolve os ciclos que terminaram até o dia (`end <= until`, `end` exclusivo) e ainda não têm report, do mais antigo, até 500; o dia não pode ser depois de hoje no fuso de São Paulo. Cada ciclo vem em `cycle` (`start`, `end`), ao lado do pacote que valia nele (`package`, com os créditos por tipo de consumo em `credit_costs`, ver abaixo), no formato de todas as respostas (ADR 0018 da API). Conte o consumo do ciclo com esses créditos, e não com os do pacote de hoje, e mande o `cycle.start` como `start` no `reportUsage`. Reporte todos, os sem consumo com `0`, e pergunte de novo até a lista vir vazia ou nenhum ciclo da página ser gravado (um ciclo recusado continua na lista).

No `reportUsage`, a quantidade é em créditos, inteira ou com até 4 casas (`0.25`), e volta no resultado em texto com 4 casas (`"0.2500"`); o que vale um crédito (ex.: lead cadastrado no ciclo) é do produto. `details` é opcional. Até 500 ciclos por chamada, o tamanho da página da lista; mandar de novo não tem efeito (`unchanged`), e outro consumo troca o anterior (`updated`). A recusa de um ciclo (`rejected`, com `unknown_cycle` ou `cycle_not_ended`) sai no resultado dele, não como exceção; lote recusado inteiro (422, `not_package_product` 403) ou falha viram `LiggoIdException`. Chame por um agendador, nunca no caminho de uma ação da pessoa. Nos testes, `fakeUnreportedCycles($cycles, $failure)` e `fakeUsageReport($rejected, $failure)` do `FakeLiggoId`: o ciclo reportado sai da lista de mentira. As chamadas ficam em `fakeUnreportedCyclesCalls()` e `fakeUsageReportCalls()`.

## Pacote e ciclo de hoje da conta

Para mostrar na tela quanto a conta já usou do pacote no ciclo, o produto consulta a quota e o ciclo de hoje (ADRs 0014 e 0012 da API); o consumo ele conta sozinho:

```php
$package = app(\Liggo\IdClient\LiggoIdClient::class)->package($accountId);
// ['cycle' => ['start' => '2026-12-15', 'end' => '2027-01-15'],
//  'package' => ['quota' => 20000, 'price' => '490.00', 'on_demand_price' => '0.0350', 'credit_costs' => ['marketing' => '1.0000', 'transactional' => '0.2500']]]
// ou null se a conta não contrata hoje
```

`cycle.end` é exclusivo: é o dia da renovação. O prazo de resposta é curto (3 s), porque a consulta roda na montagem da tela; guarde a resposta num cache curto, inclusive o `null` e a falha. Produto vendido por licença (`not_package_product` 403), resposta sem o ciclo ou falha viram `LiggoIdException`. Nos testes, `fakePackage($accountId, $quota, $failure, $cycle, $creditCosts)` do `FakeLiggoId` (`$quota` null = sem pacote; sem `$cycle`, o mês do calendário de hoje; sem `$creditCosts`, `{}`).

## Consumo parcial do ciclo em curso

Para o Painel do Ward avisar que um pacote vai estourar, o produto manda uma vez por dia quanto cada conta já consumiu no ciclo em curso (ADR 0017 da API do Liggo ID):

```php
$cycles = $client->openCycles();
$results = $client->reportPartialUsage([
    ['account_id' => 42, 'start' => '2026-12-15', 'quantity' => 1200.25],
]);
```

`openCycles()` devolve os ciclos em curso que ainda não receberam o parcial de hoje, até 500, cada um com o `cycle` e o `package` dele, como `unreportedCycles`; quem recebe sai da lista até o dia seguinte, então mande e pergunte de novo até a lista vir vazia ou nenhum ciclo da página ser gravado. No `reportPartialUsage`, a quantidade segue as regras do `reportUsage`, sem `details`; o resultado é `recorded` ou `rejected` (`unknown_cycle`, `cycle_ended`). Só o último envio vale, e o parcial não entra na cobrança: o consumo do ciclo continua indo pelo `reportUsage` depois do fim. Nos testes, `fakeOpenCycles($cycles, $failure)` do `FakeLiggoId`; as chamadas ficam em `fakePartialUsageCalls()`.

## Créditos por tipo de consumo

Cada pacote diz quantos créditos gasta cada tipo de consumo (ADR 0034 do /web do Liggo ID), no `credit_costs` do `package()` e de cada ciclo do `unreportedCycles()`: as chaves são os valores do enum `Liggo\IdClient\UsageType` (`marketing`, mensagens de marketing e e-mail marketing; `transactional`, e-mail transacional; `utility`, mensagem de utilidade), e os valores, créditos em texto com 4 casas (`"0.2500"`). Faça a conta com `bcmath`, nunca com `float`. Tipo que o pacote não usa não vem; o objeto vazio é o pacote que não diferencia tipos. O Liggo ID só recebe o total em créditos no `reportUsage`; como contar cada tipo é do produto.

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
resources/css/theme.css paleta da Liggo e papéis (bg-superficie, text-texto, bg-acao…)
```
