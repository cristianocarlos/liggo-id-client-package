/**
 * Força da senha calculada no navegador, só como guia para quem digita.
 * Quem decide se a senha vale é o servidor (Password::defaults() no AppServiceProvider).
 */

export type PasswordStrengthLevel = 1 | 2 | 3 | 4;

export interface PasswordRequirement {
    label: string;
    met: boolean;
}

export interface PasswordStrength {
    /** As mesmas regras de Password::min(10)->letters()->numbers(). */
    requirements: PasswordRequirement[];
    /** 1 = fraca, 2 = razoável, 3 = boa, 4 = forte; null com o campo vazio. */
    level: PasswordStrengthLevel | null;
}

const MINIMUM_LENGTH = 10;

/** Palavras óbvias em senhas brasileiras e do próprio produto. */
const COMMON_WORDS = [
    'senha',
    'password',
    'liggo',
    'admin',
    'acesso',
    'mudar',
    'teste',
    'brasil',
    'amor',
    'deus',
    'qwerty',
    'abc',
    'login',
    'usuario',
    'segredo',
    'bemvindo',
    'welcome',
    'letmein',
];

/** Sequências de teclado e do alfabeto; o inverso também conta. */
const SEQUENCES = ['abcdefghijklmnopqrstuvwxyz', '0123456789', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm'];

const LEET: Record<string, string> = {
    '0': 'o',
    '1': 'i',
    '3': 'e',
    '4': 'a',
    '5': 's',
    '7': 't',
    '@': 'a',
    $: 's',
    '!': 'i',
};

export function passwordStrength(password: string, personalWords: string[] = []): PasswordStrength {
    const characters = [...password];

    const requirements = [
        {
            label: `Pelo menos ${MINIMUM_LENGTH} caracteres`,
            met: characters.length >= MINIMUM_LENGTH,
        },
        { label: 'Letras', met: /\p{L}/u.test(password) },
        { label: 'Números', met: /\p{N}/u.test(password) },
    ];

    if (password === '') {
        return { requirements, level: null };
    }

    const lower = password.toLowerCase();
    const normalized = [...lower].map((character) => LEET[character] ?? character).join('');
    const words = [...COMMON_WORDS, ...personalWords.flatMap(splitPersonalWord)];

    const effectiveLength = characters.length - repeatedRunsPenalty(characters) - sequenceRunsPenalty([...lower]);

    let points = Math.min(effectiveLength, 16) + (characterClassCount(password) - 1) * 3;
    points -= words.filter((word) => lower.includes(word) || normalized.includes(word)).reduce((total, word) => total + word.length + 2, 0);
    points -= /(19|20)\d\d/.test(password) ? 2 : 0;

    let level: PasswordStrengthLevel = points < 10 ? 1 : points < 16 ? 2 : points < 21 ? 3 : 4;

    if (!requirements.every((requirement) => requirement.met)) {
        level = 1;
    }

    return { requirements, level };
}

/** Partes do nome e do e-mail com 3 letras ou mais: "ana.ribeiro@liggo.com.br" vira ana, ribeiro, liggo… */
function splitPersonalWord(value: string): string[] {
    return value
        .toLowerCase()
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .split(/[^\p{L}\p{N}]+/u)
        .filter((part) => part.length >= 3 && !['com', 'net', 'org'].includes(part));
}

/** Minúsculas, maiúsculas, números e símbolos: de 1 a 4. */
function characterClassCount(password: string): number {
    return [/\p{Ll}/u, /\p{Lu}/u, /\p{N}/u, /[^\p{L}\p{N}]/u].filter((pattern) => pattern.test(password)).length;
}

/** Repetições de 3 ou mais caracteres iguais ("aaa", "1111"). */
function repeatedRunsPenalty(characters: string[]): number {
    return runsPenalty(characters, (previous, current) => previous === current);
}

/** Sequências de 3 ou mais caracteres ("abc", "4321", "qwer"). */
function sequenceRunsPenalty(characters: string[]): number {
    return runsPenalty(characters, (previous, current) =>
        SEQUENCES.some((sequence) => sequence.includes(previous + current) || sequence.includes(current + previous)),
    );
}

/**
 * Cada sequência de n caracteres (n >= 3) desconta n - 2 do comprimento: do terceiro caractere
 * em diante ela não soma mais nada. Assim, acrescentar um caractere nunca deixa a senha mais fraca.
 */
function runsPenalty(characters: string[], continues: (previous: string, current: string) => boolean): number {
    let total = 0;
    let run = 1;

    for (let index = 1; index <= characters.length; index++) {
        if (index < characters.length && continues(characters[index - 1], characters[index])) {
            run++;
            continue;
        }

        if (run >= 3) {
            total += run - 2;
        }

        run = 1;
    }

    return total;
}
