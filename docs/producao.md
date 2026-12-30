# Produção

Tudo o que é preciso para levar o pacote `liggo/id-client` a produção, num lugar só. Marque [x] ao fazer. Ao surgir uma pendência nova de produção, ela entra aqui.

## Pendências antes do deploy

### Versão do pacote nos produtos (revisão de segurança, 13/12/2026)
- [ ] Fixar no `composer.json` de cada produto uma tag ou um commit do pacote no lugar de `"liggo/id-client": "*@dev"` (item 7c de `sendo/web/docs/seguranca-do-acesso.md`). O repositório ainda não tem nenhuma tag.

### Repositório do pacote no servidor (README do Sendo)
- [ ] Deixar o repositório git do pacote (`https://github.com/cristianocarlos/liggo-id-client-package.git`) acessível ao servidor de deploy e trocar, em cada produto, o repositório `path` (`../../id/client-package`) por `vcs` no Composer (README do Sendo, "Antes do deploy").

### Testes do próprio pacote (README do Sendo)
- [ ] Testes do pacote com Testbench quando entrar o segundo produto (README do Sendo). Até lá, o pacote é testado pelos testes do Sendo.

### Paleta da Liggo no theme.css (25/12/2026)
- [ ] O `theme.css` trocou as variáveis antigas (`--car`, `--ink`, `--mut`…) pelos papéis da paleta e pela escala `--produto-*`: todo produto que usa o pacote precisa da versão nova das telas e do `app.css` (no Sendo, ADR 0031) no mesmo deploy (fonte: ADR 0031 do Sendo, ADR 0037 do id/web).

### Login dos produtos em vitrine (26/12/2026)
- [ ] Nova tag do pacote com o `AuthLayout` em vitrine, os papéis `vitrine-*` e a animação no `theme.css` e o `productTagline`, fixada em cada produto no mesmo deploy da versão dele que carrega a Gabarito 600 no `vite.config.ts` e passa a marca sem cor própria (no Sendo, `resources/js/layouts/AuthLayout.tsx`) (fonte: ADR 0041 do id/web).

### Report de uso por ciclo encerrado (25/12/2026)
- [ ] Nova tag do pacote com o `LiggoIdClient::unreportedCycles` (`GET /v1/cycles/unreported`) e o `LiggoIdClient::reportUsage` por ciclo (`POST /v1/usage-report`), fixada no Sendo, que os usa no agendador (ADR 0027 do sendo/web). O `cycles()` saiu. A API do Liggo ID com os dois endpoints vai no ar antes do produto (ADRs 0012 e 0013 de lá) (fonte: pedido do usuário).

### Consumo parcial do ciclo em curso (25/12/2026)
- [ ] Nova tag do pacote com `LiggoIdClient::openCycles()` (`GET /v1/cycles/open`), `LiggoIdClient::reportPartialUsage()` (`POST /v1/partial-usage`) e o `fakeOpenCycles()` do `FakeLiggoId`, fixada no Sendo, que os usa no agendador (ADR 0030 do sendo/web). A API do Liggo ID com os dois endpoints vai no ar antes (ADR 0017 de lá) (fonte: pedido do usuário).

### Pacote ativo da conta (22/12/2026)
- [ ] `LiggoIdClient::package()` chama o `GET /v1/package` do id/api (ADR 0014 de lá): a API com ele precisa estar no ar antes do produto que usa o método (o Sendo, na lateral e no Início). Fixar nos produtos a versão do pacote que traz o método (fonte: ADR 0027 do sendo/web).

### Ciclo e pacote do dia (25/12/2026)
- [ ] `LiggoIdClient::package()` passa a exigir o `cycle` na resposta do `GET /v1/package` (ADR 0012 do id/api): a API com ele precisa estar no ar antes do produto com esta versão do pacote, senão a tela de consumo do Sendo cai em "Liggo ID indisponível". Fixar nos produtos a versão do pacote que traz o ciclo (fonte: pedido do usuário, ADR 0012 do id/api).

### Créditos por tipo de consumo (25/12/2026)
- [ ] Nova tag do pacote com o enum `UsageType` e o `credit_costs` no `package()` e no `unreportedCycles()` (ADR 0034 do id/web), fixada no Sendo. A API do Liggo ID com o `credit_costs` vai no ar antes: o pacote aceita a resposta sem ele (lê como `{}`), mas aí o Sendo conta cada tipo a 1 crédito (fonte: pedido do usuário, ADR 0029 do sendo/web).

### Revisão de código (22/12/2026)
- [ ] `LIGGO_ID_ISSUER` sem barra no fim (`https://id-api.liggo.pro`, não `https://id-api.liggo.pro/`): a API grava o `iss` sem a barra e o pacote compara o valor cru, então com a barra todo login cai em "Seu login não é mais válido" (fonte: revisão de código)

