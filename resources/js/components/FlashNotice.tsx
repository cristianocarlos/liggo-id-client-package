import { usePage } from '@inertiajs/react';

/** Avisos da visita anterior (flash info e error). */
export default function FlashNotice() {
    const { flash } = usePage();

    if (!flash.error && !flash.info) {
        return null;
    }

    return (
        <div
            role={flash.error ? 'alert' : 'status'}
            className={`mb-5 rounded-lg px-4 py-3 text-[14px] ${flash.error ? 'bg-erro-fundo text-erro-texto' : 'bg-selecao text-texto'}`}
        >
            {flash.error ?? flash.info}
        </div>
    );
}
