import { Head, Link, useForm } from '@inertiajs/react';
import { AuthField, AuthHeading, SubmitButton } from '../../../components/AuthParts';
import { login } from '@/routes/liggo-id';
import { email } from '@/routes/liggo-id/password';

/**
 * "Esqueci minha senha": pede o e-mail com o link para criar uma nova senha, que abre no Liggo ID (gestão da
 * conta), não no produto.
 */
export default function ForgotPassword() {
    const form = useForm({ email: '' });

    return (
        <>
            <Head title="Esqueci minha senha" />
            <AuthHeading title="Vamos criar uma senha nova">Informe o seu e-mail. Mandamos um link para você criar a senha nova.</AuthHeading>

            <form
                noValidate
                className="grid gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(email());
                }}
            >
                <AuthField
                    label="E-mail"
                    name="email"
                    type="email"
                    autoComplete="username"
                    autoFocus
                    required
                    value={form.data.email}
                    onChange={(event) => form.setData('email', event.target.value)}
                    error={form.errors.email}
                />
                <SubmitButton disabled={form.processing}>Enviar o link</SubmitButton>
            </form>

            <Link className="mt-5 inline-block text-[14px] font-semibold text-acao" href={login()}>
                <span aria-hidden="true">←</span> Voltar para o login
            </Link>
        </>
    );
}
