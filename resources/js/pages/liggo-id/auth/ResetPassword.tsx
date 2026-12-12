import { Head, Link, useForm } from '@inertiajs/react';
import { AuthHeading, PasswordField, SubmitButton } from '../../../components/AuthParts';
import { login } from '@/routes/liggo-id';
import { update } from '@/routes/liggo-id/password';

interface ResetPasswordProps {
    token: string;
    /** Pessoa do link, quando ele vale. */
    user: { email: string } | null;
    /** Por que o link não abre (vencido, usado, cancelado ou Liggo ID fora do ar). */
    problem: { title: string; message: string } | null;
}

/**
 * Nova senha pelo link do e-mail, com a confirmação. Link que não vale mais mostra só a explicação e a volta para o login.
 */
export default function ResetPassword({ token, user, problem }: ResetPasswordProps) {
    const form = useForm({ password: '', password_confirmation: '' });

    if (!user) {
        return (
            <>
                <Head title={problem?.title ?? 'Link inválido'} />
                <AuthHeading title={problem?.title ?? 'Link inválido'}>{problem?.message}</AuthHeading>

                <Link className="block text-[14px] font-semibold text-car" href={login()}>
                    Voltar para o login
                </Link>
            </>
        );
    }

    return (
        <>
            <Head title="Nova senha" />
            <AuthHeading title="Redefinir senha">
                Crie uma nova senha para o seu login (<strong className="font-semibold text-ink">{user.email}</strong>).
            </AuthHeading>

            <form
                noValidate
                className="grid gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(update(token), { onFinish: () => form.reset('password', 'password_confirmation') });
                }}
            >
                <PasswordField
                    label="Nova senha"
                    name="password"
                    autoComplete="new-password"
                    autoFocus
                    required
                    strengthMeter={{ personalWords: [user.email] }}
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                    error={form.errors.password}
                />
                <PasswordField
                    label="Repita a senha"
                    name="password_confirmation"
                    autoComplete="new-password"
                    required
                    value={form.data.password_confirmation}
                    onChange={(event) => form.setData('password_confirmation', event.target.value)}
                    error={form.errors.password_confirmation}
                />
                <SubmitButton disabled={form.processing}>Salvar nova senha</SubmitButton>
            </form>

            <Link className="mt-5 inline-block text-[14px] font-semibold text-car" href={login()}>
                Voltar para o login
            </Link>
        </>
    );
}
