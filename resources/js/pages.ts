/**
 * Páginas do pacote (liggo-id/auth/*, liggo-id/profile/Edit, liggo-id/errors/Forbidden), com as mesmas chaves do
 * import.meta.glob('./pages/**\/*.tsx') do app.tsx do produto, para juntar as duas listas no resolve do Inertia. Sem
 * eager: cada página vira um pedaço próprio do build, baixado só quando a tela abre.
 */
export const liggoIdPages = import.meta.glob('./pages/**/*.tsx');
