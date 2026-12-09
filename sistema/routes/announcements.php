<?php

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AnnouncementPublicationController;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use Illuminate\Support\Facades\Route;

Route::prefix('avisos')->name('announcements.')->middleware([EnsureStructureDemo::class, EnsureCommunityAccount::class, RequireAccessContext::class])->group(function () {
    Route::get('/', [AnnouncementController::class, 'index'])->name('index');
    Route::get('/notificacoes', [AnnouncementController::class, 'notifications'])->name('notifications');
    // Share the session lock with the draft so a bell refresh cannot save older session data over the preview.
    Route::get('/notificacoes/contagem', [AnnouncementController::class, 'count'])->block(30)->name('count');
    Route::get('/{announcement}/versoes/{version}', [AnnouncementController::class, 'show'])->whereUuid('announcement')->whereNumber('version')->name('show');
    Route::get('/novo', [AnnouncementPublicationController::class, 'create'])->block(30)->name('create');
    Route::post('/previa', [AnnouncementPublicationController::class, 'review'])->block(30)->name('review');
    Route::get('/previa/{draft}', [AnnouncementPublicationController::class, 'preview'])->whereUuid('draft')->block(30)->name('preview');
    Route::post('/previa/{draft}/publicar', [AnnouncementPublicationController::class, 'publish'])->whereUuid('draft')->block(30)->name('publish');
    Route::get('/publicados', [AnnouncementPublicationController::class, 'published'])->name('published.index');
    Route::get('/publicados/{announcement}', [AnnouncementPublicationController::class, 'publicationDetails'])->whereUuid('announcement')->name('published.show');
});
