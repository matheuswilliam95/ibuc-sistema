<?php

use App\Http\Controllers\UnitResponsibilityController;
use Illuminate\Support\Facades\Route;

Route::prefix('estrutura/nucleos/{unit}/responsaveis')->name('responsibilities.')
    ->whereNumber('unit')->controller(UnitResponsibilityController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/nova-designacao', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/lotacoes-existentes', 'suggestions')->name('suggestions');
        Route::prefix('{designation}')->whereNumber('designation')->group(function (): void {
            Route::get('/', 'show')->name('show');
            Route::post('/aprovar', 'approve')->name('approve');
            Route::post('/convites/{position}/reenviar', 'resend')->whereIn('position', ['1', '2'])->name('resend');
            Route::get('/turmas', 'editClassrooms')->name('classrooms.edit');
            Route::patch('/turmas', 'updateClassrooms')->name('classrooms.update');
            Route::get('/encerrar', 'confirmEnd')->name('end.confirm');
            Route::post('/encerrar', 'end')->name('end');
            Route::get('/historico', 'history')->name('history');
        });
    });
