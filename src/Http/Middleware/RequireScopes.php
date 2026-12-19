<?php

namespace Liggo\IdClient\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Liggo\IdClient\LiggoId;
use Liggo\IdClient\VerifiedToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * liggo.scope:a,b — exige todos os escopos no token conferido pelo liggo.auth (no container só durante a requisição).
 * Faltando algum: 403 com a página de erro.
 */
class RequireScopes
{
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $granted = app()->bound(VerifiedToken::class) ? app(VerifiedToken::class)->scopes : [];
        $missing = array_values(array_diff($scopes, $granted));

        if ($missing !== []) {
            return Inertia::render('liggo-id/errors/Forbidden', ['missingScopes' => $missing, 'homeUrl' => route(LiggoId::homeRoute())])
                ->toResponse($request)
                ->setStatusCode(403);
        }

        return $next($request);
    }
}
