import type { ReactNode } from 'react';
import FlashNotice from '../components/FlashNotice';

/**
 * Layout das telas de login (senha, 2FA, configuração do 2FA, escolha da conta, nova senha e confirmação do e-mail):
 * cartão central com a marca do produto. O produto embrulha este layout passando a marca (logo e nome).
 */
export default function AuthLayout({ brand, children }: { brand: ReactNode; children: ReactNode }) {
    return (
        <div className="grid min-h-dvh place-items-center bg-fundo px-4 py-10">
            <main className="w-full max-w-[440px] rounded-2xl bg-superficie px-6 py-8 shadow-[0_30px_70px_-30px_color-mix(in_srgb,var(--veu)_25%,transparent)] sm:px-9">
                <div className="mb-7 flex items-center gap-2 text-[18px] font-bold tracking-[-0.02em] text-texto">{brand}</div>
                <FlashNotice />
                {children}
            </main>
        </div>
    );
}
