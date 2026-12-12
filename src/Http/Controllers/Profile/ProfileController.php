<?php

namespace Liggo\IdClient\Http\Controllers\Profile;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Liggo\IdClient\Http\Requests\Profile\UpdateProfileRequest;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LiggoSession;
use Liggo\IdClient\LoginRenewal;

/**
 * Meu perfil: a pessoa vê e troca os próprios dados. Tudo é do Liggo ID; o produto só chama a API.
 */
class ProfileController
{
    public function __construct(
        private LiggoIdClient $client,
        private LiggoSession $session,
        private LoginRenewal $renewal,
    ) {}

    /**
     * Nome, e-mail, 2FA e a troca de e-mail pendente, lidos na hora no Liggo ID.
     */
    public function edit(): Response
    {
        try {
            $profile = $this->client->me((string) $this->session->accessToken());
        } catch (LiggoIdException $exception) {
            return Inertia::render('liggo-id/profile/Edit', ['profile' => null, 'problem' => $exception->getMessage()]);
        }

        return Inertia::render('liggo-id/profile/Edit', ['profile' => $profile, 'problem' => null]);
    }

    /**
     * Troca o nome e renova o token, para o cabeçalho já mostrar o nome novo.
     */
    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        try {
            $this->client->updateProfile((string) $this->session->accessToken(), $request->string('name')->trim()->toString(), (string) $request->ip());
        } catch (LiggoIdException $exception) {
            return back()->withErrors($exception->hasFieldErrors() ? $exception->fieldErrors() : ['name' => $exception->getMessage()]);
        }

        $this->renewQuietly((string) $request->ip());
        Inertia::flash('info', 'Dados salvos');

        return redirect()->route('liggo-id.profile.edit');
    }

    /**
     * Renova o token; se falhar, o nome novo aparece na próxima renovação do liggo.auth.
     */
    private function renewQuietly(string $userIp): void
    {
        try {
            $this->renewal->renew($userIp);
        } catch (LiggoIdException) {
            // O dado já foi salvo no Liggo ID.
        }
    }
}
