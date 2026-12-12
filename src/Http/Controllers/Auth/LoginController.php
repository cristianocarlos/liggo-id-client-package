<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Liggo\IdClient\Http\Requests\Auth\LoginRequest;
use Liggo\IdClient\LiggoIdException;

/**
 * Primeiro passo do login: e-mail e senha.
 */
class LoginController extends LoginStepController
{
    public function create(): Response
    {
        return Inertia::render('liggo-id/auth/Login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $this->session->forgetPendingStep();

        try {
            $step = $this->client->login($request->string('email')->toString(), $request->string('password')->toString(), (string) $request->ip());

            return $this->next($step);
        } catch (LiggoIdException $exception) {
            return $this->refused($exception, 'email');
        }
    }
}
