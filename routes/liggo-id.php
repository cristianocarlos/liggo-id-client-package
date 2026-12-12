<?php

use Illuminate\Support\Facades\Route;
use Liggo\IdClient\Http\Controllers\Auth\AcceptInvitationController;
use Liggo\IdClient\Http\Controllers\Auth\ChooseAccountController;
use Liggo\IdClient\Http\Controllers\Auth\EmailChangeController;
use Liggo\IdClient\Http\Controllers\Auth\ForgotPasswordController;
use Liggo\IdClient\Http\Controllers\Auth\LoginController;
use Liggo\IdClient\Http\Controllers\Auth\LogoutController;
use Liggo\IdClient\Http\Controllers\Auth\ResetPasswordController;
use Liggo\IdClient\Http\Controllers\Auth\TwoFactorController;
use Liggo\IdClient\Http\Controllers\Auth\TwoFactorSetupController;
use Liggo\IdClient\Http\Controllers\Profile\ProfileController;
use Liggo\IdClient\Http\Controllers\Profile\ProfileEmailController;
use Liggo\IdClient\Http\Controllers\Profile\ProfilePasswordController;

/*
 * Rotas do Liggo ID, carregadas pelo LiggoId::routes() no routes/web.php do produto.
 * Os endereços estão reservados (README do pacote); /reset-password, /confirm-email e /invitation também estão
 * cadastrados no produto no Liggo ID, então não mudam.
 */
Route::name('liggo-id.')->group(function (): void {
    // Login: cada passo só abre com o passo pendente certo na sessão.
    Route::middleware('liggo.guest')->prefix('login')->group(function (): void {
        Route::get('/', [LoginController::class, 'create'])->name('login');
        Route::post('/', [LoginController::class, 'store'])->name('login.store');
        Route::get('two-factor', [TwoFactorController::class, 'create'])->name('two-factor');
        Route::post('two-factor', [TwoFactorController::class, 'store'])->name('two-factor.store');
        Route::get('two-factor/setup', [TwoFactorSetupController::class, 'create'])->name('two-factor.setup');
        Route::post('two-factor/setup', [TwoFactorSetupController::class, 'store'])->name('two-factor.setup.store');
        Route::get('account', [ChooseAccountController::class, 'create'])->name('account.choose');
        Route::post('account', [ChooseAccountController::class, 'store'])->name('account.choose.store');
        Route::get('forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
        Route::post('forgot-password', [ForgotPasswordController::class, 'store'])->name('password.email');
    });

    // Nova senha pelo link do e-mail (o Liggo ID monta o link com o endereço cadastrado no produto).
    Route::middleware('liggo.guest')->group(function (): void {
        Route::get('reset-password/{token}', [ResetPasswordController::class, 'show'])->name('password.reset');
        Route::post('reset-password/{token}', [ResetPasswordController::class, 'update'])->name('password.update');
    });

    // Confirmação do novo e-mail pelo link (o Liggo ID monta o link com o endereço cadastrado no produto).
    // Abre com ou sem login: a pessoa pode clicar no link em outro aparelho.
    Route::get('confirm-email/{token}', [EmailChangeController::class, 'show'])->name('email-change.show');
    Route::post('confirm-email/{token}', [EmailChangeController::class, 'confirm'])->name('email-change.confirm');

    // Aceite do convite de quem não administra a conta (o Liggo ID monta o link com o endereço cadastrado no produto).
    // Abre com ou sem login, como a confirmação do e-mail.
    Route::get('invitation/{token}', [AcceptInvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation/{token}', [AcceptInvitationController::class, 'accept'])->name('invitation.accept');

    Route::middleware('liggo.auth')->group(function (): void {
        // Meu perfil: sem escopo, todo mundo que entrou tem. Os dados são do Liggo ID.
        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('profile/password', [ProfilePasswordController::class, 'update'])->name('profile.password.update');
        Route::post('profile/email', [ProfileEmailController::class, 'store'])->name('profile.email.store');
        Route::post('profile/email/resend', [ProfileEmailController::class, 'resend'])->name('profile.email.resend');
        Route::delete('profile/email', [ProfileEmailController::class, 'destroy'])->name('profile.email.destroy');

        Route::post('logout', LogoutController::class)->name('logout');
    });
});
