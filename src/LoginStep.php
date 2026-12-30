<?php

namespace Liggo\IdClient;

/**
 * Resposta de um passo do login (senha, 2FA, escolha da conta ou refresh).
 * Quando o status é authenticated, tokens guarda o corpo inteiro da resposta
 * (access_token, refresh_token, prazos, user, account, product, role).
 */
final readonly class LoginStep
{
    public const AUTHENTICATED = 'authenticated';

    public const TWO_FACTOR_REQUIRED = 'two_factor_required';

    /** Primeiro cadastro do 2FA: antes, o código enviado ao e-mail da pessoa (ADR 0007 da API). */
    public const EMAIL_VERIFICATION_REQUIRED = 'email_verification_required';

    public const TWO_FACTOR_SETUP_REQUIRED = 'two_factor_setup_required';

    public const ACCOUNT_SELECTION_REQUIRED = 'account_selection_required';

    /**
     * @param  array{secret: string, otpauth_url: string, qr_code_svg: string}|null  $twoFactorSetup
     * @param  list<array{id: int, name: string, role: array{id: int, name: string}}>|null  $accounts
     * @param  array<string, mixed>|null  $tokens
     */
    public function __construct(
        public string $status,
        #[\SensitiveParameter] public ?string $challengeToken = null,
        public ?array $twoFactorSetup = null,
        public ?array $accounts = null,
        public ?array $tokens = null,
    ) {}

    /**
     * Monta o passo a partir do corpo da resposta da API.
     *
     * @param  array<string, mixed>  $body
     */
    public static function fromResponse(array $body): self
    {
        $status = (string) ($body['status'] ?? '');

        return new self(
            status: $status,
            challengeToken: isset($body['challenge_token']) ? (string) $body['challenge_token'] : null,
            twoFactorSetup: $body['two_factor_setup'] ?? null,
            accounts: $body['accounts'] ?? null,
            tokens: $status === self::AUTHENTICATED ? $body : null,
        );
    }

    /**
     * O login terminou e o passo traz os tokens.
     */
    public function isAuthenticated(): bool
    {
        return $this->status === self::AUTHENTICATED;
    }
}
