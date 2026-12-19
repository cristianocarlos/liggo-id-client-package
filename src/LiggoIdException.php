<?php

namespace Liggo\IdClient;

use RuntimeException;

/**
 * Recusa esperada da API do Liggo ID (senha errada, código inválido, challenge vencido, escopo faltando...)
 * ou falha de conexão com ela. A mensagem é a que a API mandou, para mostrar
 * à pessoa como veio. Nos erros de validação da API (422 com errors), os erros de cada campo vêm em $errors.
 */
class LiggoIdException extends RuntimeException
{
    /**
     * @param  string  $error  Código da recusa (campo error da API), unreachable ou unexpected_response.
     * @param  int  $status  Status HTTP da resposta.
     * @param  list<string>  $missingScopes  Escopos que faltaram, quando o authorize recusa.
     * @param  array<string, list<string>>  $errors  Erros de validação da API, por campo.
     */
    public function __construct(
        string $message,
        public readonly string $error,
        public readonly int $status,
        public readonly array $missingScopes = [],
        public readonly array $errors = [],
    ) {
        parent::__construct($message);
    }

    /**
     * A API recusou os campos enviados (erro de validação, com os erros de cada campo).
     */
    public function hasFieldErrors(): bool
    {
        return $this->errors !== [];
    }

    /**
     * Primeira mensagem de cada campo, no formato do withErrors.
     *
     * @return array<string, string>
     */
    public function fieldErrors(): array
    {
        return array_map(fn (array $messages): string => (string) ($messages[0] ?? ''), $this->errors);
    }

    /**
     * Falha passageira, que não diz nada sobre o login da pessoa: a API não respondeu, estourou o limite (429)
     * ou deu erro do lado dela (5xx). Na renovação, segue com o token atual enquanto ele valer.
     */
    public function isTransient(): bool
    {
        return $this->error === 'unreachable' || $this->status === 429 || $this->status >= 500;
    }

    /**
     * A API respondeu com sucesso, mas sem o corpo esperado (sem JSON, sem status): um proxy ou uma página de
     * manutenção no caminho. Passageira (502): não diz nada sobre o login.
     */
    public static function unexpectedResponse(): self
    {
        return new self('O Liggo ID respondeu de um jeito inesperado. Tente de novo em instantes.', 'unexpected_response', 502);
    }

    /**
     * A API não respondeu (fora do ar, DNS, timeout).
     */
    public static function unreachable(): self
    {
        return new self('Não foi possível falar com o Liggo ID. Tente de novo em instantes.', 'unreachable', 503);
    }
}
