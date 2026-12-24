<?php

namespace App\Http\Controllers;

use App\Audit\AuditAction;
use App\Models\AccessAssignment;
use App\Models\Level;
use App\Models\UnitResponsibility;
use App\Organization\ResponsibilityAccess;
use App\Organization\ResponsibilityArea;
use App\Organization\TeamNavigation;
use App\Organization\UnitResponsibilities;
use App\Profiles\ProfilePages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class UnitResponsibilityController extends Controller
{
    public function __construct(
        private readonly ProfilePages $pages,
        private readonly ResponsibilityAccess $access,
        private readonly UnitResponsibilities $responsibilities,
    ) {}

    public function index(Request $request, int $unit): View
    {
        $data = $this->data($request, $unit, 'Responsáveis do núcleo');
        $filters = $data['boardFilters'];
        $query = $this->access->visible($data['binding'], $data['unit']);
        $this->applyState($query, $filters['state'] ?? 'open');
        if (isset($filters['search'])) {
            $pattern = ProfilePages::namePattern($filters['search']);
            $query->whereHas('members', fn (Builder $member) => $member->where(fn (Builder $name) => $name
                ->whereHas('user', fn (Builder $user) => $user->where('name', 'ilike', $pattern))
                ->orWhereHas('invitation', fn (Builder $invite) => $invite->where('name', 'ilike', $pattern))));
        }
        $designations = $query->when($filters['area_filter'] ?? null, fn (Builder $area, $id) => $area->where('area', (int) $id))
            ->when($filters['level_filter'] ?? null, fn (Builder $level, $id) => $level->where('level_id', (int) $id))
            ->with(['level.edition', 'members.user', 'members.invitation'])
            ->orderBy('id')->get()->groupBy(fn (UnitResponsibility $designation) => $designation->area->value);
        $levels = $this->levels($data);
        $fullBoard = in_array($data['binding']->role, ['regional_director', 'local_director'], true);
        if (! $fullBoard) {
            $visibleLevels = $designations->get(ResponsibilityArea::Teachers->value, collect())->pluck('level_id');
            $levels = $levels->whereIn('id', $visibleLevels);
        }

        return view('responsibilities.index', $data + compact('designations', 'levels', 'fullBoard'));
    }

    public function create(Request $request, int $unit): View
    {
        $data = $this->data($request, $unit, 'Nova designação');
        abort_if($data['managementAreas'] === [], 403);
        $previous = null;
        $entry = $request->validate(['previous' => ['nullable', 'integer', 'min:1'], 'member' => ['nullable', 'integer', 'min:1']]);
        $previousId = $entry['previous'] ?? null;
        if ($previousId !== null) {
            $previous = $this->access->visible($data['binding'], $data['unit'])->with('members.user')->findOrFail($previousId);
            abort_unless(in_array($previous->area, $data['managementAreas'], true) && $previous->state() === 'ended', 403);
        }
        $levels = $this->levels($data);
        $classrooms = $this->classrooms($data);
        $collaborators = $this->access->knownAccounts($data['unit'], $request->user(), $previous)->orderBy('name')->get(['id', 'name']);
        $memberId = isset($entry['member']) ? (int) $entry['member'] : null;
        abort_if($memberId !== null && ! $collaborators->contains('id', $memberId), 404);
        $teamOrigin = TeamNavigation::origin($request);
        $teamBack = $teamOrigin ? TeamNavigation::destination($teamOrigin, $data['unit']->region_id, $unit, $memberId) : null;
        $requestKey = (string) Str::uuid();

        return view('responsibilities.create', $data + compact('levels', 'classrooms', 'collaborators', 'previous', 'requestKey', 'memberId', 'teamBack', 'teamOrigin'));
    }

    public function store(Request $request, int $unit): RedirectResponse
    {
        $data = $this->data($request, $unit, 'Nova designação');
        abort_if($data['managementAreas'] === [], 403);
        $teamOrigin = TeamNavigation::origin($request);
        $record = $this->responsibilities->create($request->user(), $data['currentContext'], $unit, $request->post());

        return redirect()->route('responsibilities.show', $data['boardRoute'] + ['designation' => $record->id] + $teamOrigin)
            ->with('status', 'Designação registrada para conferência.');
    }

    public function show(Request $request, int $unit, int $designation): View
    {
        $data = $this->record($request, $unit, $designation, 'Designação do núcleo');
        $teamOrigin = $data['teamOrigin'];
        $members = $data['designation']->members;
        $account = $members->firstWhere('user_id', $teamOrigin['team_account'] ?? 0)?->user_id
            ?? $members->firstWhere('user_id', '!=', null)?->user_id;
        $teamBack = $teamOrigin ? TeamNavigation::destination(
            $teamOrigin,
            $teamOrigin['team_region'] ?? $data['unit']->region_id,
            $teamOrigin['team_unit'] ?? (isset($teamOrigin['team_account']) ? null : $unit),
            $account,
        ) : null;

        return view('responsibilities.show', $data + compact('teamBack'));
    }

    public function approve(Request $request, int $unit, int $designation): RedirectResponse
    {
        $data = $this->record($request, $unit, $designation, 'Designação do núcleo', manage: true);
        $fields = $request->validate([
            'reference' => ['required', 'string', 'min:5', 'max:250'],
            'unit_operations' => ['sometimes', 'boolean'],
        ]);
        $this->responsibilities->approve($request->user(), $data['currentContext'], $unit, $designation, $fields['reference'], (bool) ($fields['unit_operations'] ?? false));

        return $this->backToRecord($data, 'Designação aprovada.');
    }

    public function resend(Request $request, int $unit, int $designation, int $position): RedirectResponse
    {
        $data = $this->record($request, $unit, $designation, 'Designação do núcleo', manage: true);
        $key = $request->validate(['request_key' => ['required', 'uuid']])['request_key'];
        $this->responsibilities->resend($request->user(), $data['currentContext'], $unit, $designation, $position, $key);

        return $this->backToRecord($data, 'Um novo convite individual foi gerado para entrega.');
    }

    public function editClassrooms(Request $request, int $unit, int $designation): View
    {
        $data = $this->record($request, $unit, $designation, 'Alterar lotação em turmas', manage: true);
        $record = $data['designation'];
        abort_unless($record->area->usesClassrooms() && ! in_array($record->state(), ['ended', 'interrupted'], true), 409);

        return view('responsibilities.classrooms', $data + ['classrooms' => $this->classrooms($data, $record->level_id)]);
    }

    public function updateClassrooms(Request $request, int $unit, int $designation): RedirectResponse
    {
        $data = $this->record($request, $unit, $designation, 'Alterar lotação em turmas', manage: true);
        $fields = $request->validate(['classrooms' => ['array'], 'classrooms.*' => ['integer', 'min:1', 'distinct']]);
        $this->responsibilities->setClassrooms($request->user(), $data['currentContext'], $unit, $designation, $fields['classrooms'] ?? []);

        return $this->backToRecord($data, 'Lotação em turmas atualizada.');
    }

    public function confirmEnd(Request $request, int $unit, int $designation): View
    {
        $data = $this->record($request, $unit, $designation, 'Encerrar designação', manage: true);
        abort_if($data['designation']->state() === 'ended', 409);

        return view('responsibilities.end', $data);
    }

    public function end(Request $request, int $unit, int $designation): RedirectResponse
    {
        $data = $this->record($request, $unit, $designation, 'Encerrar designação', manage: true);
        $reason = $request->validate(['end_reason' => ['required', 'string', 'min:5', 'max:250']])['end_reason'];
        $this->responsibilities->end($request->user(), $data['currentContext'], $unit, $designation, $reason);

        return $this->backToRecord($data, 'Designação encerrada. Registre uma nova composição se houver continuidade.');
    }

    public function history(Request $request, int $unit, int $designation): View
    {
        $data = $this->record($request, $unit, $designation, 'Histórico da designação');
        $labels = [
            AuditAction::ResponsibilityCreated->value => 'Cadastro',
            AuditAction::ResponsibilityApproved->value => 'Aprovação',
            AuditAction::ResponsibilityClassroomsAssigned->value => 'Alteração de lotação',
            AuditAction::ResponsibilityEnded->value => 'Encerramento',
        ];
        $events = DB::table('audit_events')->leftJoin('users', 'users.id', '=', 'audit_events.actor_id')
            ->where('local_unit_id', $unit)->where('resource_id', $designation)->whereIn('action', array_keys($labels))
            ->orderBy('occurred_at')->orderBy('audit_events.id')->get(['action', 'occurred_at', 'users.name']);

        return view('responsibilities.history', $data + compact('events', 'labels'));
    }

    public function suggestions(Request $request, int $unit): View
    {
        $data = $this->data($request, $unit, 'Conferir lotações existentes');
        abort_if($data['managementAreas'] === [], 403);
        $assignments = AccessAssignment::inEffect()->where('local_unit_id', $unit)->whereNull('unit_responsibility_member_id')
            ->whereIn('role', ['local_director', 'secretary', 'coordinator', 'teacher'])
            ->whereHas('user', fn (Builder $user) => $user->where('is_active', true))
            ->with(['user:id,name', 'classroom.level'])->orderBy('role')->orderBy('id')->get();

        return view('responsibilities.suggestions', $data + compact('assignments'));
    }

    private function data(Request $request, int $id, string $title): array
    {
        $data = $this->pages->data($request, $title, 'responsibilities');
        $binding = $data['binding'];
        abort_unless($binding instanceof AccessAssignment, 403);
        $unit = $this->access->unit($binding, $id);
        abort_unless($this->access->canView($binding, $unit), 403);
        $boardFilters = Validator::make($request->query(), [
            'area_filter' => ['nullable', Rule::enum(ResponsibilityArea::class)],
            'level_filter' => ['nullable', 'integer', 'min:1'],
            'state' => ['nullable', Rule::in(['open', ...array_keys(UnitResponsibility::STATES)])],
            'search' => ['nullable', 'string', 'max:120'],
        ])->validate();
        $boardFilters = array_filter($boardFilters, fn ($value) => $value !== null && $value !== '');
        $boardRoute = ['unit' => $id, 'region' => $unit->region_id] + $boardFilters;
        $managementAreas = $this->access->managementAreas($request->user(), $binding);

        return $data + compact('unit', 'boardFilters', 'boardRoute', 'managementAreas') + ['responsibilityUnit' => $unit];
    }

    private function record(Request $request, int $unit, int $id, string $title, bool $manage = false): array
    {
        $data = $this->data($request, $unit, $title);
        $designation = $this->access->visible($data['binding'], $data['unit'])
            ->with(['members.user', 'members.invitation.link', 'members.invitation.assignment.user', 'level.edition',
                'classrooms.level'])->findOrFail($id);
        $canManage = in_array($designation->area, $data['managementAreas'], true);
        abort_if($manage && ! $canManage, 403);

        $teamOrigin = TeamNavigation::origin($request);

        return $data + compact('designation', 'canManage', 'teamOrigin') + ['recordRoute' => $data['boardRoute'] + ['designation' => $id] + $teamOrigin];
    }

    private function levels(array $data): Collection
    {
        return Level::where('region_id', $data['unit']->region_id)->with('edition')->orderBy('curriculum_edition_id')->orderBy('position')->get();
    }

    private function classrooms(array $data, ?int $level = null): Collection
    {
        return $data['unit']->classrooms()->when($level, fn (Builder $classrooms, int $id) => $classrooms->where('level_id', $id))
            ->with(['offering:id,name', 'level:id,name'])->orderBy('name')->get();
    }

    private function applyState(Builder $query, string $state): void
    {
        match ($state) {
            'pending' => $query->open()->whereNull('approved_at'),
            'scheduled' => $query->open()->eligible()->whereNotNull('approved_at')->where('starts_at', '>', now()),
            'active' => $query->inEffect(),
            'interrupted' => $query->open()->whereNotNull('approved_at')
                ->whereNotIn('id', UnitResponsibility::eligible()->select('id')),
            'ended' => $query->where(fn (Builder $ended) => $ended->whereNotNull('ended_at')->orWhere('ends_at', '<=', now())),
            default => $query->open(),
        };
    }

    private function backToRecord(array $data, string $message): RedirectResponse
    {
        return redirect()->route('responsibilities.show', $data['recordRoute'])->with('status', $message);
    }
}
