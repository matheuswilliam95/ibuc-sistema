<?php

namespace App\Http\Controllers;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\LeadershipAppointments;
use App\Actions\Structure\CreateStructureRecord;
use App\Actions\Structure\SaveLevel;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\CurriculumEdition;
use App\Models\CurriculumModule;
use App\Models\Level;
use App\Models\LocalUnit;
use App\Models\ModuleOffering;
use App\Models\PedagogicalRule;
use App\Models\Region;
use App\Organization\ResponsibilityAccess;
use App\Queries\ClassroomDirectory;
use App\Waitlist\WaitlistAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class StructureController extends Controller
{
    private const PAGES = [
        'organization' => ['structure.index', 'Organização'],
        'regions' => ['structure.regions', 'Regionais'],
        'units' => ['structure.units', 'Núcleos'],
        'classrooms' => ['structure.classrooms', 'Turmas'],
        'offerings' => ['structure.offerings', 'Ofertas'],
        'curriculum' => ['structure.curriculum', 'Currículo'],
        'create' => ['structure.create.index', 'Novo cadastro'],
    ];

    private const FORM_LABELS = ['region' => 'Regional', 'unit' => 'Núcleo', 'edition' => 'Edição', 'level' => 'Nível', 'module' => 'Módulo', 'rule' => 'Regulamento', 'offering' => 'Oferta', 'classroom' => 'Turma'];

    private const EDITION_CHILDREN = ['level', 'module', 'rule'];

    public function index(Request $request): View|RedirectResponse
    {
        $data = $this->context($request, 'organization');
        // Preserve bookmarks from the original combined screen.
        if ($request->filled('form')) {
            $legacy = $request->validate(['form' => ['required', Rule::in(CreateStructureRecord::TYPES)]]);

            return redirect()->route('structure.create', ['type' => $legacy['form'], 'region' => $data['region']?->id]);
        }
        if ($request->hasAny(['q', 'unit'])) {
            return redirect()->route('structure.classrooms', $data['filters']);
        }

        return view('structure.overview', $data + ['counts' => [
            'units' => $data['units']->count(),
            'classrooms' => $data['region'] ? $this->allowed(Classroom::class)->where('region_id', $data['region']->id)->count() : 0,
            'offerings' => $data['region'] ? $this->allowed(ModuleOffering::class)->where('region_id', $data['region']->id)->count() : 0,
            'curriculum' => $data['region'] ? $this->allowed(CurriculumEdition::class)->where('region_id', $data['region']->id)->count() : 0,
        ]]);
    }

    public function units(Request $request): View
    {
        return view('structure.units', $this->context($request, 'units'));
    }

    public function regions(Request $request): View
    {
        return view('structure.regions', $this->context($request, 'regions'));
    }

    public function showRegion(Request $request, int $region, LeadershipAppointments $leadership): View
    {
        $data = $this->context($request, 'regions', $region);
        $actor = $request->user();
        $context = $data['currentContext'];

        return view('structure.region', [
            'structurePageTitle' => $data['region']->name,
            'canManageAssignments' => app(AccessControl::class)->permits($actor, $context, 'assignments.manage'),
            'canNominateDirector' => $leadership->canManage($actor, $context),
        ] + $data);
    }

    public function showUnit(Request $request, int $unit, ResponsibilityAccess $responsibilities, WaitlistAccess $waitlists): View
    {
        $localUnit = $this->allowed(LocalUnit::class)->findOrFail($unit);
        $data = $this->context($request, 'units', $localUnit->region_id);
        $binding = app(AccessControl::class)->resolve($request->user(), $data['currentContext']);
        $waitlistPermissions = $waitlists->permissions($request->user(), $data['currentContext'], $localUnit);

        return view('structure.unit', [
            'structurePageTitle' => $localUnit->name,
            'unit' => $localUnit,
            'canViewResponsibilities' => $binding instanceof AccessAssignment && $responsibilities->canView($binding, $localUnit),
            'canOpenWaitlist' => in_array(true, $waitlistPermissions, true),
        ] + $data);
    }

    public function classrooms(Request $request, ClassroomDirectory $directory): View
    {
        $data = $this->context($request, 'classrooms');

        return view('structure.classrooms', $data + [
            'classrooms' => $data['region'] ? $directory->search($request->user(), $this->accessContext(), $data['region'], $data['filters']['unit'] ?? null, $data['filters']['q'] ?? '') : collect(),
        ]);
    }

    public function offerings(Request $request): View
    {
        $data = $this->context($request, 'offerings');

        return view('structure.offerings', $data + [
            'offerings' => $data['region'] ? $this->allowed(ModuleOffering::class)->where('region_id', $data['region']->id)
                ->when(isset($data['filters']['unit']), fn ($query) => $query->where('local_unit_id', $data['filters']['unit']))
                ->with(['localUnit', 'module', 'edition', 'rule'])->orderBy('starts_on')->orderBy('id')->get() : collect(),
        ]);
    }

    public function curriculum(Request $request): View
    {
        $data = $this->context($request, 'curriculum');
        $unitId = $data['filters']['unit'] ?? null;
        $visibleLevels = $this->allowed(Level::class)->select('levels.id')
            ->when($unitId, fn (Builder $levels) => $levels->forUnit($unitId));

        return view('structure.curriculum', $data + [
            'curriculumUnit' => $unitId ? $data['units']->firstWhere('id', $unitId) : null,
            'editions' => $data['region'] ? $this->allowed(CurriculumEdition::class)->where('region_id', $data['region']->id)
                ->with([
                    'levels' => fn ($q) => $q->whereIn('levels.id', $visibleLevels)->with(['localUnit:id,name', 'region:id'])->inCurriculumOrder(),
                    'modules' => fn ($q) => $q->orderBy('position'),
                    'rules' => fn ($q) => $q->orderBy('version'),
                ])
                ->orderBy('id')->get() : collect(),
        ]);
    }

    public function createIndex(Request $request): View
    {
        $back = $request->validate(['back' => ['nullable', Rule::in(array_keys(self::PAGES))]])['back'] ?? 'create';

        $data = $this->context($request, 'create');
        $labels = array_filter(self::FORM_LABELS, fn ($type) => app(AccessControl::class)->canCreate($request->user(), $this->accessContext(), $type, $data['region']), ARRAY_FILTER_USE_KEY);
        abort_if($labels === [], 403);

        return view('structure.create-index', $data + ['formLabels' => $labels, 'backPage' => $back]);
    }

    public function create(Request $request, string $type): View
    {
        abort_unless(in_array($type, CreateStructureRecord::TYPES, true), 404);
        $data = $this->context($request, 'create');
        $regionId = $data['region']?->id;
        Gate::forUser($request->user())->authorize('create', [Region::class, $this->accessContext(), $type, $data['region']]);
        $back = $request->validate(['back' => ['nullable', Rule::in(array_keys(self::PAGES))]])['back'] ?? $this->destination($type);
        $titles = ['region' => 'Nova regional', 'unit' => 'Novo núcleo', 'edition' => 'Nova edição', 'level' => 'Novo nível', 'module' => 'Novo módulo', 'rule' => 'Novo regulamento', 'offering' => 'Nova oferta', 'classroom' => 'Nova turma'];
        $isEditionChild = in_array($type, self::EDITION_CHILDREN, true);
        $editions = $regionId && ($isEditionChild || $type === 'offering')
            ? $this->allowed(CurriculumEdition::class)->where('region_id', $regionId)->orderBy('id')->get()
            : collect();
        $backUrl = route(self::PAGES[$back][0], ['region' => $regionId] + array_intersect_key($data['filters'], array_flip(['unit', 'q'])));
        $parentLevel = null;
        if ($type === 'level' && $request->filled('parent')) {
            $parentId = $request->validate(['parent' => ['required', 'integer', 'min:1']])['parent'];
            $parentLevel = $this->allowed(Level::class)->where('region_id', $regionId)->whereNull('parent_level_id')->with('edition')->findOrFail($parentId);
        }
        $selectedEdition = $parentLevel?->edition;
        if (! $selectedEdition && $isEditionChild && $request->filled('edition')) {
            $editionId = $request->validate(['edition' => ['required', 'integer']])['edition'];
            $selectedEdition = $editions->firstWhere('id', (int) $editionId);
            abort_unless($selectedEdition, 404);
        }
        if ($selectedEdition && $back === 'curriculum') {
            $backUrl .= '#edicao-'.$selectedEdition->id;
        }

        return view('structure.create', array_replace($data, [
            'structurePageTitle' => $parentLevel ? 'Novo subnível' : $titles[$type], 'contextRoute' => 'structure.create', 'contextParameters' => ['type' => $type],
            'formType' => $type, 'formLabels' => self::FORM_LABELS, 'backPage' => $back,
            'backUrl' => $backUrl, 'editions' => $editions, 'selectedEdition' => $selectedEdition, 'isEditionChild' => $isEditionChild, 'parentLevel' => $parentLevel,
            'modules' => $regionId && $type === 'offering' ? $this->allowed(CurriculumModule::class)->where('region_id', $regionId)->with('edition')->orderBy('position')->get() : collect(),
            'rules' => $regionId && $type === 'offering' ? $this->allowed(PedagogicalRule::class)->where('region_id', $regionId)->with('edition')->orderBy('version')->get() : collect(),
            'levels' => $regionId && $type === 'classroom' ? $this->allowed(Level::class)->where('region_id', $regionId)->with('edition')->inCurriculumOrder()->get() : collect(),
            'offerings' => $regionId && $type === 'classroom' ? $this->allowed(ModuleOffering::class)->where('region_id', $regionId)->with(['localUnit', 'module', 'edition'])->orderBy('starts_on')->get() : collect(),
        ]));
    }

    public function store(Request $request, string $type, CreateStructureRecord $create): RedirectResponse
    {
        $request->validate(['region_id' => ['nullable', 'integer']]);
        $region = $request->filled('region_id') ? $this->allowed(Region::class)->findOrFail($request->integer('region_id')) : null;
        $record = $create->handle($request->user(), $this->accessContext(), $type, $region, $request->all());
        if ($record instanceof Level && $record->parent_level_id) {
            return redirect()->to($this->levelCurriculumUrl($record, $record->local_unit_id))->with('status', 'Subnível cadastrado com sucesso.');
        }
        $status = match ($type) {
            'region' => 'Regional cadastrada com sucesso.',
            'unit' => 'Núcleo cadastrado em '.$region->name.'.',
            'classroom' => 'Turma cadastrada com sucesso.',
            'offering' => 'Oferta cadastrada em rascunho.',
            'edition' => 'Edição cadastrada em rascunho.',
            'level' => 'Nível cadastrado com sucesso.',
            'module' => 'Módulo cadastrado com sucesso.',
            'rule' => 'Regulamento cadastrado em rascunho.',
            default => 'Cadastro salvo no banco local. A configuração pedagógica permanece em rascunho.',
        };
        $destination = ['region' => $type === 'region' ? $record->id : $region->id];
        if ($type === 'offering' || ($type === 'classroom' && $request->filled('classroom_unit_id'))) {
            $destination['unit'] = $record->local_unit_id;
        }

        return redirect()->route(self::PAGES[$this->destination($type)][0], $destination)
            ->with('status', $status);
    }

    public function editLevel(Request $request, int $level): View
    {
        $record = $this->allowed(Level::class)->with(['edition', 'parentLevel', 'localUnit'])->findOrFail($level);
        $data = $this->context($request, 'curriculum', $record->region_id);
        Gate::forUser($request->user())->authorize('update', [$record, $this->accessContext()]);

        return view('structure.level-edit', [
            'structurePageTitle' => $record->parent_level_id ? 'Editar subnível' : 'Editar nível',
            'level' => $record, 'parentLevel' => $record->parentLevel, 'selectedEdition' => $record->edition,
            'backUrl' => $this->levelCurriculumUrl($record, $data['filters']['unit'] ?? null),
        ] + $data);
    }

    public function updateLevel(Request $request, int $level, SaveLevel $save): RedirectResponse
    {
        $record = $this->allowed(Level::class)->findOrFail($level);
        $data = $this->context($request, 'curriculum', $record->region_id);
        $saved = $save->update($request->user(), $this->accessContext(), $record, $request->all());

        return redirect()->to($this->levelCurriculumUrl($saved, $data['filters']['unit'] ?? null))
            ->with('status', $saved->parent_level_id ? 'Subnível atualizado com sucesso.' : 'Nível atualizado com sucesso.');
    }

    private function levelCurriculumUrl(Level $level, ?int $unitId): string
    {
        return route('structure.curriculum', ['region' => $level->region_id, 'unit' => $unitId]).'#edicao-'.$level->curriculum_edition_id;
    }

    private function destination(string $type): string
    {
        return match ($type) {
            'region' => 'regions', 'unit' => 'units', 'classroom' => 'classrooms', 'offering' => 'offerings',
            default => 'curriculum',
        };
    }

    private function context(Request $request, string $page, ?int $fixedRegion = null): array
    {
        $filters = $request->validate([
            'region' => ['nullable', 'integer'],
            'unit' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:120'],
        ]);
        if (isset($filters['unit'])) {
            $filters['unit'] = (int) $filters['unit'];
        }
        Gate::forUser($request->user())->authorize('viewAny', [Region::class, $this->accessContext()]);
        $regions = $this->allowed(Region::class)->orderBy('name')->get();
        $regionId = isset($filters['region']) ? (int) $filters['region'] : $fixedRegion;
        abort_if($fixedRegion !== null && $regionId !== $fixedRegion, 404);
        $region = $regionId === null ? $regions->first() : $regions->firstWhere('id', $regionId);
        abort_if($regionId !== null && ! $region, 404);
        $units = $region ? $this->allowed(LocalUnit::class)->where('region_id', $region->id)->orderBy('name')->get() : collect();
        abort_if(isset($filters['unit']) && ! $units->contains('id', $filters['unit']), 404);

        return [
            'regions' => $regions, 'region' => $region, 'units' => $units, 'filters' => $filters,
            'pageKey' => $page, 'structurePageTitle' => self::PAGES[$page][1],
            'contextRoute' => self::PAGES[$page][0], 'contextParameters' => [],
            'currentContext' => $this->accessContext(),
            'contextLabel' => app(AccessControl::class)->label($request->user(), $this->accessContext()),
            'canCreateStructure' => collect(array_keys(self::FORM_LABELS))->contains(fn ($type) => app(AccessControl::class)->canCreate($request->user(), $this->accessContext(), $type, $region)),
        ];
    }

    private function accessContext(): AccessContext
    {
        abort_unless(request()->user(), 403);

        return app(AccessControl::class)->current(request()->user());
    }

    private function allowed(string $model): Builder
    {
        return app(AccessControl::class)->query(request()->user(), $this->accessContext(), $model);
    }
}
