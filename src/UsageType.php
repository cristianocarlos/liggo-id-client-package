<?php

namespace Liggo\IdClient;

/**
 * Tipos de consumo de crédito dos produtos vendidos por pacote (id.usage_type, ADR 0034 do /web do Liggo ID). Cada
 * pacote diz quantos créditos gasta cada tipo (credit_costs do package e dos ciclos sem report): no Voko, marketing a 1
 * crédito e utilidade a 0,1; no Sendo, só marketing, a 1 por lead cadastrado. O produto conta o consumo de cada tipo e
 * manda o total em créditos no reportUsage.
 */
enum UsageType: string
{
    /** Mensagens de marketing e e-mail marketing. */
    case Marketing = 'marketing';

    /** E-mail transacional. */
    case Transactional = 'transactional';

    /** Mensagem de utilidade. */
    case Utility = 'utility';

    public function label(): string
    {
        return match ($this) {
            self::Marketing => 'Marketing',
            self::Transactional => 'Transacional',
            self::Utility => 'Utilidade',
        };
    }
}
