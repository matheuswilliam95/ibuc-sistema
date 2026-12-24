<?php

use App\Actions\Structure\CreateStructureRecord;
use App\Http\Controllers\AccessContextController;
use App\Http\Controllers\AssignmentsController;
use App\Http\Controllers\CommunityHomeController;
use App\Http\Controllers\HomologationLoginController;
use App\Http\Controllers\ProtectedPeopleController;
use App\Http\Controllers\StructureController;
use App\Http\Controllers\TeamController;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureHomologationAccess;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use App\Support\EvaluationEnvironment;
use App\Support\JourneyPreview;
use Illuminate\Support\Facades\Route;

if (EvaluationEnvironment::enabled()) {
    Route::withoutMiddleware(EnsureHomologationAccess::class)->group(function (): void {
        Route::get('/homologacao/entrar', [HomologationLoginController::class, 'show'])->name('homologation.login');
        Route::post('/homologacao/entrar', [HomologationLoginController::class, 'enter'])
            ->middleware('throttle:homologation.login')->name('homologation.enter');
    });
    Route::get('/', fn () => redirect()->route(EvaluationEnvironment::examplesEnabled() ? 'design-system' : 'pwa.start'));
    Route::get('/identidade-visual', fn () => EvaluationEnvironment::examplesEnabled()
        ? view('design-system') : redirect()->route('pwa.start'))->name('design-system');
    Route::get('/jornadas', fn () => EvaluationEnvironment::examplesEnabled()
        ? view('journeys', ['preview' => JourneyPreview::data()]) : redirect()->route('pwa.start'))->name('journeys');
    require __DIR__.'/accounts.php';
    require __DIR__.'/representation.php';
    require __DIR__.'/enrollment.php';
    require __DIR__.'/waitlist.php';
    require __DIR__.'/library.php';
    require __DIR__.'/announcements.php';
    require __DIR__.'/topics.php';
    require __DIR__.'/calendar.php';
    require __DIR__.'/materials.php';
    Route::middleware(EnsureStructureDemo::class)->group(function () {
        Route::get('/app', [AccessContextController::class, 'start'])->middleware(EnsureCommunityAccount::class)->name('pwa.start');
        Route::get('/acessos/demonstracao', [AccessContextController::class, 'demo'])->name('access.demo');
        Route::post('/acessos/demonstracao', [AccessContextController::class, 'enterDemo'])->name('access.enter-demo');
        Route::get('/acessos/contextos', [AccessContextController::class, 'contexts'])->middleware(EnsureCommunityAccount::class)->name('access.contexts');
        Route::post('/acessos/contexto', [AccessContextController::class, 'activate'])->middleware(EnsureCommunityAccount::class)->name('access.activate');
        Route::post('/acessos/sair', [AccessContextController::class, 'logout'])->name('access.logout');
    });
    Route::middleware([EnsureStructureDemo::class, EnsureCommunityAccount::class, RequireAccessContext::class])->group(function () {
        require __DIR__.'/profiles.php';
        require __DIR__.'/responsibilities.php';
        require __DIR__.'/treasury.php';
        Route::get('/equipe', [TeamController::class, 'index'])->name('team.index');
        Route::get('/equipe/{account}', [TeamController::class, 'show'])->whereNumber('account')->name('team.show');
        Route::get('/equipe/{account}/funcoes/nova', [TeamController::class, 'functionForm'])->whereNumber('account')->name('team.functions.create');
        Route::get('/minha-familia', [CommunityHomeController::class, 'family'])->name('home.family');
        Route::get('/meu-trabalho', [CommunityHomeController::class, 'work'])->name('home.work');
        Route::get('/acessos/atribuicoes', [AssignmentsController::class, 'index'])->name('access.assignments');
        Route::get('/acessos/atribuicoes/{kind}/nova', [AssignmentsController::class, 'create'])
            ->whereIn('kind', ['segunda-conta', 'direcao-regional'])->name('access.leadership.create');
        Route::post('/acessos/atribuicoes/{kind}/nova', [AssignmentsController::class, 'store'])
            ->whereIn('kind', ['segunda-conta', 'direcao-regional'])->middleware('throttle:accounts.links')->name('access.leadership.store');
        Route::get('/acessos/atribuicoes/{assignment}/conferir', [AssignmentsController::class, 'review'])
            ->whereNumber('assignment')->name('access.leadership.review');
        Route::post('/acessos/atribuicoes/{assignment}/aprovar', [AssignmentsController::class, 'approve'])
            ->whereNumber('assignment')->middleware('throttle:accounts.links')->name('access.leadership.approve');
        Route::post('/acessos/atribuicoes/{assignment}/novo-convite', [AssignmentsController::class, 'renew'])
            ->whereNumber('assignment')->middleware('throttle:accounts.links')->name('access.leadership.renew');
        Route::post('/acessos/atribuicoes/{assignment}/revogar', [AssignmentsController::class, 'revoke'])->whereNumber('assignment')->name('access.revoke');
        Route::get('/estrutura/turmas/{classroom}/alunos', [ProtectedPeopleController::class, 'roster'])->whereNumber('classroom')->name('access.roster');
        Route::get('/familia/dependente', [ProtectedPeopleController::class, 'family'])->name('access.family');
        Route::get('/estrutura', [StructureController::class, 'index'])->name('structure.index');
        Route::get('/estrutura/regionais', [StructureController::class, 'regions'])->name('structure.regions');
        Route::get('/estrutura/regionais/{region}', [StructureController::class, 'showRegion'])->whereNumber('region')->name('structure.regions.show');
        Route::get('/estrutura/regionais/{region}/atribuicoes', [AssignmentsController::class, 'regional'])->whereNumber('region')->name('access.assignments.regional');
        Route::post('/estrutura/regionais/{region}/atribuicoes/{assignment}/revogar', [AssignmentsController::class, 'revokeRegional'])
            ->whereNumber(['region', 'assignment'])->name('access.revoke.regional');
        Route::get('/estrutura/nucleos', [StructureController::class, 'units'])->name('structure.units');
        Route::get('/estrutura/nucleos/{unit}', [StructureController::class, 'showUnit'])->whereNumber('unit')->name('structure.units.show');
        Route::get('/estrutura/turmas', [StructureController::class, 'classrooms'])->name('structure.classrooms');
        Route::get('/estrutura/ofertas', [StructureController::class, 'offerings'])->name('structure.offerings');
        Route::get('/estrutura/curriculo', [StructureController::class, 'curriculum'])->name('structure.curriculum');
        Route::get('/estrutura/curriculo/niveis/{level}/editar', [StructureController::class, 'editLevel'])->whereNumber('level')->name('structure.levels.edit');
        Route::patch('/estrutura/curriculo/niveis/{level}', [StructureController::class, 'updateLevel'])->whereNumber('level')->name('structure.levels.update');
        Route::get('/estrutura/novo-cadastro', [StructureController::class, 'createIndex'])->name('structure.create.index');
        Route::get('/estrutura/novo-cadastro/{type}', [StructureController::class, 'create'])->whereIn('type', CreateStructureRecord::TYPES)->name('structure.create');
        Route::post('/estrutura/{type}', [StructureController::class, 'store'])->whereIn('type', CreateStructureRecord::TYPES)->name('structure.store');
    });
}