### Argumentos fora do stack trace (29/12/2026)
- [ ] Em cada produto, `zend.exception_ignore_args=On` no php.ini de produção; o pacote já marca senhas e tokens com `#[\SensitiveParameter]` (fonte: revisão de segurança de 29/12/2026)

### Dependências com alertas (29/12/2026)
- [ ] Nos produtos, `composer update` e `composer audit` sem alertas junto com a tag do pacote (em 29/12/2026 o `composer.lock` do Sendo web e da Sendo API apontava para um commit antigo do pacote; atualizado no mesmo dia pelo `composer update`, mas a tag fixada continua pendente) (fonte: revisão de segurança de 29/12/2026)

## Ordem do deploy
1. Commit e tag do pacote com tudo o que os produtos usam.
2. Em cada produto: `vcs` no Composer, versão fixada na tag (ou commit), `composer update liggo/id-client` e commit do `composer.lock`.
3. Liggo ID (API) no ar antes dos produtos: o produto consulta o JWKS e faz login pela API.
4. Deploy do produto com as variáveis abaixo.

## Variáveis de ambiente de produção

As que os produtos configuram para o pacote (config `liggo-id`).

| Variável | Valor em produção | Observação |
|----------|-------------------|------------|
| `LIGGO_ID_API_URL` | `https://id-api.liggo.pro` (ou host da rede privada) | Em produção, `http://` é recusado (`RuntimeException`), a não ser host em `LIGGO_ID_ALLOW_HTTP_HOSTS`. O padrão (`http://id-api.liggo-pro.test`) é só do desenvolvimento. |
| `LIGGO_ID_ISSUER` | `https://id-api.liggo.pro` (o `iss` dos tokens da API de produção) | Padrão `http://id-api.liggo-pro.test`, só do desenvolvimento. Em produção, fora de `https://` a conferência de token falha com `LIGGO_ID_ISSUER precisa ser https://` (`LiggoId::ensureConfigured`, 21/12/2026); host da rede privada não vale aqui. |
| `LIGGO_ID_CLIENT_ID` | `client_id` do produto | Gerado na tela Produtos do Liggo ID. Sem padrão: vazio, a primeira chamada falha com o que falta. |
| `LIGGO_ID_CLIENT_SECRET` | segredo do produto | Idem. Nunca vai ao navegador. |
| `LIGGO_ID_PRODUCT_ID` | id do produto no Liggo ID | Sem padrão: um produto com o id de outro aceitaria os tokens do outro. |
| `LIGGO_ID_ALLOW_HTTP_HOSTS` | vazio, ou só hosts de rede privada (ex.: `liggo-id-api.railway.internal`) | Separados por vírgula. Nunca host da internet: o `client_secret` e as senhas vão nessas chamadas. |
| `LIGGO_ID_LEEWAY` | `60` (padrão) | Folga, em segundos, em `exp`, `nbf` e `iat`. |
| `LIGGO_ID_THROTTLE_LOGIN` | `20` (padrão) | Por minuto, por IP e e-mail; teto por IP de 10 vezes o valor. |
| `LIGGO_ID_THROTTLE_FORGOT_PASSWORD` | `5` (padrão) | Idem. |
| `LIGGO_ID_THROTTLE_PROFILE` | `20` (padrão) | Por minuto, por IP e sessão; teto por IP de 10 vezes o valor. |
| `SESSION_ENCRYPT` | `true` | Exigência do pacote no produto: a sessão guarda access token, refresh token e o segredo do 2FA em configuração. |

## Banco e permissões
Nenhum no pacote (sem migrations). O produto precisa de cache compartilhado entre as réplicas (banco ou Redis): a renovação do login e a troca de senha rodam sob trava no cache, e o login renovado fica no cache, cifrado.

## Processos (agendador, filas, workers)
Nenhum no pacote.

## Cuidados permanentes em produção
- Troca de chave de emergência no Liggo ID: `php artisan liggo-id:forget-jwks` em cada produto, logo depois de tirar a chave vazada do JWKS da API (fonte: revisão de segurança de 29/12/2026).
- Proxies confiáveis certos no produto: o `user_ip` mandado à API é o `$request->ip()`; com o IP do proxy, qualquer um bloqueia o login de outra pessoa.
- Com mais de uma réplica, sessão e cache compartilhados (banco ou Redis).
- Identificar a pessoa pelo `sub` (e a conta pelo `account_id`), nunca pelo `email`.
- O produto não cria rotas nos endereços reservados do pacote (README, "Endereços reservados").
- "URL do produto" (`https://<produto>/login`) cadastrada na tela Produtos do Liggo ID.
- Timeouts fixos da API: 5 s para conectar, 10 s no total (`LiggoIdClient`); falha passageira segue com o token atual enquanto ele valer, senão 503.
- Logs de falha de conexão nunca levam o corpo (tokens e senhas); não mudar isso.
- A cada mudança que um produto use: nova tag do pacote e a versão fixada no produto.

