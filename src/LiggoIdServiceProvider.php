<?php

namespace Liggo\IdClient;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Liggo\IdClient\Console\ForgetJwksCommand;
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
    /** Teto por IP, em vezes o limite por IP e e-mail (ou sessão). */
    private const IP_CEILING_FACTOR = 10;

    /**
     * Rotas em que o limite conta por IP e e-mail: as que começam pelo e-mail. Nas outras (passos do login, Meu perfil),
     * um campo email no envio não troca de balde: conta a sessão.
     */
    private const ROUTES_KEYED_BY_EMAIL = ['liggo-id.login.store', 'liggo-id.password.email'];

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

        if ($this->app->runningInConsole()) {
            $this->commands([ForgetJwksCommand::class]);
        }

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
     * Limites das rotas do pacote (config liggo-id.throttle), por IP e e-mail (login e "Esqueci minha senha", que começam
     * pelo e-mail: ROUTES_KEYED_BY_EMAIL) ou por IP e sessão (passos do login e Meu perfil, mesmo com um campo email): muita gente atrás do mesmo IP (NAT de uma empresa)
     * não divide o limite. Cada IP tem ainda um teto de IP_CEILING_FACTOR vezes o limite, para um script trocando de
     * e-mail ou de sessão não esgotar a cota do produto na API, que é a mesma de todo mundo. Acima deles, volta à tela
     * com o aviso, sem chamar a API.
     */
    private function configureRateLimiting(): void
    {
        foreach (['login', 'forgot_password', 'profile'] as $name) {
            RateLimiter::for('liggo-id.'.$name, function (Request $request) use ($name): array {
                $perMinute = (int) config('liggo-id.throttle.'.$name);
                $email = $request->routeIs(...self::ROUTES_KEYED_BY_EMAIL) ? $request->input('email') : null;
                $who = is_string($email) && trim($email) !== ''
                    ? 'email:'.mb_strtolower(trim($email))
                    : 'session:'.($request->hasSession() ? $request->session()->getId() : '');

                return [
                    $this->limit(Limit::perMinute($perMinute)->by($name.'|'.$request->ip().'|'.hash('sha256', $who))),
                    $this->limit(Limit::perMinute($perMinute * self::IP_CEILING_FACTOR)->by($name.'|ip|'.$request->ip())),
                ];
            });
        }
    }

    /**
     * Resposta acima do limite: volta à tela com o aviso.
     */
    private function limit(Limit $limit): Limit
    {
        return $limit->response(function (): RedirectResponse {
            Inertia::flash('error', 'Muitas tentativas em pouco tempo. Espere um minuto e tente de novo.');

            return back();
        });
    }
}
