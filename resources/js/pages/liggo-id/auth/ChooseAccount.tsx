import { Head, Link, useForm } from '@inertiajs/react';
import { AuthHeading } from '../../../components/AuthParts';
import { login } from '@/routes/liggo-id';
import { store } from '@/routes/liggo-id/account/choose';

interface AccountOption {
    id: number;
    name: string;
}

/**
 * Escolha da conta, quando a pessoa usa o produto em mais de uma.
 */
export default function ChooseAccount({ accounts }: { accounts: AccountOption[] }) {
    const form = useForm({ account_id: 0 });

    return (
        <>
            <Head title="Escolha a conta" />
            <AuthHeading title="Escolha a conta">
                Você administra mais de uma conta. Será necessário sair e fazer o login novamente caso queira trocar.
            </AuthHeading>

            <ul className="grid gap-2">
                {accounts.map((account) => (
                    <li key={account.id}>
                        <button
                            type="button"
                            disabled={form.processing}
                            className="flex w-full items-center gap-3 rounded-lg border border-borda-controle px-4 py-3 text-left transition-colors hover:border-acao disabled:opacity-60"
                            onClick={() => {
                                form.transform(() => ({ account_id: account.id }));
                                form.submit(store());
                            }}
                        >
                            <span className="font-semibold">{account.name}</span>
                        </button>
                    </li>
                ))}
            </ul>
            {form.errors.account_id && <p className="mt-3 text-[13px] text-erro-texto">{form.errors.account_id}</p>}

            <Link className="mt-5 inline-block text-[14px] font-semibold text-acao" href={login()}>
                Voltar ao login
            </Link>
        </>
    );
}
