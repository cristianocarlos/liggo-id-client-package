import { Head, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { AuthField, PasswordField, SubmitButton } from '../../../components/AuthParts';
import { update as updateProfile } from '@/routes/liggo-id/profile';
import { destroy as cancelEmailChange, resend as resendEmailChange, store as requestEmailChange } from '@/routes/liggo-id/profile/email';
import { update as updatePassword } from '@/routes/liggo-id/profile/password';
import { liggoIdOptions } from '../../../options';

interface PendingEmail {
    email: string;
    /** ISO 8601. */
    expires_at: string;
}

interface Profile {
    name: string;
    email: string;
    two_factor_enabled: boolean;
    pending_email: PendingEmail | null;
}

interface ProfileEditProps {
    /** null quando o Liggo ID não respondeu. */
    profile: Profile | null;
    problem: string | null;
}

/**
 * Meu perfil: nome, e-mail (confirmado pelo link enviado ao novo endereço) e senha. Os dados são do login Liggo ID.
 */
export default function ProfileEdit({ profile, problem }: ProfileEditProps) {
    const auth = usePage().props.auth;

    if (!profile) {
        return (
            <>
                <Head title="Meu perfil" />
                <h1 className="text-[clamp(28px,3.4vw,36px)]">Meu perfil</h1>
                <p role="alert" className="mt-4 max-w-[34em] text-texto-suave">
                    {problem} Recarregue a página para tentar de novo.
                </p>
            </>
        );
    }

    return (
        <>
            <Head title="Meu perfil" />

            <header className="flex flex-col gap-5 sm:flex-row sm:items-center sm:gap-7">
                {liggoIdOptions().profileAvatar?.(profile.name)}
                <div className="min-w-0">
                    <h1 className="text-[clamp(28px,3.4vw,38px)] [overflow-wrap:anywhere]">{profile.name}</h1>
                    <p className="mt-1.5 text-[17px] [overflow-wrap:anywhere] text-texto">{profile.email}</p>
                    {auth && (
                        <p className="mt-1 text-[14px] text-texto-suave">
                            {auth.role} em {auth.account.name}.{' '}
                            {profile.two_factor_enabled ? 'Verificação em duas etapas ligada.' : 'Verificação em duas etapas desligada.'}
                        </p>
                    )}
                </div>
            </header>

            <p className="mt-7 max-w-[46rem] text-[14px] text-texto-suave">
                Estes dados são do seu login Liggo ID: o que você trocar aqui vale em todos os produtos Liggo.
            </p>

            <div className="mt-8 max-w-[46rem]">
                <PersonalData name={profile.name} />
                <Email email={profile.email} pending={profile.pending_email} />
                <Password personalWords={[profile.name, profile.email]} />
            </div>
        </>
    );
}

/** Bloco do perfil: título e explicação à esquerda, formulário à direita; empilha no celular. */
function Section({ id, title, description, children }: { id: string; title: string; description: ReactNode; children: ReactNode }) {
    return (
        <section aria-labelledby={id} className="grid gap-x-12 gap-y-4 border-t border-borda py-8 md:grid-cols-[minmax(0,15rem)_minmax(0,28rem)]">
            <div>
                <h2 id={id} className="text-[19px]">
                    {title}
                </h2>
                <p className="mt-1.5 text-[14px] text-texto-suave">{description}</p>
            </div>
            <div className="min-w-0">{children}</div>
        </section>
    );
}

function onSubmit(handler: () => void) {
    return (event: FormEvent) => {
        event.preventDefault();
        handler();
    };
}

function PersonalData({ name }: { name: string }) {
    const form = useForm({ name });

    return (
        <Section id="perfil-dados" title="Dados pessoais" description="O nome aparece para a sua equipe e no histórico de atividades.">
            <form noValidate className="grid gap-4" onSubmit={onSubmit(() => form.submit(updateProfile(), { preserveScroll: true }))}>
                <AuthField
                    label="Nome completo"
                    name="name"
                    autoComplete="name"
                    required
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                    error={form.errors.name}
                />
                <div>
                    <SubmitButton disabled={form.processing || !form.isDirty}>Salvar dados</SubmitButton>
                </div>
            </form>
        </Section>
    );
}

function formatExpiry(iso: string): string {
    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return date.toLocaleString('pt-BR', {
        day: 'numeric',
        month: 'long',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/** A troca pendente já venceu (a API mostra a mais recente, mesmo vencida). */
function isExpired(iso: string): boolean {
    const date = new Date(iso);

    return !Number.isNaN(date.getTime()) && date.getTime() < Date.now();
}

function Email({ email, pending }: { email: string; pending: PendingEmail | null }) {
    const form = useForm({ email: '', current_password: '' });
    const [processing, setProcessing] = useState(false);
    const visit = {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
    };

    return (
        <Section
            id="perfil-email"
            title="E-mail"
            description="É com ele que você entra. O novo e-mail só passa a valer depois que você abrir o link que enviamos para ele."
        >
            {pending ? (
                <div role="status" className="rounded-lg bg-selecao px-4 py-4 text-[14px]">
                    {isExpired(pending.expires_at) ? (
                        <p className="[overflow-wrap:anywhere]">
                            O link para <strong className="font-semibold">{pending.email}</strong> venceu sem ser aberto. Reenvie para receber outro,
                            ou cancele a troca. Você continua entrando com {email}.
                        </p>
                    ) : (
                        <p className="[overflow-wrap:anywhere]">
                            Aguardando a confirmação de <strong className="font-semibold">{pending.email}</strong>. Abra o link que enviamos para esse
                            endereço
                            {formatExpiry(pending.expires_at) && <> até {formatExpiry(pending.expires_at)}</>}. Até lá, você continua entrando com{' '}
                            {email}.
                        </p>
                    )}
                    <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2">
                        <button
                            type="button"
                            disabled={processing}
                            className="font-semibold text-acao disabled:opacity-60"
                            onClick={() => router.visit(resendEmailChange(), visit)}
                        >
                            Reenviar link
                        </button>
                        <button
                            type="button"
                            disabled={processing}
                            className="font-semibold text-texto-suave hover:text-texto disabled:opacity-60"
                            onClick={() => router.visit(cancelEmailChange(), visit)}
                        >
                            Cancelar troca
                        </button>
                    </div>
                </div>
            ) : (
                <form
                    noValidate
                    className="grid gap-4"
                    onSubmit={onSubmit(() =>
                        form.submit(requestEmailChange(), {
                            preserveScroll: true,
                            onSuccess: () => form.reset(),
                            onFinish: () => form.reset('current_password'),
                        }),
                    )}
                >
                    <AuthField
                        label="Novo e-mail"
                        name="email"
                        type="email"
                        autoComplete="email"
                        required
                        value={form.data.email}
                        onChange={(event) => form.setData('email', event.target.value)}
                        error={form.errors.email}
                    />
                    <PasswordField
                        label="Senha atual"
                        name="email_current_password"
                        autoComplete="current-password"
                        required
                        value={form.data.current_password}
                        onChange={(event) => form.setData('current_password', event.target.value)}
                        error={form.errors.current_password}
                    />
                    <div>
                        <SubmitButton disabled={form.processing}>Enviar link de confirmação</SubmitButton>
                    </div>
                </form>
            )}
        </Section>
    );
}

function Password({ personalWords }: { personalWords: string[] }) {
    const form = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    return (
        <Section id="perfil-senha" title="Senha" description="Ao trocar, os outros logins com a senha antiga são encerrados. Este continua aberto.">
            <form
                noValidate
                className="grid gap-4"
                onSubmit={onSubmit(() =>
                    form.submit(updatePassword(), {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                        onError: () => form.reset('current_password'),
                    }),
                )}
            >
                <PasswordField
                    label="Senha atual"
                    name="current_password"
                    autoComplete="current-password"
                    required
                    value={form.data.current_password}
                    onChange={(event) => form.setData('current_password', event.target.value)}
                    error={form.errors.current_password}
                />
                <PasswordField
                    label="Nova senha"
                    name="password"
                    autoComplete="new-password"
                    required
                    strengthMeter={{ personalWords }}
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                    error={form.errors.password}
                />
                <PasswordField
                    label="Repita a nova senha"
                    name="password_confirmation"
                    autoComplete="new-password"
                    required
                    value={form.data.password_confirmation}
                    onChange={(event) => form.setData('password_confirmation', event.target.value)}
                    error={form.errors.password_confirmation}
                />
                <div>
                    <SubmitButton disabled={form.processing}>Trocar senha</SubmitButton>
                </div>
            </form>
        </Section>
    );
}
