<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Liggo\IdClient\Http\Requests\Auth\ResetPasswordRequest;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoIdException;

/**
 * Tela de nova senha, aberta pelo link do e-mail do "Esqueci minha senha". O link é conferido no Liggo ID.
 */
class ResetPasswordController
{
    public function __construct(private LiggoIdClient $client) {}

    /**
     * Formulário da nova senha, ou a explicação de por que o link não abre.
     */
    public function show(string $token): Response
    {
        try {
            $user = $this->client->checkPasswordResetToken($token);
        } catch (LiggoIdException $exception) {
            return Inertia::render('liggo-id/auth/ResetPassword', [
                'token' => $token,
                'user' => null,
                'problem' => [
                    'title' => $exception->error === 'invalid_token' ? 'Link inválido' : 'Não foi possível abrir o link',
                    'message' => $exception->getMessage(),
                ],
            ]);
        }

        return Inertia::render('liggo-id/auth/ResetPassword', [
            'token' => $token,
            'user' => ['email' => $user['email']],
            'problem' => null,
        ]);
    }

    /**
     * Grava a nova senha. Link vencido volta à tela do link, que explica; erros da senha vão para os campos.
     */
    public function update(ResetPasswordRequest $request, string $token): RedirectResponse
    {
        try {
            $this->client->resetPassword(
                $token,
                $request->string('password')->toString(),
                $request->string('password_confirmation')->toString(),
                (string) $request->ip(),
            );
        } catch (LiggoIdException $exception) {
            if ($exception->error === 'invalid_token') {
                return redirect()->route('liggo-id.password.reset', ['token' => $token]);
            }

            return back()->withErrors($exception->hasFieldErrors() ? $exception->fieldErrors() : ['password' => $exception->getMessage()]);
        }

        Inertia::flash('info', 'Senha redefinida. Entre com a nova senha.');

        return redirect()->route('liggo-id.login');
    }
}
