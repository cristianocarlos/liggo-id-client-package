import { Head, Link } from '@inertiajs/react';

/**
 * 403: o token da pessoa não tem os escopos que a tela exige.
 */
export default function Forbidden({ missingScopes, homeUrl }: { missingScopes: string[]; homeUrl: string }) {
    return (
        <>
            <Head title="Sem permissão" />
            <div className="max-w-[560px]">
                <h1>Sem permissão</h1>
                <p className="mt-3 text-texto-suave">O seu acesso nesta conta não permite abrir esta tela. Faltam os escopos:</p>
                <ul className="mt-3 grid gap-1.5">
                    {missingScopes.map((scope) => (
                        <li key={scope}>
                            <code className="rounded bg-superficie-sutil px-1.5 py-0.5 font-mono text-[13px]">{scope}</code>
                        </li>
                    ))}
                </ul>
                <Link className="mt-6 inline-block font-semibold text-acao" href={homeUrl}>
                    Voltar ao início
                </Link>
            </div>
        </>
    );
}
