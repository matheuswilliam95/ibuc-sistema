<?php

use App\Http\Controllers\PublicWaitlistController;
use App\Http\Controllers\UnitWaitlistController;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureHomologationAccess;
use App\Http\Middleware\EnsurePublicWaitlist;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use Illuminate\Support\Facades\Route;

Route::withoutMiddleware(EnsureHomologationAccess::class)->middleware(EnsurePublicWaitlist::class)->group(function (): void {
    Route::get('/lista-de-espera/{token}', [PublicWaitlistController::class, 'show'])
        ->where('token', '[a-f0-9]{32}')->name('waitlist.public.show');
    Route::post('/lista-de-espera/{token}', [PublicWaitlistController::class, 'store'])
        ->where('token', '[a-f0-9]{32}')->middleware('throttle:60,1,unit-waitlist')->name('waitlist.public.store');
});

Route::prefix('/estrutura/nucleos/{unit}/lista-de-espera')->whereNumber('unit')
    ->middleware([EnsureStructureDemo::class, EnsureCommunityAccount::class, RequireAccessContext::class])
    ->name('waitlist.')->group(function (): void {
        Route::get('/', [UnitWaitlistController::class, 'index'])->name('index');
        Route::get('/fila', [UnitWaitlistController::class, 'queue'])->name('queue');
        Route::get('/divulgacao', [UnitWaitlistController::class, 'edit'])->name('settings.edit');
        Route::patch('/divulgacao', [UnitWaitlistController::class, 'update'])->name('settings.update');
        Route::get('/previa', [UnitWaitlistController::class, 'preview'])->name('preview');
        Route::post('/pausar', [UnitWaitlistController::class, 'pause'])->name('pause');
        Route::get('/solicitacoes/{entry}', [UnitWaitlistController::class, 'show'])->whereNumber('entry')->name('entries.show');
        Route::get('/solicitacoes/{entry}/matricular', [UnitWaitlistController::class, 'enrollmentForm'])
            ->whereNumber('entry')->name('entries.enroll.form');
        Route::post('/solicitacoes/{entry}/matricular', [UnitWaitlistController::class, 'prepareEnrollment'])
            ->whereNumber('entry')->name('entries.prepare');
        Route::get('/solicitacoes/{entry}/matricular/ficha', [UnitWaitlistController::class, 'enrollmentSheet'])
            ->whereNumber('entry')->name('entries.sheet');
        Route::get('/solicitacoes/{entry}/matricular/assinatura', [UnitWaitlistController::class, 'signatureForm'])
            ->whereNumber('entry')->name('entries.signature.form');
        Route::post('/solicitacoes/{entry}/matricular/assinatura', [UnitWaitlistController::class, 'enroll'])
            ->whereNumber('entry')->name('entries.enroll');
        Route::patch('/solicitacoes/{entry}/contato', [UnitWaitlistController::class, 'updateContact'])
            ->whereNumber('entry')->name('entries.contact');
        Route::delete('/solicitacoes/{entry}/consentimentos/{purpose}', [UnitWaitlistController::class, 'withdrawConsent'])
            ->whereNumber('entry')->whereIn('purpose', ['saude', 'denominacao'])->name('entries.consent.withdraw');
        Route::delete('/solicitacoes/{entry}', [UnitWaitlistController::class, 'remove'])->whereNumber('entry')->name('entries.remove');
    });
