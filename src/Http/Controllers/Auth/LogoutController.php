<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoSession;

/**
 * Sair: encerra o login no Liggo ID (com o refresh token), invalida a sessão e limpa o histórico cifrado do navegador.
 * "Trocar de conta" é sair e entrar de novo.
 */
class LogoutController
{
    public function __invoke(LiggoIdClient $client, LiggoSession $session): RedirectResponse
    {
        $client->logout((string) $session->accessToken(), (string) $session->refreshToken());
        $session->signOut();
        Inertia::clearHistory();

        return redirect()->route('liggo-id.login');
    }
}
