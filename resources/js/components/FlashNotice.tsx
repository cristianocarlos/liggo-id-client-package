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
            className={`mb-5 rounded-lg px-3.5 py-2.5 text-[14px] ${flash.error ? 'bg-red/10 text-red' : 'bg-tint text-ink'}`}
        >
            {flash.error ?? flash.info}
        </div>
    );
}
