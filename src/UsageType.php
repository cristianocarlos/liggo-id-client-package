<?php

namespace Liggo\IdClient;

/**
 * Tipos de consumo de crédito dos produtos vendidos por pacote (id.usage_type, ADR 0034 do /web do Liggo ID). Cada
 * pacote diz quantos créditos gasta cada tipo (credit_costs do package e dos ciclos sem report): no Voko, marketing a 1
 * crédito e utilidade a 0,1. O Sendo e o Noto não diferenciam tipos (credit_costs vazio). O produto conta o consumo de
 * cada tipo e manda o total em créditos no reportUsage.
 */
enum UsageType: string
{
    /** Mensagens de marketing. */
    case Marketing = 'marketing';

    /** Mensagem de utilidade. */
    case Utility = 'utility';

    public function label(): string
    {
        return match ($this) {
            self::Marketing => 'Marketing',
            self::Utility => 'Utilidade',
        };
    }
}
