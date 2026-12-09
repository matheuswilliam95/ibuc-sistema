<?php

use App\Http\Controllers\CalendarComplementController;
use App\Http\Controllers\CalendarEventController;
use App\Http\Controllers\CalendarPastoralController;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use Illuminate\Support\Facades\Route;

Route::prefix('agenda')->name('calendar.')->middleware([EnsureStructureDemo::class, EnsureCommunityAccount::class, RequireAccessContext::class])->group(function () {
    Route::get('/', [CalendarEventController::class, 'index'])->name('index');
    Route::get('/novo', [CalendarEventController::class, 'create'])->name('create');
    Route::post('/eventos', [CalendarEventController::class, 'store'])->name('store');
    Route::get('/eventos/{event}', [CalendarEventController::class, 'show'])->whereUuid('event')->name('show');
    Route::get('/publicacoes', [CalendarEventController::class, 'publications'])->name('publications.index');
    Route::get('/publicacoes/{event}', [CalendarEventController::class, 'publication'])->whereUuid('event')->name('publications.show');

    Route::get('/orientacoes', [CalendarComplementController::class, 'index'])->name('complements.index');
    Route::get('/orientacoes/{event}', [CalendarComplementController::class, 'create'])->whereUuid('event')->name('complements.create');
    Route::post('/orientacoes/{event}', [CalendarComplementController::class, 'store'])->whereUuid('event')->name('complements.store');

    Route::get('/configuracao-pastoral', [CalendarPastoralController::class, 'settings'])->name('pastoral.settings');
    Route::get('/configuracao-pastoral/{unit}', [CalendarPastoralController::class, 'edit'])->whereNumber('unit')->name('pastoral.edit');
    Route::post('/configuracao-pastoral/{unit}', [CalendarPastoralController::class, 'update'])->whereNumber('unit')->name('pastoral.update');
    Route::get('/aprovacoes', [CalendarPastoralController::class, 'index'])->name('pastoral.index');
    Route::get('/aprovacoes/{kind}/{publication}', [CalendarPastoralController::class, 'show'])
        ->whereIn('kind', ['evento', 'orientacao'])->whereUuid('publication')->name('pastoral.show');
    Route::post('/aprovacoes/{kind}/{publication}', [CalendarPastoralController::class, 'decide'])
        ->whereIn('kind', ['evento', 'orientacao'])->whereUuid('publication')->name('pastoral.decide');
});
