<?php

use Illuminate\Support\Facades\Route;
use Liggo\IdClient\Http\Controllers\Auth\ChooseAccountController;
use Liggo\IdClient\Http\Controllers\Auth\EmailVerificationController;
use Liggo\IdClient\Http\Controllers\Auth\ForgotPasswordController;
use Liggo\IdClient\Http\Controllers\Auth\LoginController;
use Liggo\IdClient\Http\Controllers\Auth\LogoutController;
use Liggo\IdClient\Http\Controllers\Auth\TwoFactorController;
use Liggo\IdClient\Http\Controllers\Auth\TwoFactorSetupController;
use Liggo\IdClient\Http\Controllers\Profile\ProfileController;
use Liggo\IdClient\Http\Controllers\Profile\ProfileEmailController;
use Liggo\IdClient\Http\Controllers\Profile\ProfilePasswordController;

/*
 * Rotas do Liggo ID, carregadas pelo LiggoId::routes() no routes/web.php do produto.
 * Os endereços estão reservados (README do pacote). A nova senha e a confirmação do novo e-mail não têm rota aqui:
 * os links dos e-mails abrem na gestão da conta do Liggo ID.
 * Os envios têm limite por IP de quem acessa (config liggo-id.throttle, LiggoIdServiceProvider).
 */
Route::name('liggo-id.')->group(function (): void {
    // Login: cada passo só abre com o passo pendente certo na sessão.
    Route::middleware('liggo.guest')->prefix('login')->group(function (): void {
        Route::get('/', [LoginController::class, 'create'])->name('login');
        Route::post('/', [LoginController::class, 'store'])->middleware('throttle:liggo-id.login')->name('login.store');
        Route::get('two-factor', [TwoFactorController::class, 'create'])->name('two-factor');
        Route::post('two-factor', [TwoFactorController::class, 'store'])->middleware('throttle:liggo-id.login')->name('two-factor.store');
        Route::get('two-factor/email', [EmailVerificationController::class, 'create'])->name('two-factor.email');
        Route::post('two-factor/email', [EmailVerificationController::class, 'store'])->middleware('throttle:liggo-id.login')->name('two-factor.email.store');
        Route::post('two-factor/email/resend', [EmailVerificationController::class, 'resend'])->middleware('throttle:liggo-id.login')->name('two-factor.email.resend');
        Route::get('two-factor/setup', [TwoFactorSetupController::class, 'create'])->name('two-factor.setup');
        Route::post('two-factor/setup', [TwoFactorSetupController::class, 'store'])->middleware('throttle:liggo-id.login')->name('two-factor.setup.store');
        Route::get('account', [ChooseAccountController::class, 'create'])->name('account.choose');
        Route::post('account', [ChooseAccountController::class, 'store'])->middleware('throttle:liggo-id.login')->name('account.choose.store');
        Route::get('forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
        Route::post('forgot-password', [ForgotPasswordController::class, 'store'])->middleware('throttle:liggo-id.forgot_password')->name('password.email');
    });

    Route::middleware('liggo.auth')->group(function (): void {
        // Meu perfil: sem escopo, todo mundo que entrou tem. Os dados são do Liggo ID.
        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');

        Route::middleware('throttle:liggo-id.profile')->group(function (): void {
            Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::put('profile/password', [ProfilePasswordController::class, 'update'])->name('profile.password.update');
            Route::post('profile/email', [ProfileEmailController::class, 'store'])->name('profile.email.store');
            Route::post('profile/email/resend', [ProfileEmailController::class, 'resend'])->name('profile.email.resend');
            Route::delete('profile/email', [ProfileEmailController::class, 'destroy'])->name('profile.email.destroy');
        });
    });

    // Sair fica fora do liggo.auth: com a API fora do ar e o token vencido, o liggo.auth responderia 503 e a sessão
    // ficaria aberta. O CSRF do grupo web continua valendo.
    Route::post('logout', LogoutController::class)->name('logout');
});
