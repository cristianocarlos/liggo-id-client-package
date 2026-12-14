<?php

namespace Liggo\IdClient\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Liggo\IdClient\AccessTokenVerifier;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LiggoSession;
use Liggo\IdClient\LoginRenewal;
use Liggo\IdClient\VerifiedToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * liggo.auth: exige o login no Liggo ID. Renova o access token a menos de 60 s do vencimento,
 * confere o token e deixa o VerifiedToken no container para os escopos e os dados compartilhados.
 * Refresh recusado ou token inválido: sai e volta ao login com o aviso. Falha passageira da API na renovação
 * (fora do ar, 429, 5xx): segue com o token atual enquanto ele valer.
 * Em HTTPS, o histórico do navegador das telas logadas fica cifrado (some ao sair; o "voltar" não mostra os dados).
 */
class EnsureLiggoLogin
{
    private const REFRESH_MARGIN_SECONDS = 60;

    public function __construct(
        private LiggoSession $session,
        private LoginRenewal $renewal,
        private AccessTokenVerifier $verifier,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $accessToken = $this->session->accessToken();

        if ($accessToken === null) {
            return redirect()->route('liggo-id.login');
        }

        try {
            if ($this->isAboutToExpire()) {
                $accessToken = $this->refresh($request) ?? $accessToken;
            }

            app()->instance(VerifiedToken::class, $this->verifier->verify($accessToken));
        } catch (LiggoIdException $exception) {
            return $this->signOut($exception);
        }

        // O navegador só cifra em contexto seguro (HTTPS); no desenvolvimento em http://, segue sem cifrar.
        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        return $next($request);
    }

    private function isAboutToExpire(): bool
    {
        $expiresAt = $this->session->expiresAt();

        return $expiresAt === null || $expiresAt->isBefore(now()->addSeconds(self::REFRESH_MARGIN_SECONDS));
    }

    /**
     * Troca o refresh token por tokens novos e devolve o access token novo.
     * Com falha passageira da API (fora do ar, 429, 5xx) e o token atual ainda válido, segue com ele (null).
     */
    private function refresh(Request $request): ?string
    {
        try {
            $this->renewal->renew((string) $request->ip());
        } catch (LiggoIdException $exception) {
            if ($exception->isTransient() && $this->session->expiresAt()?->isFuture()) {
                return null;
            }

            throw $exception;
        }

        return $this->session->accessToken();
    }

    private function signOut(LiggoIdException $exception): RedirectResponse
    {
        $this->session->signOut();
        Inertia::flash('error', $exception->getMessage());

        return redirect()->route('liggo-id.login');
    }
}
