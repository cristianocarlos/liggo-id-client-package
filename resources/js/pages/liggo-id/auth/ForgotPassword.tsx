import { Head, Link, useForm } from '@inertiajs/react';
import { AuthField, AuthHeading, SubmitButton } from '../../../components/AuthParts';
import { login } from '@/routes/liggo-id';
import { email } from '@/routes/liggo-id/password';

/**
 * "Esqueci minha senha": pede o e-mail com o link para criar uma nova senha, que abre no Liggo ID (administração da
 * conta), não no produto.
 */
export default function ForgotPassword() {
    const form = useForm({ email: '' });

    return (
        <>
            <Head title="Esqueci minha senha" />
            <AuthHeading title="Esqueci minha senha">
                Informe seu e-mail e receba um link para criar uma nova senha.
            </AuthHeading>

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
                <SubmitButton disabled={form.processing}>Enviar link</SubmitButton>
            </form>

            <Link className="mt-5 inline-block text-[14px] font-semibold text-car" href={login()}>
                Voltar para o login
            </Link>
        </>
    );
}
