import { Head, Link, useForm } from '@inertiajs/react';
import { AuthHeading } from '../../../components/AuthParts';
import { liggoIdOptions } from '../../../options';
import { login } from '@/routes/liggo-id';
import { store } from '@/routes/liggo-id/account/choose';

interface AccountOption {
    id: number;
    name: string;
}

/**
 * Escolha da conta, quando a pessoa usa o produto em mais de uma: cada conta com as iniciais na cor do produto.
 */
export default function ChooseAccount({ accounts }: { accounts: AccountOption[] }) {
    const form = useForm({ account_id: 0 });
    const { productName } = liggoIdOptions();

    return (
        <>
            <Head title="Escolha a conta" />
            <AuthHeading title="Em qual empresa?">
                O seu e-mail está em mais de uma empresa. Escolha com qual vai usar o {productName} agora. Para trocar depois, é preciso sair e entrar
                de novo.
            </AuthHeading>

            <ul className="grid gap-2">
                {accounts.map((account) => (
                    <li key={account.id}>
                        <button
                            type="button"
                            disabled={form.processing}
                            className="flex min-h-17 w-full items-center gap-3 rounded-xl border border-borda-controle px-4 py-3 text-left transition-colors hover:border-acao hover:bg-selecao disabled:opacity-60"
                            onClick={() => {
                                form.transform(() => ({ account_id: account.id }));
                                form.submit(store());
                            }}
                        >
                            <span
                                aria-hidden="true"
                                className="bg-marca text-sobre-marca grid size-11 shrink-0 place-items-center rounded-full text-[15px] font-bold"
                            >
                                {initials(account.name)}
                            </span>
                            <span className="font-semibold">{account.name}</span>
                            <span aria-hidden="true" className="ml-auto text-[20px] text-acao">
                                →
                            </span>
                        </button>
                    </li>
                ))}
            </ul>
            {form.errors.account_id && <p className="mt-3 text-[13px] text-erro-texto">{form.errors.account_id}</p>}

            <Link className="mt-5 inline-block text-[14px] font-semibold text-acao" href={login()}>
                <span aria-hidden="true">←</span> Entrar com outro e-mail
            </Link>
        </>
    );
}

/** Iniciais das duas primeiras palavras do nome da conta ("Grupo Horizonte" vira "GH"). */
function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
}
