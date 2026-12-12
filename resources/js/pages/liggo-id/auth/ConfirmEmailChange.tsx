import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AuthHeading, SubmitButton } from '../../../components/AuthParts';
import { login } from '@/routes/liggo-id';
import { liggoIdOptions } from '../../../options';
import { confirm } from '@/routes/liggo-id/email-change';

interface ConfirmEmailChangeProps {
    token: string;
    /** A troca do link, quando ele vale. */
    change: { firstName: string; currentEmail: string; newEmail: string } | null;
    /** Já entrou no produto neste navegador. */
    signedIn: boolean;
    /** Início do produto (config liggo-id.home_route). */
    homeUrl: string;
    /** Por que o link não abre (usado, cancelado, vencido ou Liggo ID fora do ar). */
    problem: { title: string; message: string } | null;
}

/**
 * Confirmação do novo e-mail pelo link. Só o botão confirma, para leitores automáticos de link não confirmarem sozinhos.
 */
export default function ConfirmEmailChange({ token, change, signedIn, homeUrl, problem }: ConfirmEmailChangeProps) {
    const form = useForm({});
    const emailError = usePage().props.errors.email;
    const back = signedIn ? (
        <Link className="mt-5 inline-block text-[14px] font-semibold text-car" href={homeUrl}>
            Voltar para o {liggoIdOptions().productName}
        </Link>
    ) : (
        <Link className="mt-5 inline-block text-[14px] font-semibold text-car" href={login()}>
            Voltar para o login
        </Link>
    );

    if (!change) {
        return (
            <>
                <Head title={problem?.title ?? 'Link inválido'} />
                <AuthHeading title={problem?.title ?? 'Link inválido'}>
                    {problem?.message} Se ainda quiser trocar o e-mail, peça um novo link no Meu perfil.
                </AuthHeading>
                {back}
            </>
        );
    }

    return (
        <>
            <Head title="Confirmar novo e-mail" />
            <AuthHeading title="Confirmar novo e‑mail">{change.firstName}, confirme a troca do seu e-mail de login. Ele vale em todos os produtos Liggo.</AuthHeading>

            <dl className="mb-6 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 rounded-lg border border-line px-4 py-3.5 text-[15px]">
                <dt className="text-mut">De</dt>
                <dd className="text-mut line-through decoration-mut/50 [overflow-wrap:anywhere]">{change.currentEmail}</dd>
                <dt className="text-mut">Para</dt>
                <dd className="font-semibold [overflow-wrap:anywhere]">{change.newEmail}</dd>
            </dl>

            <form
                noValidate
                className="grid gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(confirm(token));
                }}
            >
                {emailError && (
                    <p role="alert" className="text-[14px] text-red">
                        {emailError}
                    </p>
                )}
                <SubmitButton disabled={form.processing}>Confirmar novo e-mail</SubmitButton>
            </form>

            {back}
        </>
    );
}
