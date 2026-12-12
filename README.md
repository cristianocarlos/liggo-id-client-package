# liggo/id-client

Tudo o que um produto Liggo (Sendo, Voko, Emisio, Mono) faz com a API do Liggo ID, num pacote só, com o backend Laravel e as telas Inertia/React:

- login: senha, código do 2FA, configuração do 2FA no primeiro login, escolha da conta, renovação do token e sair;
- "Esqueci minha senha" e a nova senha pelo link do e-mail;
- aceite do convite de quem não administra a conta, criando a senha de quem ainda não tem login;
- Meu perfil: nome, troca de e-mail (confirmada pelo link) e troca de senha;
- conferência do access token pelo JWKS, escopos por tela (`liggo.scope`) e `authorize` nas ações sensíveis.

As decisões estão no ADR 0010 do Sendo (`../../sendo/docs/adr/0010-liggo-id-num-pacote-comum.md`), que foi o primeiro produto.

## Requisitos do produto

Laravel 13, Inertia v3 com React 19, TypeScript, Tailwind v4 e Wayfinder (com o alias `@` para `resources/js`), como o Sendo.

## Instalar num produto

1. Composer (no desenvolvimento, o pacote ao lado, por link simbólico):

   ```bash
   composer config repositories.liggo-id-client '{"type": "path", "url": "../id/client-package", "options": {"symlink": true}}'
   composer require "liggo/id-client:*@dev"
   ```

2. `.env`: `LIGGO_ID_API_URL`, `LIGGO_ID_CLIENT_ID`, `LIGGO_ID_CLIENT_SECRET`, `LIGGO_ID_PRODUCT_ID` e `LIGGO_ID_ISSUER` (config `liggo-id`; `php artisan vendor:publish --tag=liggo-id-config` copia o arquivo, se precisar mudar o `home_route`).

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

   const pages = { ...import.meta.glob('./pages/**/*.tsx', { eager: true }), ...liggoIdPages };

   configureLiggoId({ productName: 'Voko', profileAvatar: (name) => <Avatar name={name} /> });

   createInertiaApp({
       resolve: (name) => pages[`./pages/${name}.tsx`] as never,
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

9. Liggo ID (tela Produtos do `/web`): cadastrar `https://<produto>/reset-password`, `https://<produto>/confirm-email` e `https://<produto>/invitation` no produto.

## Endereços reservados

O produto não pode criar rotas com estes endereços (as dele, carregadas depois, esconderiam as do pacote sem erro). `/reset-password`, `/confirm-email` e `/invitation` estão cadastrados no Liggo ID e não mudam.

| Endereço | Rota | Para quê |
|----------|------|----------|
| `GET/POST /login` | `liggo-id.login`, `liggo-id.login.store` | e-mail e senha |
| `GET/POST /login/two-factor` | `liggo-id.two-factor(.store)` | código do 2FA |
| `GET/POST /login/two-factor/setup` | `liggo-id.two-factor.setup(.store)` | configuração do 2FA |
| `GET/POST /login/account` | `liggo-id.account.choose(.store)` | escolha da conta |
| `GET/POST /login/forgot-password` | `liggo-id.password.request`, `liggo-id.password.email` | "Esqueci minha senha" |
| `GET/POST /reset-password/{token}` | `liggo-id.password.reset`, `liggo-id.password.update` | nova senha pelo link |
| `GET/POST /confirm-email/{token}` | `liggo-id.email-change.show`, `liggo-id.email-change.confirm` | confirmação do novo e-mail |
| `GET/POST /invitation/{token}` | `liggo-id.invitation.show`, `liggo-id.invitation.accept` | aceite do convite (com ou sem login) |
| `GET/PUT /profile` | `liggo-id.profile.edit`, `liggo-id.profile.update` | Meu perfil e o nome |
| `PUT /profile/password` | `liggo-id.profile.password.update` | troca de senha |
| `POST/DELETE /profile/email`, `POST /profile/email/resend` | `liggo-id.profile.email.*` | troca de e-mail |
| `POST /logout` | `liggo-id.logout` | sair |

## O que fica no produto

Marca, cor de destaque, fontes, favicon, título, o layout interno (menu, lateral), o tema claro/escuro (ADR 0009 do Sendo) e as telas do próprio produto. Ações sensíveis conferem o escopo na hora com `LiggoIdClient::authorize()`.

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

O trait sobe a API de mentira em `http://apid.test` (JWKS, tokens assinados com um par RSA de teste, `Http::fake`). O `phpunit.xml` do produto põe `LIGGO_ID_API_URL` e `LIGGO_ID_ISSUER` em `http://apid.test` e `LIGGO_ID_PRODUCT_ID` em `1`.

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
