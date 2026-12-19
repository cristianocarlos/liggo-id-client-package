<?php

namespace Liggo\IdClient\Inertia;

use Liggo\IdClient\LiggoSession;
use Liggo\IdClient\VerifiedToken;

/**
 * Prop compartilhada auth das telas: pessoa, conta, role e escopos do token conferido pelo liggo.auth, que fica no
 * container só durante a requisição (null fora das telas com login). O HandleInertiaRequests do produto põe em share():
 * 'auth' => fn (): ?array => app(SharedAuth::class)->toArray().
 */
class SharedAuth
{
    public function __construct(private LiggoSession $session) {}

    /**
     * @return array{user: array{name: string, email: string}, account: array{id: int, name: string}, role: string, scopes: list<string>}|null
     */
    public function toArray(): ?array
    {
        if (! app()->bound(VerifiedToken::class)) {
            return null;
        }

        $token = app(VerifiedToken::class);

        return [
            'user' => ['name' => $token->name, 'email' => $token->email],
            'account' => ['id' => $token->accountId, 'name' => $this->session->account()['name'] ?? ''],
            'role' => $token->roleName,
            'scopes' => $token->scopes,
        ];
    }
}
