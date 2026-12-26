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
            <AuthHeading title="Proteja o seu acesso">A sua empresa pede a verificação em duas etapas. Leva um minuto.</AuthHeading>

            <ol className="mb-5 grid gap-2 text-[14px] text-texto-suave">
                {[
                    'Instale um aplicativo autenticador no celular (Google Authenticator, Microsoft Authenticator ou outro).',
                    'No aplicativo, leia o QR code abaixo.',
                    'Digite o código de 6 números que o aplicativo mostrar.',
                ].map((step, index) => (
                    <li key={step} className="flex items-start gap-3">
                        <span
                            aria-hidden="true"
                            className="grid size-6 shrink-0 place-items-center rounded-full bg-selecao text-[13px] font-bold text-sobre-selecao"
                        >
                            {index + 1}
                        </span>
                        {step}
                    </li>
                ))}
            </ol>

            {/* O SVG vem da API do Liggo ID, fonte confiável. */}
            <div className="mx-auto mb-4 size-[200px] rounded-lg bg-white p-2 [&>svg]:size-full" dangerouslySetInnerHTML={{ __html: qrCodeSvg }} />
            <p className="mb-5 text-center text-[13px] text-texto-suave">
                Não consegue ler? Digite esta chave no aplicativo:
                <code className="mt-1 block font-mono text-[13px] tracking-wider break-all text-texto">{secret}</code>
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

            <Link className="mt-5 inline-block text-[14px] font-semibold text-acao" href={login()}>
                <span aria-hidden="true">←</span> Voltar para o login
            </Link>
        </>
    );
}
