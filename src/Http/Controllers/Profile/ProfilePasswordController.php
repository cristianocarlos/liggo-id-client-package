<?php

namespace Liggo\IdClient\Http\Controllers\Profile;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Liggo\IdClient\Http\Requests\Profile\UpdatePasswordRequest;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LiggoSession;
use Liggo\IdClient\LoginRenewal;

/**
 * Meu perfil: troca da senha. O Liggo ID encerra os outros logins e devolve tokens novos para este continuar.
 */
class ProfilePasswordController
{
    public function update(UpdatePasswordRequest $request, LiggoIdClient $client, LiggoSession $session, LoginRenewal $renewal): RedirectResponse
    {
        try {
            $step = $client->changePassword(
                (string) $session->accessToken(),
                (string) $session->refreshToken(),
                $request->string('current_password')->toString(),
                $request->string('password')->toString(),
                $request->string('password_confirmation')->toString(),
                (string) $request->ip(),
            );
            $renewal->store($step);
        } catch (LiggoIdException $exception) {
            return back()->withErrors($exception->hasFieldErrors() ? $exception->fieldErrors() : ['current_password' => $exception->getMessage()]);
        }

        Inertia::flash('info', 'Senha trocada. Os outros logins com a senha antiga foram encerrados.');

        return redirect()->route('liggo-id.profile.edit');
    }
}
