import { Head, Link, router, useForm } from '@inertiajs/react';
import { AuthHeading, CodeField, SubmitButton } from '../../../components/AuthParts';
import { login } from '@/routes/liggo-id';
import { resend, store } from '@/routes/liggo-id/two-factor/email';

/**
 * Antes do primeiro cadastro do 2FA: o código de 6 dígitos enviado ao e-mail da pessoa.
 */
export default function EmailVerification() {
    const form = useForm({ code: '' });

    return (
        <>
            <Head title="Confirme o seu e-mail" />
            <AuthHeading title="Confirme o seu e-mail">
                Antes de configurar o 2FA, digite o código de 6 dígitos que enviamos para o seu e-mail. Ele vale por 10 minutos.
            </AuthHeading>

            <form
                noValidate
                className="grid gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(store(), { onError: () => form.reset('code') });
                }}
            >
                <CodeField autoFocus value={form.data.code} onChange={(value) => form.setData('code', value)} error={form.errors.code} />
                <SubmitButton disabled={form.processing}>Confirmar</SubmitButton>
            </form>

            <div className="mt-5 flex flex-wrap items-center justify-between gap-3 text-[14px] font-semibold">
                <button type="button" className="cursor-pointer text-car" onClick={() => router.post(resend())}>
                    Enviar outro código
                </button>
                <Link className="text-car" href={login()}>
                    Voltar ao login
                </Link>
            </div>
        </>
    );
}
