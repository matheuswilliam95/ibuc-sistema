<?php

use App\Http\Controllers\StaffInvitationsController;
use Illuminate\Support\Facades\Route;

Route::prefix('equipe/convites')->name('staff.')->group(function () {
    Route::get('/', [StaffInvitationsController::class, 'index'])->name('index');
    Route::get('/novo', [StaffInvitationsController::class, 'create'])->name('create');
    Route::post('/', [StaffInvitationsController::class, 'store'])->middleware('throttle:accounts.links')->name('store');
    Route::post('/{invitation}/cancelar', [StaffInvitationsController::class, 'cancel'])->whereNumber('invitation')->name('cancel');
    Route::get('/{invitation}/aprovar', [StaffInvitationsController::class, 'review'])->whereNumber('invitation')->name('review');
    Route::post('/{invitation}/aprovar', [StaffInvitationsController::class, 'approve'])->whereNumber('invitation')->name('approve');
});
