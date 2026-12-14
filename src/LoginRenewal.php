<?php

namespace Liggo\IdClient;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Renova o login guardado na sessão: troca o refresh token por um par novo, confere o access token e guarda tudo.
 * Usado pelo liggo.auth perto do vencimento e pelo Meu perfil, para o token trazer o nome e o e-mail novos.
 *
 * O refresh token vale uma vez só. Duas requisições da mesma pessoa ao mesmo tempo (duas abas, o prefetch do Inertia)
 * renovariam juntas e a segunda seria recusada, deslogando a pessoa. Por isso a renovação roda sob uma trava pelo
 * refresh token, e o login renovado fica alguns minutos no cache (cifrado), guardado pelo refresh token antigo:
 * quem chega depois com o mesmo refresh token recebe o login já renovado, sem chamar a API de novo.
 */
class LoginRenewal
{
    /** Tempo em que o login renovado fica à disposição de quem ainda tem o refresh token antigo. */
    private const RENEWED_SECONDS = 120;

    /** Prazo da trava e espera máxima por ela. */
    private const LOCK_SECONDS = 20;

    private const WAIT_SECONDS = 15;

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
        $refreshToken = (string) $this->session->refreshToken();
        $key = 'liggo-id.renewal:'.hash('sha256', $refreshToken);

        try {
            return Cache::lock($key.':lock', self::LOCK_SECONDS)->block(self::WAIT_SECONDS, function () use ($key, $refreshToken, $userIp): VerifiedToken {
                $renewed = Cache::get($key);

                if (is_string($renewed)) {
                    $this->session->restoreLogin((array) Crypt::decrypt($renewed));

                    return $this->verifier->verify((string) $this->session->accessToken());
                }

                $token = $this->store($this->client->refresh($refreshToken, $userIp));
                Cache::put($key, Crypt::encrypt($this->session->login()), self::RENEWED_SECONDS);

                return $token;
            });
        } catch (LockTimeoutException) {
            throw LiggoIdException::unreachable();
        }
    }

    /**
     * Guarda um par de tokens que a API já devolveu (como o da troca de senha) e devolve o token conferido.
     */
    public function store(LoginStep $step): VerifiedToken
    {
        $token = $this->verifier->verify((string) ($step->tokens['access_token'] ?? ''));
        $this->session->replaceTokens($step, $token);

        return $token;
    }
}
