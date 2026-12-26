import { Head, Link, useForm } from '@inertiajs/react';
import { AuthField, AuthHeading, PasswordField, SubmitButton } from '../../../components/AuthParts';
import { store } from '@/routes/liggo-id/login';
import { request as forgotPassword } from '@/routes/liggo-id/password';

/**
 * Login com e-mail e senha da conta Liggo ID. Os avisos (como o do link de nova senha enviado) aparecem pelo FlashNotice do AuthLayout.
 * Embaixo, a ajuda para quem chega pela primeira vez: o acesso começa pelo convite que a pessoa recebe por e-mail.
 */
export default function Login() {
    const form = useForm({ email: '', password: '' });

    return (
        <>
            <Head title="Entrar" />
            <AuthHeading title="Que bom ter você aqui">Entre com o seu e-mail e a sua senha.</AuthHeading>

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

            <p className="mt-6 flex items-start gap-3 rounded-xl bg-superficie-sutil px-4 py-3 text-[14px] text-texto-suave">
                <span
                    aria-hidden="true"
                    className="grid size-6 shrink-0 place-items-center rounded-full bg-selecao text-[13px] font-bold text-sobre-selecao"
                >
                    ?
                </span>
                <span>
                    <strong className="font-semibold text-texto">Primeira vez por aqui?</strong> Procure o convite que chegou no seu e-mail. Se não
                    achar, peça um novo para quem cuida da conta na sua empresa.
                </span>
            </p>
        </>
    );
}
