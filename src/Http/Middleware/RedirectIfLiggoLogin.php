<?php

namespace Liggo\IdClient\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Liggo\IdClient\LiggoId;
use Liggo\IdClient\LiggoSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * liggo.guest: quem já entrou não vê as telas de login; vai ao início.
 */
class RedirectIfLiggoLogin
{
    public function __construct(private LiggoSession $session) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->session->accessToken() !== null) {
            return redirect()->route(LiggoId::homeRoute());
        }

        return $next($request);
    }
}
