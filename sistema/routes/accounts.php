<?php

use App\Http\Controllers\AccountCredentialsController;
use App\Http\Controllers\AccountLinkController;
use App\Http\Controllers\AccountLoginController;
use App\Http\Controllers\AccountMailboxController;
use App\Http\Controllers\AccountMfaController;
use App\Http\Controllers\InvitationsController;
use App\Http\Controllers\PilotAccountsController;
use App\Http\Middleware\EnsureAccountDemo;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use App\Http\Middleware\RequireAccountLogin;
use Illuminate\Support\Facades\Route;

Route::prefix('conta')->name('accounts.')->middleware([EnsureStructureDemo::class, EnsureAccountDemo::class])->group(function () {
    Route::get('/entrar', [AccountLoginController::class, 'login'])->name('login');
    Route::post('/entrar', [AccountLoginController::class, 'authenticate'])->middleware('throttle:accounts.login')->name('authenticate');
    Route::get('/convite', [AccountLinkController::class, 'invitation'])->name('invitation');
    Route::get('/convite-equipe', [AccountLinkController::class, 'staffInvitation'])->name('staff-invitation');
    Route::get('/convite-direcao', [AccountLinkController::class, 'leadershipInvitation'])->name('leadership-invitation');
    Route::get('/verificar', [AccountLinkController::class, 'verification'])->name('verification');
    Route::get('/recuperar', [AccountLinkController::class, 'forgot'])->name('forgot');
    Route::get('/redefinir', [AccountLinkController::class, 'resetForm'])->name('reset');

    Route::middleware('throttle:accounts.links')->group(function () {
        Route::post('/convite', [AccountLinkController::class, 'accept'])->name('accept');
        Route::post('/convite-equipe', [AccountLinkController::class, 'acceptStaff'])->name('accept-staff');
        Route::post('/convite-direcao', [AccountLinkController::class, 'acceptLeadership'])->name('accept-leadership');
        Route::post('/verificar', [AccountLinkController::class, 'verify'])->name('verify');
        Route::post('/recuperar', [AccountLinkController::class, 'sendReset'])->name('send-reset');
        Route::post('/redefinir', [AccountLinkController::class, 'reset'])->name('reset-password');
        Route::get('/caixa', [AccountMailboxController::class, 'index'])->name('mailbox');
        Route::post('/caixa/abrir', [AccountMailboxController::class, 'open'])->name('mailbox.open');
    });

    Route::middleware(RequireAccountLogin::class)->group(function () {
        Route::get('/', [AccountLoginController::class, 'home'])->name('home');
        Route::get('/minha-conta', [AccountCredentialsController::class, 'show'])->name('credentials');
        Route::post('/minha-conta/senha', [AccountCredentialsController::class, 'password'])
            ->middleware('throttle:accounts.links')->name('credentials.password');
        Route::post('/minha-conta/email', [AccountCredentialsController::class, 'email'])
            ->middleware('throttle:accounts.links')->name('credentials.email');
        Route::get('/pedido', [AccountLoginController::class, 'pending'])->name('request');
        Route::get('/confirmacao', [AccountLinkController::class, 'notice'])->name('verification.notice');
        Route::post('/confirmacao', [AccountLinkController::class, 'resend'])->middleware('throttle:accounts.links')->name('verification.resend');
        Route::get('/mfa/configurar', [AccountMfaController::class, 'setup'])->name('mfa.setup');
        Route::get('/mfa/confirmar', [AccountMfaController::class, 'challenge'])->name('mfa.challenge');
        Route::get('/mfa/recuperar', [AccountMfaController::class, 'recovery'])->name('mfa.recovery');
        Route::get('/mfa/codigos', [AccountMfaController::class, 'codes'])->block()->name('mfa.codes');
        Route::middleware('throttle:accounts.mfa')->group(function () {
            Route::post('/mfa/configurar', [AccountMfaController::class, 'start'])->name('mfa.start');
            Route::post('/mfa/ativar', [AccountMfaController::class, 'enable'])->name('mfa.enable');
            Route::post('/mfa/confirmar', [AccountMfaController::class, 'verify'])->name('mfa.verify');
            Route::post('/mfa/recuperar', [AccountMfaController::class, 'useRecovery'])->name('mfa.use-recovery');
        });
    });

    Route::middleware([RequireAccountLogin::class, EnsureCommunityAccount::class, RequireAccessContext::class])->group(function () {
        require __DIR__.'/staff.php';
        Route::prefix('piloto')->name('pilot.')->group(function (): void {
            Route::get('/', [PilotAccountsController::class, 'index'])->name('index');
            Route::get('/nova', [PilotAccountsController::class, 'create'])->name('create');
            Route::post('/', [PilotAccountsController::class, 'store'])->middleware('throttle:accounts.links')->name('store');
            Route::get('/{account}/contextos/novo', [PilotAccountsController::class, 'contextForm'])->whereNumber('account')->name('contexts.create');
            Route::post('/{account}/contextos', [PilotAccountsController::class, 'addContext'])
                ->whereNumber('account')->middleware('throttle:accounts.links')->name('contexts.store');
            Route::post('/{account}/contextos/{assignment}/revogar', [PilotAccountsController::class, 'revokeContext'])
                ->whereNumber(['account', 'assignment'])->name('contexts.revoke');
        });
        Route::get('/convites', [InvitationsController::class, 'index'])->name('invitations');
        Route::get('/convites/novo', [InvitationsController::class, 'create'])->name('invitations.create');
        Route::post('/convites', [InvitationsController::class, 'store'])->middleware('throttle:accounts.links')->name('invitations.store');
    });
});
