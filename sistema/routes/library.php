<?php

use App\Http\Controllers\LibraryController;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use Illuminate\Support\Facades\Route;

Route::prefix('acervo')->name('library.')->middleware([EnsureStructureDemo::class, EnsureCommunityAccount::class])->group(function () {
    Route::get('/{file}/baixar', [LibraryController::class, 'download'])->whereUuid('file')->middleware('signed')->name('download');

    Route::middleware(RequireAccessContext::class)->group(function () {
        Route::get('/', [LibraryController::class, 'index'])->name('index');
        Route::get('/novo', [LibraryController::class, 'create'])->name('create');
        Route::post('/', [LibraryController::class, 'store'])->name('store');
        Route::get('/{file}', [LibraryController::class, 'show'])->whereUuid('file')->name('show');
        Route::get('/{file}/retirar', [LibraryController::class, 'withdrawForm'])->whereUuid('file')->name('withdraw.form');
        Route::post('/{file}/retirar', [LibraryController::class, 'withdraw'])->whereUuid('file')->name('withdraw');
    });
});
