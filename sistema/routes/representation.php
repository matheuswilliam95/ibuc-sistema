<?php

use App\Http\Controllers\FamilyRepresentationController;
use App\Http\Controllers\RepresentationReviewController;
use App\Http\Middleware\EnsureAccountDemo;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use App\Http\Middleware\RequireAccountLogin;
use Illuminate\Support\Facades\Route;

Route::prefix('conta')->name('representation.')
    ->middleware([EnsureStructureDemo::class, EnsureAccountDemo::class, RequireAccountLogin::class])->group(function () {
        Route::get('/pedido/vinculo', [FamilyRepresentationController::class, 'create'])->name('request.create');
        Route::post('/pedido/vinculo', [FamilyRepresentationController::class, 'store'])
            ->middleware('throttle:accounts.links')->name('request.store');

        Route::prefix('representacao')->name('review.')->middleware([EnsureCommunityAccount::class, RequireAccessContext::class])->group(function () {
            Route::get('/', [RepresentationReviewController::class, 'index'])->name('index');
            Route::get('/{case}', [RepresentationReviewController::class, 'show'])->whereNumber('case')->name('show');
            Route::post('/{case}/decidir', [RepresentationReviewController::class, 'decide'])->whereNumber('case')->name('decide');
            Route::get('/{case}/contatos/novo', [RepresentationReviewController::class, 'contactForm'])->whereNumber('case')->name('contacts.create');
            Route::post('/{case}/contatos', [RepresentationReviewController::class, 'addContact'])->whereNumber('case')->name('contacts.store');
            Route::get('/{case}/{operation}', [RepresentationReviewController::class, 'actionForm'])->whereNumber('case')
                ->whereIn('operation', ['contestar', 'resolver', 'encerrar'])->name('action.form');
            Route::post('/{case}/{operation}', [RepresentationReviewController::class, 'action'])->whereNumber('case')
                ->whereIn('operation', ['contestar', 'resolver', 'encerrar'])->name('action');
        });
    });
