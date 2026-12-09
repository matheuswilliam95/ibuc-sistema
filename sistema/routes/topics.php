<?php

use App\Http\Controllers\ClassroomTopicController;
use App\Http\Controllers\TopicConversationController;
use App\Http\Controllers\TopicModerationController;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use Illuminate\Support\Facades\Route;

Route::prefix('topicos')->name('topics.')->middleware([EnsureStructureDemo::class, EnsureCommunityAccount::class, RequireAccessContext::class])->group(function () {
    Route::get('/', [ClassroomTopicController::class, 'index'])->name('index');
    Route::get('/novo', [ClassroomTopicController::class, 'create'])->name('create');
    Route::post('/', [ClassroomTopicController::class, 'store'])->name('store');
    Route::get('/conversas', [TopicConversationController::class, 'index'])->name('conversations.index');
    Route::get('/{topic}', [ClassroomTopicController::class, 'show'])->whereUuid('topic')->name('show');

    Route::get('/{topic}/responder', [TopicConversationController::class, 'create'])->whereUuid('topic')->name('conversations.start');
    Route::post('/{topic}/responder', [TopicConversationController::class, 'store'])->whereUuid('topic')->name('conversations.send');
    Route::get('/{topic}/conversas/{conversation}', [TopicConversationController::class, 'show'])->whereUuid(['topic', 'conversation'])->name('conversations.show');
    Route::get('/{topic}/conversas/{conversation}/responder', [TopicConversationController::class, 'create'])->whereUuid(['topic', 'conversation'])->name('conversations.reply');
    Route::post('/{topic}/conversas/{conversation}/responder', [TopicConversationController::class, 'store'])->whereUuid(['topic', 'conversation'])->name('conversations.store');

    Route::get('/{topic}/denunciar', [TopicModerationController::class, 'reportForm'])->whereUuid('topic')->name('report.create');
    Route::post('/{topic}/denunciar', [TopicModerationController::class, 'report'])->whereUuid('topic')->name('report.store');
    Route::get('/{topic}/conversas/{conversation}/mensagens/{message}/denunciar', [TopicModerationController::class, 'reportForm'])
        ->whereUuid(['topic', 'conversation'])->whereNumber('message')->name('report.message.create');
    Route::post('/{topic}/conversas/{conversation}/mensagens/{message}/denunciar', [TopicModerationController::class, 'report'])
        ->whereUuid(['topic', 'conversation'])->whereNumber('message')->name('report.message.store');

    Route::get('/moderacao/denuncias', [TopicModerationController::class, 'index'])->name('moderation.index');
    Route::get('/moderacao/topicos-ocultos', [TopicModerationController::class, 'hidden'])->name('moderation.hidden');
    Route::get('/moderacao/denuncias/{report}', [TopicModerationController::class, 'showReport'])->whereUuid('report')->name('moderation.report');
    Route::post('/moderacao/denuncias/{report}', [TopicModerationController::class, 'review'])->whereUuid('report')->name('moderation.review');
    Route::post('/moderacao/denuncias/{report}/restaurar', [TopicModerationController::class, 'restoreMessage'])->whereUuid('report')->name('moderation.restore-message');
    Route::get('/{topic}/moderar', [TopicModerationController::class, 'topic'])->whereUuid('topic')->name('moderation.topic');
    Route::post('/{topic}/moderar', [TopicModerationController::class, 'changeTopic'])->whereUuid('topic')->name('moderation.change-topic');
});
