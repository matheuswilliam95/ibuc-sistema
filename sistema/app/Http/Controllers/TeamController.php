<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Access\RoleCatalog;
use App\Accounts\PilotAccounts;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\Level;
use App\Models\LocalUnit;
use App\Models\Region;
use App\Models\User;
use App\Organization\ResponsibilityAccess;
use App\Organization\ResponsibilityArea;
use App\Organization\TeamDirectory;
use App\Organization\TeamNavigation;
use App\Profiles\ProfilePages;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class TeamController extends Controller
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly TeamDirectory $directory,
        private readonly ResponsibilityAccess $board,
        private readonly PilotAccounts $pilot,
    ) {}

    public function index(Request $request): View
    {
        $page = $this->page($request);
        $people = $this->directory->people($page['sources'])
            ->when($page['filters']['q'] ?? null, fn ($query, $name) => $query->where('name', 'ilike', ProfilePages::namePattern($name)))
            ->orderBy('name')->orderBy('id')->simplePaginate(20)->appends($page['filters']);

        return view('team.index', $page + ['people' => $people] + $this->directory->records($page['sources'], $people->getCollection()));
    }

    public function show(Request $request, int $account): View
    {
        $page = $this->page($request);
        $person = $this->directory->people($page['sources'])->findOrFail($account);
        $page['structurePageTitle'] = $person->name;

        return view('team.show', $page + ['person' => $person]
            + $this->directory->records($page['sources'], new Collection([$person]), $page['filters']));
    }

    public function functionForm(Request $request, int $account): View|RedirectResponse
    {
        $page = $this->page($request);
        $person = $this->directory->people($page['sources'])->addSelect('person_id', 'email')->findOrFail($account);
        abort_if(! $person->is_active || $person->id === $request->user()->id, 403);

        $unavailable = $page['unit'] && ($page['managementAreas'] !== [] || $page['sources']['canManagePilot'])
            ? $this->directory->functionRestrictions($page['sources'], $page['binding'], $page['unit'], $person) : [];
        $areas = $this->areaOptions($request, $page, $person, $unavailable);
        $roles = $this->pilotOptions($request, $page, $person, $unavailable);
        $options = collect($areas + $roles);
        $choice = $request->validate(['function' => ['nullable', 'string', 'max:40']])['function'] ?? null;
        if ($choice !== null) {
            $selected = $options->get($choice);
            $chooser = ['account' => $person->id] + $page['filters'];
            if ($selected === null && $options->keys()->contains(fn (string $key) => str_starts_with($key, $choice.':'))) {
                return redirect()->route('team.functions.create', $chooser);
            }
            abort_if($selected === null, 403);
            if ($selected['reason'] !== null) {
                return redirect()->route('team.functions.create', $chooser)
                    ->withErrors(['function' => 'Função indisponível no núcleo. '.$selected['reason'].'.']);
            }

            $origin = TeamNavigation::fromFilters($page['filters'], $person->id);
            if (isset($selected['area'])) {
                return redirect()->route('responsibilities.create', array_filter([
                    'unit' => $page['unit']->id, 'region' => $page['unit']->region_id,
                    'area_filter' => $selected['area']->value, 'member' => $person->id,
                    'level_filter' => $selected['level'] ?? null,
                ]) + $origin);
            }

            return redirect()->route('accounts.pilot.contexts.create', array_filter([
                'account' => $person->id, 'region' => $page['region']?->id, 'preset_role' => $selected['role'],
                'preset_classroom' => $selected['classroom'] ?? null,
            ]) + $origin);
        }

        $page['structurePageTitle'] = 'Adicionar função';
        $canContinue = $options->contains(fn (array $option) => $option['reason'] === null);

        return view('team.function', $page + compact('person', 'areas', 'roles', 'canContinue'));
    }

    private function page(Request $request): array
    {
        $actor = $request->user();
        $context = $this->access->current($actor);
        $binding = $this->access->resolve($actor, $context);
        abort_unless($binding instanceof AccessAssignment && in_array('structure.view', RoleCatalog::permissions($binding->role), true), 403);
        $values = $request->validate([
            'region' => ['nullable', 'integer', 'min:1'], 'unit' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $regions = $this->access->query($actor, $context, Region::class)->orderBy('name')->get(['id', 'name']);
        $unitId = $values['unit'] ?? $binding->local_unit_id;
        $unitQuery = $this->access->query($actor, $context, LocalUnit::class);
        $unit = $unitId ? (clone $unitQuery)->findOrFail($unitId) : null;
        $regionId = $values['region'] ?? $unit?->region_id ?? $binding->region_id;
        $region = $regionId ? $regions->firstWhere('id', (int) $regionId) : null;
        abort_if(($regionId && ! $region) || ($unit && $unit->region_id !== $region?->id), 404);
        $units = $unitQuery->when($region, fn ($query) => $query->where('region_id', $region->id))
            ->with('region:id,name')->orderBy('name')->get(['id', 'region_id', 'name']);
        $filters = array_filter(['region' => $region?->id, 'unit' => $unit?->id] + $values, fn ($value) => $value !== null && $value !== '');
        $sources = $this->directory->sources($actor, $context, $binding, $region, $unit);
        $managementAreas = $this->board->managementAreas($actor, $binding);
        $canViewBoard = $unit && $this->board->canView($binding, $unit);

        return [
            'structurePageTitle' => 'Equipe e acessos', 'pageKey' => 'team', 'binding' => $binding,
            'currentContext' => $context, 'contextLabel' => $this->access->label($actor, $context),
        ] + compact('region', 'regions', 'unit', 'units', 'filters', 'managementAreas', 'sources', 'canViewBoard');
    }

    private function areaOptions(Request $request, array $page, User $person, array $unavailable): array
    {
        $unit = $page['unit'];
        $areas = $page['managementAreas'];
        if (! $unit || $areas === []) {
            return [];
        }
        $ineligible = $this->board->knownAccounts($unit, $request->user())->whereKey($person->id)->exists()
            ? null : 'Conta indisponível para nova designação';
        $levels = in_array(ResponsibilityArea::Teachers, $areas, true)
            ? Level::where('region_id', $unit->region_id)->with('edition:id,name,version')->orderBy('curriculum_edition_id')->orderBy('position')->get()
            : collect();
        $levelNames = $levels->countBy('name');
        $options = [];
        foreach ($areas as $area) {
            $key = 'area:'.$area->value;
            if ($area !== ResponsibilityArea::Teachers || $levels->isEmpty()) {
                $options[$key] = ['label' => $area->label(), 'area' => $area,
                    'reason' => $unavailable[$key] ?? ($area === ResponsibilityArea::Teachers ? 'Nenhum nível cadastrado' : $ineligible)];

                continue;
            }
            foreach ($levels as $level) {
                $levelKey = $key.':'.$level->id;
                $label = $area->label().' · '.$level->name;
                if ($levelNames[$level->name] > 1) {
                    $label .= ' · '.$level->edition->name.' v'.$level->edition->version;
                }
                $options[$levelKey] = ['label' => $label, 'area' => $area, 'level' => $level->id,
                    'reason' => $unavailable[$levelKey] ?? $ineligible];
            }
        }

        return $options;
    }

    private function pilotOptions(Request $request, array $page, User $person, array $unavailable): array
    {
        if (! (clone $page['sources']['pilotAccounts'])->whereKey($person->id)->exists()) {
            return [];
        }
        $unit = $page['unit'];
        $roles = $this->pilot->roles($request->user(), $page['currentContext'], creating: false);
        $classrooms = $unit ? $this->access->query($request->user(), $page['currentContext'], Classroom::class)
            ->where('local_unit_id', $unit->id)->orderBy('name')->orderBy('id')->get(['id', 'name']) : collect();
        $options = [];
        foreach ($roles as $role) {
            $scope = PilotAccounts::scopeFor($role);
            if ($unit && ! in_array($scope, ['unit', 'classroom'], true)) {
                continue;
            }
            $key = 'pilot:'.$role;
            $label = PilotAccounts::LABELS[$role].' · Piloto';
            if (! $unit || $scope !== 'classroom' || $classrooms->isEmpty()) {
                $options[$key] = ['label' => $label, 'role' => $role,
                    'reason' => $unavailable[$key] ?? ($unit && $scope === 'classroom' ? 'Nenhuma turma cadastrada' : null)];

                continue;
            }
            foreach ($classrooms as $classroom) {
                $classroomKey = $key.':'.$classroom->id;
                $options[$classroomKey] = ['label' => $label.' · '.$classroom->name, 'role' => $role, 'classroom' => $classroom->id,
                    'reason' => $unavailable[$classroomKey] ?? null];
            }
        }

        return $options;
    }
}
