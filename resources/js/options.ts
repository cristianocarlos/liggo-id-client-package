import type { ReactNode } from 'react';

/** O que cada produto personaliza nas telas do pacote. */
export interface LiggoIdOptions {
    /** Nome curto do produto nos textos ("Voltar para o Sendo"). */
    productName: string;
    /** Frase curta do que o produto faz, embaixo do nome no painel das telas de login ("Seus e-mails para os clientes certos, na hora certa."). Sem ela, o painel mostra só o nome. */
    productTagline?: string;
    /** Avatar grande do Meu perfil (o Sendo usa o selo com as iniciais). Sem ele, o perfil abre sem avatar. */
    profileAvatar?: (name: string) => ReactNode;
}

let options: LiggoIdOptions = { productName: 'Liggo' };

/** Chame uma vez no app.tsx do produto, antes do createInertiaApp. */
export function configureLiggoId(custom: LiggoIdOptions): void {
    options = { ...options, ...custom };
}

export function liggoIdOptions(): LiggoIdOptions {
    return options;
}
