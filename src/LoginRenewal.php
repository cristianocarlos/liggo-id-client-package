<?php

namespace Liggo\IdClient;

/**
 * Renova o login guardado na sessão: troca o refresh token por um par novo, confere o access token e guarda tudo.
 * Usado pelo liggo.auth perto do vencimento e pelo Meu perfil, para o token trazer o nome e o e-mail novos.
 */
class LoginRenewal
{
    public function __construct(
        private LiggoSession $session,
        private LiggoIdClient $client,
        private AccessTokenVerifier $verifier,
    ) {}

    /**
     * Faz o refresh e devolve o token conferido. Lança LiggoIdException se a API recusar ou não responder.
     */
    public function renew(string $userIp): VerifiedToken
    {
        return $this->store($this->client->refresh((string) $this->session->refreshToken(), $userIp));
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
