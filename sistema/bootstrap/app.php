<?php

use App\Accounts\HomologationAccess;
use App\Http\Controllers\HomologationLoginController;
use App\Http\Middleware\EnsureHomologationAccess;
use App\Http\Middleware\PrivateAccessHeaders;
use App\Support\EvaluationEnvironment;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: static function (): void {
            Route::group([], base_path('routes/pwa.php'));
            if (EvaluationEnvironment::enabled()) {
                Route::get('/homologacao/verificar', [HomologationLoginController::class, 'verify']);
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: [HomologationAccess::COOKIE]);
        $middleware->web(prepend: [EnsureHomologationAccess::class], append: [PrivateAccessHeaders::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['email', 'new_email', 'current_password', 'password', 'password_confirmation', 'link_token', 'mfa_code', 'recovery_code', 'topic_title', 'topic_body', 'message_body', 'report_details', 'homologation_password', 'homologation_user']);
    })->create();
