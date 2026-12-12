<?php

namespace Liggo\IdClient\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Liggo\IdClient\Http\Requests\Auth\TwoFactorRequest;
use Liggo\IdClient\LiggoIdException;
use Liggo\IdClient\LoginStep;

/**
 * Configuração do 2FA no primeiro login: QR code, chave e o primeiro código, que confirma a configuração.
 */
class TwoFactorSetupController extends LoginStepController
{
    public function create(): Response|RedirectResponse
    {
        $step = $this->pendingStep(LoginStep::TWO_FACTOR_SETUP_REQUIRED);

        if ($step === null || $step->twoFactorSetup === null) {
            return $this->restart();
        }

        return Inertia::render('liggo-id/auth/TwoFactorSetup', [
            'secret' => $step->twoFactorSetup['secret'],
            'qrCodeSvg' => $step->twoFactorSetup['qr_code_svg'],
        ]);
    }

    public function store(TwoFactorRequest $request): RedirectResponse
    {
        $step = $this->pendingStep(LoginStep::TWO_FACTOR_SETUP_REQUIRED);

        if ($step === null) {
            return $this->restart();
        }

        try {
            return $this->next($this->client->twoFactor((string) $step->challengeToken, $request->string('code')->toString(), (string) $request->ip()));
        } catch (LiggoIdException $exception) {
            return $this->refused($exception, 'code');
        }
    }
}
