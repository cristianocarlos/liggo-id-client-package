<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Liggo\IdClient\Http\Requests\Auth\AcceptInvitationRequest;
use Liggo\IdClient\LiggoId;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LiggoSession;

/**
 * Aceite do convite pelo link do e-mail, para quem não administra a conta (o administrador aceita no Liggo ID). Quem
 * ainda não tem login cria a senha aqui. Abre com ou sem login; só o botão (POST) aceita.
 */
class AcceptInvitationController
{
    public function __construct(private LiggoIdClient $client) {}

    /**
     * O convite (conta, e-mail e se precisa criar a senha), ou a explicação de por que o link não abre.
     */
    public function show(Request $request, string $token, LiggoSession $session): Response
    {
        $signedIn = $session->accessToken() !== null;

        try {
            $invitation = $this->client->checkInvitationToken($token, (string) $request->ip());
        } catch (LiggoIdException $exception) {
            return Inertia::render('liggo-id/auth/AcceptInvitation', [
                'token' => $token,
                'invitation' => null,
                'signedIn' => $signedIn,
                'homeUrl' => route(LiggoId::homeRoute()),
                'problem' => [
                    'title' => match ($exception->error) {
                        'invalid_invitation_token' => 'Convite inválido',
                        'account_suspended' => 'Conta suspensa',
                        default => 'Não foi possível abrir o convite',
                    },
                    'message' => $exception->getMessage(),
                ],
            ]);
        }

        return Inertia::render('liggo-id/auth/AcceptInvitation', [
            'token' => $token,
            'invitation' => [
                'firstName' => $invitation['first_name'],
                'email' => $invitation['email'],
                'accountName' => $invitation['account_name'],
                'needsPassword' => $invitation['needs_password'],
            ],
            'signedIn' => $signedIn,
            'homeUrl' => route(LiggoId::homeRoute()),
            'problem' => null,
        ]);
    }

    /**
     * Aceita. Convite que deixou de valer volta à página do convite, que explica; erros da senha vão para os campos.
     * Depois, quem está sem login vai ao login; quem já entrou volta ao início.
     */
    public function accept(AcceptInvitationRequest $request, string $token, LiggoSession $session): RedirectResponse
    {
        try {
            $this->client->acceptInvitation($token, $request->password(), $request->passwordConfirmation(), (string) $request->ip());
        } catch (LiggoIdException $exception) {
            if (in_array($exception->error, ['invalid_invitation_token', 'account_suspended'], true)) {
                return redirect()->route('liggo-id.invitation.show', ['token' => $token]);
            }

            return back()->withErrors($exception->hasFieldErrors() ? $exception->fieldErrors() : ['password' => $exception->getMessage()]);
        }

        if ($session->accessToken() !== null) {
            Inertia::flash('info', 'Convite aceito.');

            return redirect()->route(LiggoId::homeRoute());
        }

        Inertia::flash('info', 'Convite aceito. Entre com o seu e-mail e a senha.');

        return redirect()->route('liggo-id.login');
    }
}
