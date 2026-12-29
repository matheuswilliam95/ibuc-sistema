<?php

use App\Http\Controllers\DirectEnrollmentController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\FamilyEnrollmentController;
use App\Http\Middleware\EnsureAccountDemo;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use App\Http\Middleware\RequireAccountLogin;
use Illuminate\Support\Facades\Route;

Route::name('enrollment.')->middleware([EnsureStructureDemo::class, EnsureAccountDemo::class, RequireAccountLogin::class,
    EnsureCommunityAccount::class, RequireAccessContext::class])->group(function () {
        Route::prefix('familia/matriculas')->name('family.')->group(function () {
            Route::get('/', [FamilyEnrollmentController::class, 'index'])->name('index');
            Route::get('/nova', [FamilyEnrollmentController::class, 'create'])->name('create');
            Route::post('/', [FamilyEnrollmentController::class, 'store'])->middleware('throttle:accounts.links')->name('store');
        });
        Route::prefix('conta/matriculas')->name('staff.')->group(function () {
            Route::get('/', [EnrollmentController::class, 'index'])->name('index');
            Route::prefix('presenciais')->name('direct.')->group(function () {
                Route::get('/', [DirectEnrollmentController::class, 'index'])->name('index');
                Route::get('/nova', [DirectEnrollmentController::class, 'form'])->name('create');
                Route::post('/nova', [DirectEnrollmentController::class, 'store'])->name('store');
                Route::get('/{intake}/editar', [DirectEnrollmentController::class, 'form'])->whereNumber('intake')->name('edit');
                Route::post('/{intake}/editar', [DirectEnrollmentController::class, 'store'])->whereNumber('intake')->name('update');
                Route::get('/{intake}/ficha', [DirectEnrollmentController::class, 'sheet'])->whereNumber('intake')->name('sheet');
                Route::get('/{intake}/assinatura', [DirectEnrollmentController::class, 'signature'])->whereNumber('intake')->name('signature');
                Route::post('/{intake}/assinatura', [DirectEnrollmentController::class, 'confirm'])->whereNumber('intake')->name('confirm');
            });
            Route::get('/solicitacoes/{application}/decidir', [EnrollmentController::class, 'review'])->whereNumber('application')->name('review');
            Route::post('/solicitacoes/{application}/decidir', [EnrollmentController::class, 'decide'])->whereNumber('application')->name('decide');
            Route::get('/vinculos', [EnrollmentController::class, 'memberships'])->name('memberships');
            Route::get('/vinculos/{enrollment}/documento-assinado', [EnrollmentController::class, 'signedDocument'])
                ->whereNumber('enrollment')->middleware('signed')->name('signed-document');
            Route::get('/vinculos/{enrollment}/transferir', [EnrollmentController::class, 'transferForm'])->whereNumber('enrollment')->name('transfer.form');
            Route::post('/vinculos/{enrollment}/transferir', [EnrollmentController::class, 'transfer'])->whereNumber('enrollment')->name('transfer');
            Route::get('/ofertas', [EnrollmentController::class, 'offerings'])->name('offerings');
            Route::get('/ofertas/{offering}/iniciar', [EnrollmentController::class, 'startForm'])->whereNumber('offering')->name('start.form');
            Route::post('/ofertas/{offering}/iniciar', [EnrollmentController::class, 'start'])->whereNumber('offering')->name('start');
        });
    });
