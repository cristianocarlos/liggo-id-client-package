import { passwordStrength } from '../lib/passwordStrength';

const levels = {
    1: { label: 'Fraca', bar: 'bg-erro', text: 'text-erro-texto' },
    2: { label: 'Razoável', bar: 'bg-atencao', text: 'text-atencao-texto' },
    3: { label: 'Boa', bar: 'bg-grafico', text: 'text-sobre-selecao' },
    4: { label: 'Forte', bar: 'bg-sucesso', text: 'text-sucesso-texto' },
} as const;

/**
 * Regras obrigatórias da senha, marcadas enquanto a pessoa digita, e uma barra de força.
 * personalWords (nome, e-mail) deixam a senha mais fraca quando aparecem nela.
 */
export default function PasswordStrengthMeter({ id, password, personalWords = [] }: { id?: string; password: string; personalWords?: string[] }) {
    const { requirements, level } = passwordStrength(password, personalWords);
    const current = level ? levels[level] : null;

    return (
        <div id={id} className="grid gap-2">
            <div className="flex items-center gap-3">
                <div className="grid flex-1 grid-cols-4 gap-1" aria-hidden="true">
                    {[1, 2, 3, 4].map((segment) => (
                        <span key={segment} className={`h-1 rounded-full ${current && level && segment <= level ? current.bar : 'bg-borda'}`} />
                    ))}
                </div>
                <span
                    aria-live="polite"
                    className={`min-w-[68px] text-right text-[13px] font-semibold ${current ? current.text : 'text-texto-suave'}`}
                >
                    {current ? current.label : ''}
                    {current && <span className="sr-only"> (força da senha)</span>}
                </span>
            </div>
            <ul className="m-0 flex list-none flex-wrap gap-x-4 gap-y-1 p-0 text-[13px]">
                {requirements.map((requirement) => (
                    <li key={requirement.label} className={requirement.met ? 'text-sucesso-texto' : 'text-texto-suave'}>
                        <span aria-hidden="true">{requirement.met ? '✓' : '○'}</span> {requirement.label}
                        <span className="sr-only">{requirement.met ? ': cumprido' : ': pendente'}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
