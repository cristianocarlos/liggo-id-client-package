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
 * confere o token e deixa o VerifiedToken no container para os escopos e os dados compartilhados, só durante a
 * requisição (sai do container no fim, para não passar a outra requisição num processo que atende várias).
 * Refresh recusado ou token inválido: sai e volta ao login com o aviso. Falha passageira da API na renovação
 * (fora do ar, 429, 5xx): segue com o token atual enquanto ele valer; sem token válido para seguir (ou sem o JWKS
 * para conferi-lo), responde 503 com o aviso, sem tirar a pessoa do login.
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

            $token = $this->verifier->verify($accessToken);
        } catch (LiggoIdException $exception) {
            return $exception->isTransient() ? $this->unavailable($exception) : $this->signOut($exception);
        }

        // O navegador só cifra em contexto seguro (HTTPS); no desenvolvimento em http://, segue sem cifrar.
        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        app()->instance(VerifiedToken::class, $token);

        try {
            return $next($request);
        } finally {
            app()->forgetInstance(VerifiedToken::class);
        }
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

    /**
     * Falha passageira sem token válido para seguir: 503 com o aviso, e a pessoa continua no login para tentar de novo.
     */
    private function unavailable(LiggoIdException $exception): Response
    {
        return response($exception->getMessage(), 503, ['Retry-After' => '30', 'Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function signOut(LiggoIdException $exception): RedirectResponse
    {
        $this->session->signOut();
        Inertia::flash('error', $exception->getMessage());

        return redirect()->route('liggo-id.login');
    }
}
