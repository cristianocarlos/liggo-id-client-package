<?php

namespace Liggo\IdClient;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Liggo\IdClient\Http\Middleware\EnsureLiggoLogin;
use Liggo\IdClient\Http\Middleware\RedirectIfLiggoLogin;
use Liggo\IdClient\Http\Middleware\RequireScopes;

/**
 * Liga o pacote ao produto (descoberto pelo Composer): config liggo-id, middlewares liggo.auth, liggo.guest e
 * liggo.scope, e a pasta das páginas do pacote no Inertia. As rotas não entram sozinhas: o produto chama
 * LiggoId::routes() no routes/web.php.
 */
class LiggoIdServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/liggo-id.php', 'liggo-id');
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('liggo.auth', EnsureLiggoLogin::class);
        $router->aliasMiddleware('liggo.guest', RedirectIfLiggoLogin::class);
        $router->aliasMiddleware('liggo.scope', RequireScopes::class);

        // Páginas liggo-id/* (resources/js/pages/liggo-id), para o assertInertia achar o arquivo nos testes.
        config(['inertia.pages.paths' => [
            ...(array) config('inertia.pages.paths', [resource_path('js/pages')]),
            __DIR__.'/../resources/js/pages',
        ]]);

        $this->publishes([
            __DIR__.'/../config/liggo-id.php' => config_path('liggo-id.php'),
        ], 'liggo-id-config');
    }
}
