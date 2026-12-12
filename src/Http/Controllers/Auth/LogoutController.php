<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoSession;

/**
 * Sair: encerra o login no Liggo ID (com o refresh token) e invalida a sessão.
 * "Trocar de conta" é sair e entrar de novo.
 */
class LogoutController
{
    public function __invoke(LiggoIdClient $client, LiggoSession $session): RedirectResponse
    {
        $client->logout((string) $session->accessToken(), (string) $session->refreshToken());
        $session->signOut();

        return redirect()->route('liggo-id.login');
    }
}
