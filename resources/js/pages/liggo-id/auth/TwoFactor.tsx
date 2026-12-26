import { Head, Link, useForm } from '@inertiajs/react';
import { AuthHeading, CodeField, SubmitButton } from '../../../components/AuthParts';
import { login } from '@/routes/liggo-id';
import { store } from '@/routes/liggo-id/two-factor';

/**
 * Código de 6 dígitos do aplicativo autenticador.
 */
export default function TwoFactor() {
    const form = useForm({ code: '' });

    return (
        <>
            <Head title="Código de verificação" />
            <AuthHeading title="Só mais um passo">
                Abra o aplicativo autenticador no celular e digite o código de 6 números que aparece para a Liggo.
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

            <Link className="mt-5 inline-block text-[14px] font-semibold text-acao" href={login()}>
                <span aria-hidden="true">←</span> Voltar para o login
            </Link>
        </>
    );
}
