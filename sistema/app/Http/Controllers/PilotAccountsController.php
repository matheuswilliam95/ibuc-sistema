<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Accounts\PilotAccounts;
use App\Models\Classroom;
use App\Models\LocalUnit;
use App\Models\Region;
use App\Models\User;
use App\Organization\TeamNavigation;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PilotAccountsController extends Controller
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly PilotAccounts $accounts,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->page($request, 'Contas do piloto');
        $accounts = $this->accounts->visibleAccounts($request->user(), $data['currentContext'])
            ->with(['pilotRegion:id,name', 'pilotUnit:id,name', 'accessAssignments' => function (HasMany $assignments) use ($data) {
                $this->accounts->scopeGrants($assignments->getQuery(), $data['source'])
                    ->with(['region:id,name', 'localUnit:id,name', 'classroom:id,name'])->orderBy('id');
            }])->orderBy('name')->orderBy('id')->simplePaginate(20)->withQueryString();

        return view('accounts.pilot.index', $data + compact('accounts'));
    }

    public function create(Request $request): View
    {
        return $this->form($request, $this->page($request, 'Cadastrar conta do piloto'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->page($request, 'Cadastrar conta do piloto');
        $this->checkTeamPlacement($request, $data);
        $account = $this->accounts->create($request->user(), $data['currentContext'], $request->only([
            'name', 'email', 'password', 'password_confirmation', 'role', 'scope_key',
        ]));

        return redirect()->to($this->resultUrl($data, $account->id))
            ->with('status', 'Conta cadastrada. Entregue o e-mail e a senha inicial à pessoa para que possa entrar.');
    }

    public function contextForm(Request $request, int $account): View
    {
        $data = $this->page($request, 'Adicionar contexto');
        $target = $this->accounts->visibleAccounts($request->user(), $data['currentContext'])
            ->where('is_active', true)->findOrFail($account);

        return $this->form($request, $data, $target);
    }

    public function addContext(Request $request, int $account): RedirectResponse
    {
        $data = $this->page($request, 'Adicionar contexto');
        $this->checkTeamPlacement($request, $data);
        $this->accounts->addContext($request->user(), $data['currentContext'], $account, $request->only(['role', 'scope_key']));

        return redirect()->to($this->resultUrl($data, $account))->with('status', 'Contexto disponível para esta conta.');
    }

    public function revokeContext(Request $request, int $account, int $assignment): RedirectResponse
    {
        $data = $this->page($request, 'Contas do piloto');
        $this->accounts->revokeContext($request->user(), $data['currentContext'], $account, $assignment);

        return redirect()->route('accounts.pilot.index', $data['filters'])->with('status', 'Contexto revogado.');
    }

    private function form(Request $request, array $data, ?User $account = null): View
    {
        $roles = $this->accounts->roles($request->user(), $data['currentContext'], creating: $account === null);
        if ($data['teamOrigin']) {
            $roles = array_values(array_filter($roles, fn (string $role) => $role !== 'family'
                && (! $data['teamUnit'] || in_array(PilotAccounts::scopeFor($role), ['unit', 'classroom'], true))));
        }
        $presets = $request->validate([
            'preset_role' => ['nullable', 'string', 'max:40'], 'preset_classroom' => ['nullable', 'integer', 'min:1'],
        ]);
        $preset = $presets['preset_role'] ?? null;
        $presetRole = in_array($preset, $roles, true) ? $preset : null;
        $units = $this->access->query($request->user(), $data['currentContext'], LocalUnit::class)
            ->when($data['teamUnit'], fn ($query, LocalUnit $unit) => $query->whereKey($unit->id))
            ->with('region:id,name')->orderBy('name')->get();
        $classrooms = $this->access->query($request->user(), $data['currentContext'], Classroom::class)
            ->when($data['teamUnit'], fn ($query, LocalUnit $unit) => $query->where('local_unit_id', $unit->id))
            ->with(['region:id,name', 'localUnit:id,name'])->orderBy('name')->get();
        $classroom = $account && $data['teamUnit'] && isset($presets['preset_classroom'])
            ? $classrooms->firstWhere('id', (int) $presets['preset_classroom']) : null;
        $presetScope = match ($presetRole ? PilotAccounts::scopeFor($presetRole) : null) {
            'region' => $data['region'] ? 'region:'.$data['region']->id : null,
            'unit' => $data['teamUnit'] ? 'unit:'.$data['teamUnit']->id : null,
            'classroom' => $classroom ? 'classroom:'.$classroom->id : null,
            default => null,
        };
        $teamBack = $data['teamOrigin'] ? $this->resultUrl($data, $account?->id) : null;

        return view('accounts.pilot.create', $data + compact('account', 'roles', 'units', 'classrooms', 'presetRole', 'presetScope', 'teamBack'));
    }

    private function page(Request $request, string $title): array
    {
        $actor = $request->user();
        $context = $this->access->current($actor);
        abort_unless($this->accounts->canManage($actor, $context), 403);
        $source = $this->access->resolve($actor, $context);
        $selected = $request->validate(['region' => ['nullable', 'integer', 'min:1']])['region'] ?? $source->region_id;
        $regions = $this->access->query($actor, $context, Region::class)->orderBy('name')->get();
        $region = $selected ? $regions->firstWhere('id', (int) $selected) : null;
        abort_if($selected && ! $region, 404);
        $teamOrigin = TeamNavigation::origin($request);
        $teamUnit = isset($teamOrigin['team_unit']) ? $this->access->query($actor, $context, LocalUnit::class)
            ->when($region, fn ($query) => $query->where('region_id', $region->id))->findOrFail($teamOrigin['team_unit']) : null;

        return [
            'structurePageTitle' => $title, 'pageKey' => 'pilot-accounts',
            'currentContext' => $context, 'contextLabel' => $this->access->label($actor, $context),
            'region' => $region, 'regions' => $regions, 'source' => $source,
            'filters' => ($region ? ['region' => $region->id] : []) + $teamOrigin,
            'teamOrigin' => $teamOrigin, 'teamUnit' => $teamUnit,
        ];
    }

    private function checkTeamPlacement(Request $request, array $data): void
    {
        if ($data['teamOrigin'] && $request->input('role') === 'family') {
            throw ValidationException::withMessages(['role' => 'Escolha uma função da equipe.']);
        }
        if (! $unit = $data['teamUnit']) {
            return;
        }
        $scope = $request->input('scope_key');
        if ($scope === 'unit:'.$unit->id || (is_string($scope) && preg_match('/\Aclassroom:([1-9][0-9]{0,17})\z/', $scope, $matches)
            && Classroom::where('local_unit_id', $unit->id)->whereKey($matches[1])->exists())) {
            return;
        }

        throw ValidationException::withMessages(['scope_key' => 'Escolha um local de atuação neste núcleo.']);
    }

    private function resultUrl(array $data, ?int $account): string
    {
        return $data['teamOrigin']
            ? TeamNavigation::destination($data['teamOrigin'], $data['region']?->id, $data['teamUnit']?->id, $account)
            : route('accounts.pilot.index', $data['filters']);
    }
}
