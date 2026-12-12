/** Tipos do Liggo ID que o produto usa nos dados compartilhados. */

/** Pessoa logada, do access token conferido (prop compartilhada auth, montada pelo SharedAuth). */
export interface Auth {
    user: { name: string; email: string };
    account: { id: number; name: string };
    role: string;
    scopes: string[];
}

/**
 * Dados compartilhados que as telas do pacote leem. O SharedProps do produto estende esta interface, e o
 * InertiaConfig do produto declara flashDataType com info e error (usados pelo FlashNotice).
 */
export interface LiggoIdSharedProps {
    /** null nas telas sem login. */
    auth: Auth | null;
}
