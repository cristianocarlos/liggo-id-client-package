<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Liggo\IdClient\LiggoId;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LiggoSession;
use Liggo\IdClient\LoginRenewal;

/**
 * Confirmação do novo e-mail pelo link que o Liggo ID mandou ao novo endereço. Abre com ou sem login.
 * Só o botão (POST) confirma, para leitores automáticos de link não confirmarem sozinhos.
 */
class EmailChangeController
{
    public function __construct(private LiggoIdClient $client) {}

    /**
     * O e-mail atual e o novo, ou a explicação de por que o link não abre.
     */
    public function show(Request $request, string $token, LiggoSession $session): Response
    {
        $signedIn = $session->accessToken() !== null;

        try {
            $change = $this->client->checkEmailChangeToken($token, (string) $request->ip());
        } catch (LiggoIdException $exception) {
            return Inertia::render('liggo-id/auth/ConfirmEmailChange', [
                'token' => $token,
                'change' => null,
                'signedIn' => $signedIn,
                'homeUrl' => route(LiggoId::homeRoute()),
                'problem' => [
                    'title' => $exception->error === 'invalid_email_change_token' ? 'Link inválido' : 'Não foi possível abrir o link',
                    'message' => $exception->getMessage(),
                ],
            ]);
        }

        return Inertia::render('liggo-id/auth/ConfirmEmailChange', [
            'token' => $token,
            'change' => [
                'firstName' => strtok($change['name'], ' ') ?: $change['name'],
                'currentEmail' => $change['current_email'],
                'newEmail' => $change['new_email'],
            ],
            'signedIn' => $signedIn,
            'homeUrl' => route(LiggoId::homeRoute()),
            'problem' => null,
        ]);
    }

    /**
     * Confirma. Com login, renova o token e volta ao Meu perfil; sem login, volta ao login com o aviso.
     */
    public function confirm(Request $request, string $token, LiggoSession $session, LoginRenewal $renewal): RedirectResponse
    {
        try {
            $email = $this->client->confirmEmailChange($token, (string) $request->ip());
        } catch (LiggoIdException $exception) {
            if ($exception->error === 'invalid_email_change_token') {
                return redirect()->route('liggo-id.email-change.show', ['token' => $token]);
            }

            return back()->withErrors(['email' => $exception->fieldErrors()['email'] ?? $exception->getMessage()]);
        }

        if ($session->accessToken() !== null) {
            try {
                $renewal->renew((string) $request->ip());
                Inertia::flash('info', "E-mail trocado para {$email}");

                return redirect()->route('liggo-id.profile.edit');
            } catch (LiggoIdException) {
                $session->signOut();
            }
        }

        Inertia::flash('info', "E-mail trocado para {$email}. Entre com o novo e-mail.");

        return redirect()->route('liggo-id.login');
    }
}
