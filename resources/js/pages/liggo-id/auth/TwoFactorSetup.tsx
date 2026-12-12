import { Head, Link, useForm } from '@inertiajs/react';
import { AuthHeading, CodeField, SubmitButton } from '../../../components/AuthParts';
import { login } from '@/routes/liggo-id';
import { store } from '@/routes/liggo-id/two-factor/setup';

/**
 * Configuração do 2FA no primeiro login: ler o QR code (ou digitar a chave) e confirmar com o primeiro código.
 */
export default function TwoFactorSetup({ secret, qrCodeSvg }: { secret: string; qrCodeSvg: string }) {
    const form = useForm({ code: '' });

    return (
        <>
            <Head title="Configurar a verificação em duas etapas" />
            <AuthHeading title="Configurar a verificação em duas etapas">
                Leia o QR code com o seu aplicativo autenticador e digite o código que ele mostrar.
            </AuthHeading>

            {/* O SVG vem da API do Liggo ID, fonte confiável. */}
            <div
                className="mx-auto mb-4 size-[200px] rounded-lg bg-white p-2 [&>svg]:size-full"
                dangerouslySetInnerHTML={{ __html: qrCodeSvg }}
            />
            <p className="mb-5 text-center text-[13px] text-mut">
                Sem câmera? Digite a chave:
                <code className="mt-1 block font-mono text-[13px] tracking-wider break-all text-ink">{secret}</code>
            </p>

            <form
                noValidate
                className="grid gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(store(), { onError: () => form.reset('code') });
                }}
            >
                <CodeField value={form.data.code} onChange={(value) => form.setData('code', value)} error={form.errors.code} />
                <SubmitButton disabled={form.processing}>Ativar e entrar</SubmitButton>
            </form>

            <Link className="mt-5 inline-block text-[14px] font-semibold text-car" href={login()}>
                Voltar ao login
            </Link>
        </>
    );
}
