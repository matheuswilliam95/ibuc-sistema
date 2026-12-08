<?php

use App\Http\Controllers\CollaboratorProfileController;
use App\Http\Controllers\StudentProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/pessoas/{person}', [StudentProfileController::class, 'show'])->whereNumber('person')->name('access.person');
Route::prefix('perfis')->name('profiles.')->group(function () {
    Route::get('/alunos', [StudentProfileController::class, 'index'])->name('students.index');
    Route::get('/alunos/{person}', [StudentProfileController::class, 'show'])->whereNumber('person')->name('students.show');
    Route::get('/alunos/{person}/editar', [StudentProfileController::class, 'edit'])->whereNumber('person')->name('students.edit');
    Route::patch('/alunos/{person}', [StudentProfileController::class, 'update'])->whereNumber('person')->name('students.update');
    Route::get('/colaboradores', [CollaboratorProfileController::class, 'index'])->name('collaborators.index');
    Route::get('/colaboradores/{assignment}', [CollaboratorProfileController::class, 'show'])->whereNumber('assignment')->name('collaborators.show');
    Route::get('/colaboradores/{assignment}/editar', [CollaboratorProfileController::class, 'edit'])->whereNumber('assignment')->name('collaborators.edit');
    Route::patch('/colaboradores/{assignment}', [CollaboratorProfileController::class, 'update'])->whereNumber('assignment')->name('collaborators.update');
});
