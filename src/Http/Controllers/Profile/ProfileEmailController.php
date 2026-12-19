<?php

namespace Liggo\IdClient\Http\Controllers\Profile;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Liggo\IdClient\Http\Requests\Profile\StoreEmailChangeRequest;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LiggoSession;

/**
 * Meu perfil: troca do e-mail, confirmada pelo link que o Liggo ID manda ao novo endereço (aberto na gestão da conta do
 * Liggo ID, não no produto).
 */
class ProfileEmailController
{
    public function __construct(
        private LiggoIdClient $client,
        private LiggoSession $session,
    ) {}

    public function store(StoreEmailChangeRequest $request): RedirectResponse
    {
        $newEmail = $request->newEmail();

        try {
            $this->client->requestEmailChange((string) $this->session->accessToken(), $newEmail, $request->string('current_password')->toString(), (string) $request->ip());
        } catch (LiggoIdException $exception) {
            return back()->withErrors($exception->hasFieldErrors() ? $exception->fieldErrors() : ['email' => $exception->getMessage()]);
        }

        Inertia::flash('info', "Enviamos um link de confirmação para {$newEmail}");

        return redirect()->route('liggo-id.profile.edit');
    }

    public function resend(Request $request): RedirectResponse
    {
        try {
            $newEmail = $this->client->resendEmailChange((string) $this->session->accessToken(), (string) $request->ip());
        } catch (LiggoIdException $exception) {
            return $this->refused($exception);
        }

        Inertia::flash('info', "Link reenviado para {$newEmail}");

        return redirect()->route('liggo-id.profile.edit');
    }

    public function destroy(Request $request): RedirectResponse
    {
        try {
            $this->client->cancelEmailChange((string) $this->session->accessToken(), (string) $request->ip());
        } catch (LiggoIdException $exception) {
            return $this->refused($exception);
        }

        Inertia::flash('info', 'Troca de e-mail cancelada');

        return redirect()->route('liggo-id.profile.edit');
    }

    /**
     * Recusa sem formulário (reenviar, cancelar): a mensagem vai para o aviso de erro.
     */
    private function refused(LiggoIdException $exception): RedirectResponse
    {
        $fieldErrors = $exception->fieldErrors();
        Inertia::flash('error', $fieldErrors['email'] ?? $exception->getMessage());

        return redirect()->route('liggo-id.profile.edit');
    }
}