## Questões a pensar

### Revisão de segurança: correções a decidir (29/12/2026)
- Problema: a revisão de 29/12/2026 achou, no pacote:
  - ~~fixação de sessão no meio do login (média)~~ (resolvido em 29/12/2026, ADR 0035 do Sendo: `storePendingStep` troca o id da sessão; o `__Host-` no cookie é pendência de cada produto): o id da sessão só muda no `signIn`; o passo pendente e o `challenge_token` ficam na sessão do visitante (`LiggoSession::storePendingStep`). Quem plantar o próprio cookie de sessão no navegador da vítima (por exemplo, de outro subdomínio `*.liggo.pro`) espera ela passar da senha e do 2FA e faz o `POST /login/account` antes, entrando como ela; no primeiro cadastro do 2FA, vê o `secret` dela;
  - troca de senha no Meu perfil não muda o id da sessão (baixa): o cookie roubado continua valendo com os tokens novos;
  - `secret` e QR do 2FA (e a lista de contas) em props de telas de visitante sem `encryptHistory` (baixa): depois do logout, o "voltar" mostra a chave num computador compartilhado.
- Ideias: `session()->regenerate()` a cada passo pendente guardado; cookie de sessão do produto com prefixo `__Host-` (`SESSION_COOKIE`, `SESSION_SECURE_COOKIE=true`, sem domínio); `regenerate(true)` depois do `rotate` na troca de senha; `Inertia::encryptHistory()` no `TwoFactorSetupController::create` e no `ChooseAccountController::create` em HTTPS. Cada correção pede tag nova fixada nos produtos.
- Solução provisória: nenhuma; nada está em produção.

### Revisão de segurança, terceira rodada: correções a decidir (29/12/2026)
- Problema: a terceira revisão de 29/12/2026 achou, no pacote (só baixas):
  - ~~o limite "por sessão" dos passos do login e do Meu perfil (`LiggoIdServiceProvider::configureRateLimiting`) usa o campo `email` de qualquer rota: mandar um `email` aleatório em `two-factor`, `account` ou `profile/*` dá um balde novo a cada pedido, e sobra só o teto por IP~~ (resolvido em 29/12/2026: o e-mail só conta no `POST /login` e no "Esqueci minha senha"; nas outras rotas, a sessão);
  - ~~`LoginRenewal` guarda o par renovado no cache com `Crypt::encrypt` (serializado) e lê com `Crypt::decrypt` (`unserialize`): com a `APP_KEY` do produto e escrita no cache (no Sendo, uma tabela), vira execução de código~~ (resolvido em 29/12/2026: JSON com `encryptString`; valor que não abre conta como nenhum);
  - ~~`AccessTokenVerifier` grava o último JWKS bom com `Cache::forever` e volta a ele quando a busca falha: depois de trocar a chave por vazamento, a chave antiga volta a valer se a API cair, e reiniciar o produto não limpa o cache no banco~~ (resolvido em 29/12/2026: o último bom vale 2 horas depois da última busca boa, e `php artisan liggo-id:forget-jwks` esquece as chaves na hora);
  - o par pós-troca de senha fica no cache, pelo refresh token antigo, por cerca de 130 min; com `SESSION_DRIVER=cookie` (não proibido), um cookie antigo sobrevive à troca de senha;
  - ~~`LiggoIdClient::http()` segue redirecionamentos: um 307/308 de uma borda errada reenviaria senha e `client_secret` a outro host~~ (resolvido em 29/12/2026: `withoutRedirecting()`; um 3xx vira resposta inesperada e fica no log);
  - ~~nenhum `#[\SensitiveParameter]` em `LiggoIdClient::login`, `changePassword` e `requestEmailChange`~~ (resolvido em 29/12/2026: senhas, códigos, tokens e segredos do `LiggoIdClient` e o `challengeToken` do `LoginStep`; vai na próxima tag).
- Ideias: TTL curto no `rotate` e recusar o driver `cookie` em `ensureConfigured()`. Cada correção pede tag nova fixada nos produtos (as resolvidas em 29/12/2026 vão na próxima).
- Solução provisória: nenhuma; nada está em produção.

## Referências
- `README.md` deste pacote (instalação, variáveis, endereços reservados).
- `config/liggo-id.php`.
- `src/LiggoIdClient.php` (`ensureSecureApiUrl`, timeouts).
- `../../sendo/web/docs/seguranca-do-acesso.md` (itens 1, 4, 5 e 7c).
- `../../sendo/web/README.md` ("Antes do deploy").
- ADR 0004 e ADR 0006 do Sendo (`../../sendo/web/docs/adr/`).
