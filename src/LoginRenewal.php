<?php

namespace Liggo\IdClient;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use JsonException;

/**
 * Renova o login guardado na sessão: troca o refresh token por um par novo, confere o access token e guarda tudo.
 * Usado pelo liggo.auth perto do vencimento e pelo Meu perfil, para o token trazer o nome e o e-mail novos; a troca de
 * senha, que também gira o refresh token, passa pela mesma trava (rotate).
 *
 * O refresh token vale uma vez só. Duas requisições da mesma pessoa ao mesmo tempo (duas abas, o prefetch do Inertia)
 * renovariam juntas e a segunda seria recusada, deslogando a pessoa. Por isso a renovação roda sob uma trava pelo
 * refresh token, e o login renovado fica no cache (cifrado), guardado pelo refresh token antigo: quem chega depois com
 * o mesmo refresh token recebe o login já renovado, sem chamar a API de novo. O login renovado fica pelo tempo de vida
 * da sessão (mais uma folga, até o vencimento do refresh token): uma requisição lenta que começou antes da renovação
 * regrava a sessão com o refresh token antigo, e a próxima requisição ainda acha o login renovado por ele.
 */
class LoginRenewal
{
    /** Folga, além do tempo de vida da sessão, em que o login renovado fica no cache. */
    private const RENEWED_MARGIN_SECONDS = 600;

    /**
     * Prazo da trava: acima do pior caso de quem a segura (o refresh, 10 s, e a conferência do token, com até duas
     * buscas do JWKS de 10 s cada).
     */
    private const LOCK_SECONDS = 40;

    /** Espera máxima pela trava: a de quem a segura, no pior caso. */
    private const WAIT_SECONDS = 30;

    /** Logins renovados seguidos por outra requisição enquanto se espera a vez (rotate). */
    private const MAX_FOLLOWS = 3;

    public function __construct(
        private LiggoSession $session,
        private LiggoIdClient $client,
        private AccessTokenVerifier $verifier,
    ) {}

    /**
     * Faz o refresh e devolve o token conferido. Lança LiggoIdException se a API recusar ou não responder
     * (também se a trava não sair a tempo: vale como API fora do ar).
     */
    public function renew(string $userIp): VerifiedToken
    {
        return $this->underLock(function (string $refreshToken, string $key) use ($userIp): VerifiedToken {
            if ($this->restoreRenewed($key)) {
                return $this->verifier->verify((string) $this->session->accessToken());
            }

            return $this->remember($key, $this->client->refresh($refreshToken, $userIp));
        });
    }

    /**
     * Chamada à API que gira o refresh token e devolve o par novo (a troca de senha), sob a mesma trava da renovação: a
     * função recebe o refresh token atual. Se outra requisição renovou antes, segue com o login renovado. O par novo
     * fica no cache pelo refresh token antigo, como na renovação.
     *
     * @param  Closure(string): LoginStep  $call
     *
     * @throws LiggoIdException a API recusou ou não respondeu: nada mudou
     * @throws TokensNotStoredException a API aceitou, mas o par novo não passou na conferência
     */
    public function rotate(Closure $call): VerifiedToken
    {
        return $this->underLock(function (string $refreshToken, string $key) use ($call): ?VerifiedToken {
            if ($this->restoreRenewed($key)) {
                return null;
            }

            $step = $call($refreshToken);

            try {
                return $this->remember($key, $step);
            } catch (LiggoIdException $exception) {
                throw new TokensNotStoredException($step, $exception);
            }
        });
    }

    /**
     * Guarda um par de tokens que a API já devolveu e devolve o token conferido. Passo sem tokens: resposta
     * inesperada (passageira).
     */
    public function store(LoginStep $step): VerifiedToken
    {
        if (! $step->isAuthenticated()) {
            throw LiggoIdException::unexpectedResponse();
        }

        $token = $this->verifier->verify((string) ($step->tokens['access_token'] ?? ''));
        $this->session->replaceTokens($step, $token);

        return $token;
    }

    /**
     * Roda $work sob a trava do refresh token da sessão. $work devolve null quando trocou o login da sessão pelo já
     * renovado: a volta seguinte usa a trava do refresh token novo.
     *
     * @param  Closure(string, string): ?VerifiedToken  $work  recebe o refresh token e a chave do cache
     */
    private function underLock(Closure $work): VerifiedToken
    {
        for ($follow = 0; $follow <= self::MAX_FOLLOWS; $follow++) {
            $refreshToken = (string) $this->session->refreshToken();
            $key = 'liggo-id.renewal:'.hash('sha256', $refreshToken);

            try {
                $token = Cache::lock($key.':lock', self::LOCK_SECONDS)->block(self::WAIT_SECONDS, fn (): ?VerifiedToken => $work($refreshToken, $key));
            } catch (LockTimeoutException) {
                throw LiggoIdException::unreachable();
            }

            if ($token !== null) {
                return $token;
            }
        }

        throw LiggoIdException::unreachable();
    }

    /**
     * Põe na sessão o login renovado por outra requisição, se houver. O cache guarda JSON cifrado, sem serialize do PHP:
     * quem escrevesse no cache com a APP_KEY não monta um objeto na leitura. Valor que não abre conta como nenhum.
     */
    private function restoreRenewed(string $key): bool
    {
        $renewed = Cache::get($key);

        if (! is_string($renewed)) {
            return false;
        }

        try {
            $login = json_decode(Crypt::decryptString($renewed), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return false;
        }

        if (! is_array($login)) {
            return false;
        }

        $this->session->restoreLogin($login);

        return true;
    }

    /**
     * Guarda o par novo na sessão e, pelo refresh token antigo, no cache.
     */
    private function remember(string $key, LoginStep $step): VerifiedToken
    {
        $token = $this->store($step);
        Cache::put($key, Crypt::encryptString(json_encode($this->session->login(), JSON_THROW_ON_ERROR)), $this->renewedSeconds($step));

        return $token;
    }

    /**
     * Quanto o login renovado fica no cache: o tempo de vida da sessão mais a folga, até o vencimento do refresh token.
     */
    private function renewedSeconds(LoginStep $step): int
    {
        $seconds = (int) config('session.lifetime', 120) * 60 + self::RENEWED_MARGIN_SECONDS;
        $refreshTokenLifetime = (int) ($step->tokens['refresh_token_expires_in'] ?? 0);

        return $refreshTokenLifetime > 0 ? min($seconds, $refreshTokenLifetime) : $seconds;
    }
}
