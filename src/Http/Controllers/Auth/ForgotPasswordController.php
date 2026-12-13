<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Liggo\IdClient\Http\Requests\Auth\ForgotPasswordRequest;
use Liggo\IdClient\LiggoIdClient;
use Liggo\IdClient\LiggoIdException;

/**
 * "Esqueci minha senha": pede ao Liggo ID o e-mail com o link para criar uma nova senha. O link abre na administração
 * da conta do Liggo ID, que depois lista os produtos da pessoa com o link para o login de cada um.
 */
class ForgotPasswordController
{
    public function __construct(private LiggoIdClient $client) {}

    public function create(): Response
    {
        return Inertia::render('liggo-id/auth/ForgotPassword');
    }

    /**
     * O aviso é sempre o mesmo, para não revelar quais e-mails têm acesso ao produto.
     */
    public function store(ForgotPasswordRequest $request): RedirectResponse
    {
        try {
            $this->client->forgotPassword($request->string('email')->toString(), (string) $request->ip());
        } catch (LiggoIdException $exception) {
            return back()->withErrors($exception->hasFieldErrors() ? $exception->fieldErrors() : ['email' => $exception->getMessage()]);
        }

        Inertia::flash('info', 'Um link para criar uma nova senha foi enviado para o e-mail, caso exista no sistema.');

        return redirect()->route('liggo-id.login');
    }
}
