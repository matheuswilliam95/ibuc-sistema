<?php

use App\Http\Controllers\AbsenceFollowupController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\CalendarComplementController;
use App\Http\Controllers\CalendarEventController;
use App\Http\Controllers\CalendarMunicipalityController;
use App\Http\Controllers\CalendarOccurrenceController;
use App\Http\Controllers\CalendarPastoralController;
use App\Http\Controllers\EventRegistrationController;
use App\Http\Controllers\MeetingMinutesController;
use App\Http\Controllers\StaffParticipationController;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use Illuminate\Support\Facades\Route;

Route::prefix('agenda')->name('calendar.')->middleware([EnsureStructureDemo::class, EnsureCommunityAccount::class, RequireAccessContext::class])->group(function () {
    Route::get('/', [CalendarEventController::class, 'index'])->name('index');
    Route::prefix('feriados')->name('holidays.')->group(function () {
        Route::get('/', [CalendarMunicipalityController::class, 'index'])->name('index');
        Route::get('/municipios/novo', [CalendarMunicipalityController::class, 'create'])->name('create');
        Route::post('/municipios', [CalendarMunicipalityController::class, 'store'])->name('store');
        Route::delete('/municipios/{municipality}', [CalendarMunicipalityController::class, 'destroy'])->whereNumber('municipality')->name('destroy');
    });
    Route::get('/novo', [CalendarEventController::class, 'create'])->name('create');
    Route::post('/eventos', [CalendarEventController::class, 'store'])->name('store');
    Route::get('/eventos/{event}', [CalendarEventController::class, 'show'])->whereUuid('event')->name('show');
    Route::get('/minhas-inscricoes', [EventRegistrationController::class, 'index'])->name('registrations.index');
    $uuid = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}';
    Route::prefix('/eventos/{event}/datas/{occurrence}/equipe')->name('staff.')
        ->where(['event' => $uuid, 'occurrence' => $uuid])->group(function () {
            Route::get('/', [StaffParticipationController::class, 'index'])->name('index');
            Route::get('/inscricoes', [StaffParticipationController::class, 'settings'])->name('settings');
            Route::post('/inscricoes', [StaffParticipationController::class, 'configure'])->name('configure');
            Route::get('/convocar', [StaffParticipationController::class, 'invitation'])->name('invitation');
            Route::post('/convocar', [StaffParticipationController::class, 'invite'])->name('invite');
            Route::get('/minha-participacao', [StaffParticipationController::class, 'mine'])->name('mine');
            Route::post('/minha-participacao', [StaffParticipationController::class, 'register'])->name('register');
            Route::get('/presencas', [StaffParticipationController::class, 'attendance'])->name('attendance');
            Route::post('/presencas', [StaffParticipationController::class, 'saveAttendance'])->name('attendance.save');
        });
    Route::prefix('/eventos/{event}/datas/{occurrence}/ata')->name('minutes.')
        ->where(['event' => $uuid, 'occurrence' => $uuid])->group(function () {
            Route::get('/', [MeetingMinutesController::class, 'index'])->name('index');
            Route::get('/nova-decisao', [MeetingMinutesController::class, 'form'])->name('create');
            Route::post('/decisoes', [MeetingMinutesController::class, 'store'])->name('store');
            Route::get('/decisoes/{subject}', [MeetingMinutesController::class, 'show'])->whereUuid('subject')->name('show');
            Route::get('/decisoes/{subject}/revisar', [MeetingMinutesController::class, 'form'])->whereUuid('subject')->name('edit');
            Route::post('/decisoes/{subject}/revisar', [MeetingMinutesController::class, 'store'])->whereUuid('subject')->name('revise');
        });
    Route::prefix('acompanhamento')->name('followups.')->group(function () {
        Route::get('/', [AbsenceFollowupController::class, 'index'])->name('index');
        Route::get('/simulacao', [AbsenceFollowupController::class, 'simulation'])->name('simulation');
        Route::get('/{contact}', [AbsenceFollowupController::class, 'show'])->whereNumber('contact')->name('show');
        Route::get('/{contact}/nova-tentativa', [AbsenceFollowupController::class, 'create'])->whereNumber('contact')->name('create');
        Route::post('/{contact}/nova-tentativa', [AbsenceFollowupController::class, 'store'])->whereNumber('contact')->name('store');
    });
    Route::prefix('/eventos/{event}/datas/{occurrence}/chamadas')->name('attendance.')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->whereUuid(['event', 'occurrence'])->name('index');
        Route::get('/{classroom}/nova', [AttendanceController::class, 'create'])->whereUuid(['event', 'occurrence'])->whereNumber('classroom')->name('create');
        Route::post('/{classroom}', [AttendanceController::class, 'store'])->whereUuid(['event', 'occurrence'])->whereNumber('classroom')->name('store');
        Route::get('/{classroom}', [AttendanceController::class, 'show'])->whereUuid(['event', 'occurrence'])->whereNumber('classroom')->name('show');
        Route::get('/{classroom}/editar', [AttendanceController::class, 'edit'])->whereUuid(['event', 'occurrence'])->whereNumber('classroom')->name('edit');
        Route::post('/{classroom}/editar', [AttendanceController::class, 'save'])->whereUuid(['event', 'occurrence'])->whereNumber('classroom')->name('save');
        Route::post('/{classroom}/fechar', [AttendanceController::class, 'close'])->whereUuid(['event', 'occurrence'])->whereNumber('classroom')->name('close');
        Route::get('/{classroom}/historico', [AttendanceController::class, 'history'])->whereUuid(['event', 'occurrence'])->whereNumber('classroom')->name('history');
        Route::get('/{classroom}/licao', [AttendanceController::class, 'lesson'])
            ->whereUuid(['event', 'occurrence'])->whereNumber('classroom')->name('lesson.create');
        Route::post('/{classroom}/licao', [AttendanceController::class, 'recordLesson'])
            ->whereUuid(['event', 'occurrence'])->whereNumber('classroom')->name('lesson.store');
        Route::get('/{classroom}/corrigir/{mark}', [AttendanceController::class, 'correction'])
            ->whereUuid(['event', 'occurrence'])->whereNumber(['classroom', 'mark'])->name('correction');
        Route::post('/{classroom}/corrigir/{mark}', [AttendanceController::class, 'correct'])
            ->whereUuid(['event', 'occurrence'])->whereNumber(['classroom', 'mark'])->name('correct');
    });
    Route::prefix('/eventos/{event}/datas/{occurrence}')->name('registrations.')->group(function () {
        Route::get('/inscrever', [EventRegistrationController::class, 'create'])->whereUuid(['event', 'occurrence'])->name('create');
        Route::post('/inscrever', [EventRegistrationController::class, 'store'])->whereUuid(['event', 'occurrence'])->name('store');
        Route::get('/inscritos', [EventRegistrationController::class, 'roster'])->whereUuid(['event', 'occurrence'])->name('roster');
        Route::get('/inscricoes/configurar', [EventRegistrationController::class, 'settings'])->whereUuid(['event', 'occurrence'])->name('settings');
        Route::post('/inscricoes/configurar', [EventRegistrationController::class, 'update'])->whereUuid(['event', 'occurrence'])->name('update');
    });
    Route::prefix('/eventos/{event}/datas/{occurrence}')
        ->name('occurrences.')->group(function () {
            Route::get('/', [CalendarEventController::class, 'show'])->whereUuid(['event', 'occurrence'])->name('show');
            Route::get('/editar', [CalendarOccurrenceController::class, 'edit'])->whereUuid(['event', 'occurrence'])->name('edit');
            Route::post('/editar', [CalendarOccurrenceController::class, 'update'])->whereUuid(['event', 'occurrence'])->name('update');
            Route::get('/cancelar', [CalendarOccurrenceController::class, 'cancel'])->whereUuid(['event', 'occurrence'])->name('cancel');
            Route::post('/cancelar', [CalendarOccurrenceController::class, 'cancelDate'])->whereUuid(['event', 'occurrence'])->name('cancel.store');
        });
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
        ->whereIn('kind', ['evento', 'orientacao', 'alteracao'])->whereUuid('publication')->name('pastoral.show');
    Route::post('/aprovacoes/{kind}/{publication}', [CalendarPastoralController::class, 'decide'])
        ->whereIn('kind', ['evento', 'orientacao', 'alteracao'])->whereUuid('publication')->name('pastoral.decide');
});

Route::prefix('agenda/eventos/{event}/datas/{occurrence}/inscricao-delegada/{delegation}')
    ->name('calendar.registrations.delegated.')->middleware([EnsureStructureDemo::class, EnsureCommunityAccount::class])->group(function () {
        Route::get('/', [EventRegistrationController::class, 'delegatedCreate'])->whereUuid(['event', 'occurrence', 'delegation'])->name('create');
        Route::post('/', [EventRegistrationController::class, 'delegatedStore'])->whereUuid(['event', 'occurrence', 'delegation'])->name('store');
    });
