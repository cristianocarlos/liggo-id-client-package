import type { ReactNode } from 'react';
import FlashNotice from '../components/FlashNotice';
import { liggoIdOptions } from '../options';

/**
 * Layout das telas de login (senha, 2FA, configuração do 2FA, escolha da conta, nova senha e confirmação do e-mail),
 * ADR 0041 do id/web: à esquerda, o painel na cor do produto, com a marca, os quatro círculos da logo, o nome do
 * produto e a frase do que ele faz, preso à tela; à direita, o formulário solto na superfície, com a saudação. No
 * celular, o painel vira uma faixa colorida no topo. O produto embrulha este layout passando a marca (logo e nome), na
 * cor do texto (currentColor): no painel, ela fica branca.
 */
export default function AuthLayout({ brand, children }: { brand: ReactNode; children: ReactNode }) {
    const { productName, productTagline } = liggoIdOptions();

    return (
        <div className="grid min-h-dvh grid-rows-[auto_1fr] bg-superficie lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] lg:grid-rows-none">
            <aside className="relative grid grid-cols-[1fr_auto] items-center gap-4 overflow-hidden rounded-b-3xl bg-[radial-gradient(120%_80%_at_100%_0%,var(--vitrine-brilho),transparent_60%),linear-gradient(160deg,var(--vitrine-inicio),var(--vitrine-fim))] px-5 pt-5 pb-6 text-white lg:sticky lg:top-0 lg:h-dvh lg:grid-cols-none lg:grid-rows-[auto_1fr] lg:items-stretch lg:rounded-none lg:px-[clamp(32px,4vw,64px)] lg:py-10">
                <div className="relative z-10 text-[22px] lg:text-[26px]">{brand}</div>
                <div className="relative z-10 col-span-full grid gap-1 lg:col-auto lg:max-w-[420px] lg:gap-4 lg:self-center">
                    <Circles />
                    <p className="font-marca text-[40px] leading-[0.95] font-semibold tracking-[-0.03em] lg:text-[clamp(56px,7vw,96px)]">
                        {productName}
                    </p>
                    {productTagline && (
                        <p className="text-[17px] leading-[1.3] font-medium opacity-90 lg:text-[clamp(20px,2vw,24px)]">{productTagline}</p>
                    )}
                </div>
                <Rings />
            </aside>
            <main className="grid content-start justify-items-center px-5 pt-7 pb-10 lg:content-center lg:px-[clamp(24px,5vw,72px)] lg:py-12">
                <div className="w-full max-w-[420px]">
                    <WelcomeBadge productName={productName} />
                    <FlashNotice />
                    {children}
                </div>
            </main>
        </div>
    );
}

/** Os quatro círculos da logo, nas cores dela, subindo um depois do outro (sem animação para quem pede menos movimento). */
function Circles() {
    const circles = [
        { cx: 8, fill: 'var(--laranja-500)' },
        { cx: 15, fill: 'var(--verde-500)' },
        { cx: 22, fill: 'var(--petroleo-500)' },
        { cx: 29, fill: 'var(--ameixa-500)' },
    ];

    return (
        <svg viewBox="1 8 35 14" aria-hidden="true" className="mb-1 h-auto w-26 overflow-visible lg:mb-2 lg:w-full lg:max-w-[280px]">
            {circles.map(({ cx, fill }, index) => (
                <circle
                    key={cx}
                    cx={cx}
                    cy="15"
                    r="6"
                    fill={fill}
                    fillOpacity=".92"
                    className="animate-circulo-pula motion-reduce:animate-none"
                    style={{ animationDelay: `${index * 100}ms` }}
                />
            ))}
        </svg>
    );
}

/** Dois anéis claros no canto de baixo do painel, saindo pela borda, com um círculo na cor base do produto no centro. */
function Rings() {
    return (
        <div
            aria-hidden="true"
            className="absolute -right-18 -bottom-21 grid aspect-square w-50 place-items-center rounded-full bg-white/12 before:absolute before:inset-[16%] before:rounded-full before:bg-white/12 lg:right-[-28%] lg:bottom-[-26%] lg:w-[min(80%,520px)]"
        >
            <span className="bg-marca relative aspect-square w-[32%] rounded-full shadow-[0_20px_50px_-20px_rgba(0,0,0,0.45)]" />
        </div>
    );
}

/** Saudação acima do título: o símbolo com as quatro cores da logo e "Olá! Boas-vindas ao Liggo <produto>". */
function WelcomeBadge({ productName }: { productName: string }) {
    return (
        <span className="mb-4 inline-flex items-center gap-2 rounded-full bg-selecao py-1 pr-3 pl-1 text-[13px] font-semibold text-sobre-selecao">
            <span
                aria-hidden="true"
                className="size-6 rounded-full"
                style={{
                    background: 'conic-gradient(var(--laranja-500) 0 25%, var(--verde-500) 0 50%, var(--petroleo-500) 0 75%, var(--ameixa-500) 0)',
                }}
            />
            Olá! Boas-vindas ao Liggo {productName}
        </span>
    );
}
