import { Head, Link, useForm } from '@inertiajs/react';
import { AuthField, AuthHeading, PasswordField, SubmitButton } from '../../../components/AuthParts';
import { store } from '@/routes/liggo-id/login';
import { request as forgotPassword } from '@/routes/liggo-id/password';

/**
 * Login com e-mail e senha da conta Liggo ID. Os avisos (como o do link de nova senha enviado) aparecem pelo FlashNotice do AuthLayout.
 */
export default function Login() {
    const form = useForm({ email: '', password: '' });

    return (
        <>
            <Head title="Acesse sua conta" />
            <AuthHeading title="Acesse sua conta" />

            <form
                noValidate
                className="grid gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(store(), { onFinish: () => form.reset('password') });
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
                <PasswordField
                    label="Senha"
                    name="password"
                    autoComplete="current-password"
                    required
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                    error={form.errors.password}
                />
                <SubmitButton disabled={form.processing}>Entrar</SubmitButton>
            </form>

            <Link className="mt-5 inline-block text-[14px] font-semibold text-acao" href={forgotPassword()}>
                Esqueci minha senha
            </Link>
        </>
    );
}
