import type { InputHTMLAttributes, ReactNode } from 'react';
import { useState } from 'react';
import PasswordStrengthMeter from './PasswordStrengthMeter';

/** Título e subtítulo das telas de login. */
export function AuthHeading({ title, children }: { title: string; children?: ReactNode }) {
    return (
        <div className="mb-6">
            <h1 className="text-[clamp(28px,3vw,36px)]">{title}</h1>
            {children && <p className="mt-2 text-texto-suave">{children}</p>}
        </div>
    );
}

/** Campo com rótulo e mensagem de erro. */
export function AuthField({ label, error, id, className = '', ...input }: InputHTMLAttributes<HTMLInputElement> & { label: string; error?: string }) {
    const fieldId = id ?? input.name;

    return (
        <label className="grid gap-1.5" htmlFor={fieldId}>
            <span className="text-[14px] font-semibold">{label}</span>
            <input
                id={fieldId}
                aria-invalid={error ? true : undefined}
                className={`h-11 rounded-lg border border-borda-controle bg-superficie px-3 text-texto outline-none focus:border-acao aria-invalid:border-erro ${className}`}
                {...input}
            />
            {error && <span className="text-[13px] text-erro-texto">{error}</span>}
        </label>
    );
}

/**
 * Campo do código de 6 dígitos do aplicativo autenticador, como no Liggo ID: só números, texto grande, espaçado e centralizado.
 */
export function CodeField({
    error,
    value,
    onChange,
    autoFocus,
}: {
    error?: string;
    value: string;
    onChange: (value: string) => void;
    autoFocus?: boolean;
}) {
    return (
        <AuthField
            label="Código"
            name="code"
            error={error}
            value={value}
            onChange={(event) => onChange(event.target.value.replace(/\D/g, '').slice(0, 6))}
            inputMode="numeric"
            autoComplete="one-time-code"
            maxLength={6}
            autoFocus={autoFocus}
            required
            className="text-center font-mono text-2xl tracking-[0.45em]"
        />
    );
}

type PasswordFieldProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'type'> & {
    label: string;
    error?: string;
    /** Mostra o medidor de força do Liggo ID embaixo do campo; personalWords (e-mail) deixam a senha mais fraca quando aparecem nela. */
    strengthMeter?: { personalWords: string[] };
};

/** Campo de senha com o botão "Mostrar"/"Ocultar", como no Liggo ID. */
export function PasswordField({ label, error, id, strengthMeter, ...input }: PasswordFieldProps) {
    const fieldId = id ?? input.name;
    const [visible, setVisible] = useState(false);
    const hintId = strengthMeter ? `${fieldId}-hint` : undefined;

    return (
        <div className="grid gap-1.5">
            <label className="text-[14px] font-semibold" htmlFor={fieldId}>
                {label}
            </label>
            <span className="relative block">
                <input
                    id={fieldId}
                    type={visible ? 'text' : 'password'}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={hintId}
                    className="h-11 w-full rounded-lg border border-borda-controle bg-superficie px-3 pr-[84px] text-texto outline-none focus:border-acao aria-invalid:border-erro"
                    {...input}
                />
                <button
                    type="button"
                    onClick={() => setVisible((value) => !value)}
                    aria-controls={fieldId}
                    className="absolute top-1/2 right-1.5 inline-flex min-h-8 -translate-y-1/2 items-center rounded-md px-2 text-[14px] font-semibold text-acao hover:bg-selecao"
                >
                    {visible ? 'Ocultar' : 'Mostrar'}
                </button>
            </span>
            {strengthMeter && <PasswordStrengthMeter id={hintId} password={String(input.value ?? '')} personalWords={strengthMeter.personalWords} />}
            {error && <span className="text-[13px] text-erro-texto">{error}</span>}
        </div>
    );
}

/** Botão principal dos formulários de login. */
export function SubmitButton({ disabled, children }: { disabled?: boolean; children: ReactNode }) {
    return (
        <button
            type="submit"
            disabled={disabled}
            className="h-11 rounded-lg bg-acao px-4 font-semibold text-sobre-acao transition-opacity disabled:opacity-60"
        >
            {children}
        </button>
    );
}
