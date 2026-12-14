<?php

namespace Liggo\IdClient;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Liggo\IdClient\Http\Middleware\EnsureLiggoLogin;
use Liggo\IdClient\Http\Middleware\RedirectIfLiggoLogin;
use Liggo\IdClient\Http\Middleware\RequireScopes;

/**
 * Liga o pacote ao produto (descoberto pelo Composer): config liggo-id, middlewares liggo.auth, liggo.guest e
 * liggo.scope, os limites de envio das rotas do pacote e a pasta das páginas do pacote no Inertia. As rotas não entram sozinhas: o produto chama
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

        $this->configureRateLimiting();

        // Páginas liggo-id/* (resources/js/pages/liggo-id), para o assertInertia achar o arquivo nos testes.
        config(['inertia.pages.paths' => [
            ...(array) config('inertia.pages.paths', [resource_path('js/pages')]),
            __DIR__.'/../resources/js/pages',
        ]]);

        $this->publishes([
            __DIR__.'/../config/liggo-id.php' => config_path('liggo-id.php'),
        ], 'liggo-id-config');
    }

    /**
     * Limites por IP de quem acessa nas rotas do pacote (config liggo-id.throttle). Acima deles, volta à tela com o
     * aviso, sem chamar a API: um script não esgota a cota do produto, que é a mesma de todo mundo.
     */
    private function configureRateLimiting(): void
    {
        foreach (['login', 'forgot_password', 'profile'] as $name) {
            RateLimiter::for('liggo-id.'.$name, fn (Request $request): Limit => Limit::perMinute((int) config('liggo-id.throttle.'.$name))
                ->by($name.'|'.$request->ip())
                ->response(function (): RedirectResponse {
                    Inertia::flash('error', 'Muitas tentativas em pouco tempo. Espere um minuto e tente de novo.');

                    return back();
                }));
        }
    }
}
