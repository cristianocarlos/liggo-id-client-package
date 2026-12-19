<?php

namespace Liggo\IdClient\Http\Controllers\Profile;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Liggo\IdClient\Http\Requests\Profile\UpdatePasswordRequest;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LiggoSession;
use Liggo\IdClient\LoginRenewal;
use Liggo\IdClient\LoginStep;
use Liggo\IdClient\TokensNotStoredException;

/**
 * Meu perfil: troca da senha. O Liggo ID encerra os outros logins, gira o refresh token deste e devolve o par novo
 * para ele continuar. A troca roda sob a trava da renovação (LoginRenewal::rotate): outra aba renovando ao mesmo tempo
 * não derruba a pessoa. Se a senha mudou mas o par novo não pôde ser guardado, a pessoa sai e entra de novo.
 */
class ProfilePasswordController
{
    public function update(UpdatePasswordRequest $request, LiggoIdClient $client, LiggoSession $session, LoginRenewal $renewal): RedirectResponse
    {
        try {
            $renewal->rotate(fn (string $refreshToken): LoginStep => $client->changePassword(
                (string) $session->accessToken(),
                $refreshToken,
                $request->string('current_password')->toString(),
                $request->string('password')->toString(),
                $request->string('password_confirmation')->toString(),
                (string) $request->ip(),
            ));
        } catch (TokensNotStoredException $exception) {
            $client->logout($exception->accessToken(), $exception->refreshToken());
            $session->signOut();
            Inertia::flash('info', 'Senha trocada. Entre de novo com a senha nova.');

            return redirect()->route('liggo-id.login');
        } catch (LiggoIdException $exception) {
            return back()->withErrors($exception->hasFieldErrors() ? $exception->fieldErrors() : ['current_password' => $exception->getMessage()]);
        }

        Inertia::flash('info', 'Senha trocada. Os outros logins com a senha antiga foram encerrados.');

        return redirect()->route('liggo-id.profile.edit');
    }
}
