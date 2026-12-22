<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LiggoSession;
use Liggo\IdClient\LoginRenewal;

/**
 * Sair: encerra o login no Liggo ID (com o refresh token), invalida a sessão e limpa o histórico cifrado do navegador.
 * "Trocar de conta" é sair e entrar de novo.
 * Fica fora do liggo.auth: sair não depende da API. Com o access token vencido, tenta renovar antes, porque a API só
 * encerra o login com um token válido; qualquer falha da API é ignorada, e a sessão local sai sempre.
 */
class LogoutController
{
    /** Margem do vencimento para renovar antes de encerrar, a mesma do liggo.auth. */
    private const REFRESH_MARGIN_SECONDS = 60;

    public function __invoke(Request $request, LiggoIdClient $client, LiggoSession $session, LoginRenewal $renewal): RedirectResponse
    {
        try {
            if ($session->accessToken() !== null) {
                $this->renewIfExpired($request, $session, $renewal);
                $client->logout((string) $session->accessToken(), (string) $session->refreshToken());
            }
        } finally {
            $session->signOut();
            Inertia::clearHistory();
        }

        return redirect()->route('liggo-id.login');
    }

    private function renewIfExpired(Request $request, LiggoSession $session, LoginRenewal $renewal): void
    {
        $expiresAt = $session->expiresAt();

        if ($expiresAt !== null && $expiresAt->isAfter(now()->addSeconds(self::REFRESH_MARGIN_SECONDS))) {
            return;
        }

        try {
            $renewal->renew((string) $request->ip());
        } catch (LiggoIdException) {
            // API fora do ar ou refresh recusado: segue com o token que houver; o logout da API pode não valer.
        }
    }
}
