import { Head, Link, useForm } from '@inertiajs/react';
import { AuthHeading, CodeField, SubmitButton } from '../../../components/AuthParts';
import { login } from '@/routes/liggo-id';
import { resend, store } from '@/routes/liggo-id/two-factor/email';

/**
 * Antes do primeiro cadastro do 2FA: o código de 6 dígitos enviado ao e-mail da pessoa.
 */
export default function EmailVerification() {
    const form = useForm({ code: '' });
    /** "Enviar outro código" tem o próprio formulário: o erro dele (muitos envios, desafio vencido) aparece no campo do código. */
    const resendForm = useForm({});

    return (
        <>
            <Head title="Confirme o seu e-mail" />
            <AuthHeading title="Confirme o seu e-mail">
                Antes de proteger o seu acesso, digite o código de 6 números que mandamos para o seu e-mail. Ele vale por 10 minutos.
            </AuthHeading>

            <form
                noValidate
                className="grid gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    resendForm.clearErrors();
                    form.submit(store(), { onError: () => form.reset('code') });
                }}
            >
                <CodeField
                    autoFocus
                    value={form.data.code}
                    onChange={(value) => form.setData('code', value)}
                    error={form.errors.code ?? (resendForm.errors as Record<string, string | undefined>).code}
                />
                <SubmitButton disabled={form.processing}>Confirmar</SubmitButton>
            </form>

            <div className="mt-5 flex flex-wrap items-center justify-between gap-3 text-[14px] font-semibold">
                <button
                    type="button"
                    className="cursor-pointer text-acao disabled:cursor-default disabled:opacity-60"
                    disabled={resendForm.processing}
                    onClick={() => {
                        form.clearErrors();
                        resendForm.submit(resend(), { preserveScroll: true });
                    }}
                >
                    {resendForm.processing ? 'Enviando…' : 'Enviar outro código'}
                </button>
                <Link className="text-acao" href={login()}>
                    <span aria-hidden="true">←</span> Voltar para o login
                </Link>
            </div>
        </>
    );
}
