import type { ReactNode } from 'react';
import FlashNotice from '../components/FlashNotice';

/**
 * Layout das telas de login (senha, 2FA, configuração do 2FA, escolha da conta, nova senha e confirmação do e-mail):
 * cartão central com a marca do produto. O produto embrulha este layout passando a marca (logo e nome).
 */
export default function AuthLayout({ brand, children }: { brand: ReactNode; children: ReactNode }) {
    return (
        <div className="grid min-h-dvh place-items-center bg-soft px-4 py-10">
            <main className="w-full max-w-[440px] rounded-2xl bg-bg px-6 py-8 shadow-[0_30px_70px_-30px_#1a0a1f40] sm:px-9">
                <div className="mb-7 flex items-center gap-2.5 text-[18px] font-bold tracking-[-0.02em] text-ink">{brand}</div>
                <FlashNotice />
                {children}
            </main>
        </div>
    );
}
