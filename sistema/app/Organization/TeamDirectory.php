<?php

namespace App\Organization;

use App\Access\AccessContext;
use App\Access\AssignmentManager;
use App\Access\LeadershipAppointments;
use App\Access\RoleCatalog;
use App\Accounts\PilotAccounts;
use App\Models\AccessAssignment;
use App\Models\LocalUnit;
use App\Models\Region;
use App\Models\UnitResponsibility;
use App\Models\UnitResponsibilityMember;
use App\Models\User;
use App\Profiles\CollaboratorAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class TeamDirectory
{
    public function __construct(
        private readonly CollaboratorAccess $profiles,
        private readonly AssignmentManager $assignments,
        private readonly PilotAccounts $pilot,
        private readonly ResponsibilityAccess $board,
        private readonly LeadershipAppointments $leadership,
    ) {}

    public function sources(User $actor, AccessContext $context, AccessAssignment $binding, ?Region $region, ?LocalUnit $unit): array
    {
        $profileAssignments = $this->scope($this->profiles->assignments($binding), $region, $unit);
        $canManage = in_array('assignments.manage', RoleCatalog::permissions($binding->role), true);
        $canReviewLeadership = $canManage && $this->leadership->canManage($actor, $context);
        $managed = $this->scope($canManage ? $this->assignments->manageable($actor, $context) : AccessAssignment::whereRaw('1 = 0'), $region, $unit);
        $designations = $this->scope($this->board->visibleInContext($binding), $region, $unit);
        $canManagePilot = $this->pilot->canManage($actor, $context);
        $pilotGrants = $this->scope($this->pilot->scopeGrants(AccessAssignment::query(), $binding), $region, $unit);
        $pilotAccounts = $canManagePilot ? $this->pilot->visibleAccounts($actor, $context) : User::whereRaw('1 = 0');
        $pilotAccounts->where(fn (Builder $accounts) => $accounts->whereDoesntHave('registrationRequest')
            ->orWhereHas('accessAssignments', fn (Builder $grants) => $this->pilot->scopeGrants($grants, $binding)));
        if ($region || $unit) {
            $pilotAccounts->where(fn (Builder $accounts) => $accounts
                ->where(fn (Builder $origin) => $origin->when($region, fn (Builder $item) => $item->where('pilot_region_id', $region->id))
                    ->when($unit, fn (Builder $item) => $item->where('pilot_local_unit_id', $unit->id)))
                ->orWhereIn('id', (clone $pilotGrants)->select('user_id')));
        }
        $members = UnitResponsibilityMember::whereNotNull('user_id')
            ->whereIn('unit_responsibility_id', (clone $designations)->select('id'));
        $accesses = AccessAssignment::where(fn (Builder $views) => $views
            ->whereIn('id', (clone $profileAssignments)->select('id'))
            ->orWhereIn('id', (clone $managed)->select('id'))
            ->orWhereIn('id', $pilotGrants->whereIn('user_id', (clone $pilotAccounts)->select('id'))->select('id')));

        return compact('profileAssignments', 'managed', 'pilotAccounts', 'members', 'accesses', 'canManage', 'canManagePilot', 'canReviewLeadership');
    }

    public function people(array $sources): Builder
    {
        return User::select(['id', 'name', 'is_active', 'email_verified_at'])
            ->where(fn (Builder $people) => $people
                ->whereIn('id', (clone $sources['accesses'])->select('user_id'))
                ->orWhereIn('id', (clone $sources['members'])->select('user_id'))
                ->orWhereIn('id', (clone $sources['pilotAccounts'])->select('id')));
    }

    public function functionRestrictions(array $sources, AccessAssignment $binding, LocalUnit $unit, User $person): array
    {
        $reasons = collect();
        $unitAreas = collect(ResponsibilityArea::cases())
            ->filter(fn (ResponsibilityArea $area) => RoleCatalog::scopes($area->operationalRole() ?? '') === 'unit')
            ->keyBy(fn (ResponsibilityArea $area) => $area->operationalRole());

        if ($this->board->canView($binding, $unit)) {
            $records = $this->board->visible($binding, $unit)->open()
                ->whereHas('members', fn (Builder $members) => $members->forIdentity($person))
                ->with('members.user')->get();
            foreach ($records as $record) {
                $state = UnitResponsibility::STATES[$record->state()];
                if ($state === UnitResponsibility::STATES['ended']) {
                    continue;
                }
                $area = 'area:'.$record->area->value.($record->level_id ? ':'.$record->level_id : '');
                $reasons->push(['option' => $area, 'state' => $state, 'reason' => $state]);
                $role = $record->area->operationalRole();
                if ($unitAreas->has($role)) {
                    $reasons->push(['option' => 'pilot:'.$role, 'state' => $state, 'reason' => 'Designação '.mb_strtolower($state)]);
                }
            }
        }

        $accesses = $this->openAssignments(clone $sources['accesses'])->where('local_unit_id', $unit->id)
            ->where('role', '<>', 'unit_team')->where(fn (Builder $same) => $same->where('user_id', $person->id)
            ->when($person->person_id, fn (Builder $match) => $match->orWhereHas('user', fn (Builder $account) => $account->where('person_id', $person->person_id))))->get();
        $active = AccessAssignment::inEffect()->whereKey($accesses->modelKeys())->pluck('id')->flip();
        foreach ($accesses as $access) {
            $state = $this->assignmentStatus($access, $active->has($access->id));
            $role = 'pilot:'.$access->role.($access->classroom_id ? ':'.$access->classroom_id : '');
            $reasons->push(['option' => $role, 'state' => $state, 'reason' => $state]);
            if ($area = $unitAreas->get($access->role)) {
                $reasons->push(['option' => 'area:'.$area->value, 'state' => $state, 'reason' => 'Atribuição '.mb_strtolower($state)]);
            }
        }

        $priority = array_flip(['Composição incompleta', 'Inativa', 'Programada', 'Aguardando aprovação', 'Vigente']);

        return $reasons->filter(fn (array $option) => isset($priority[$option['state']]))
            ->sortBy(fn (array $option) => $priority[$option['state']])->pluck('reason', 'option')->all();
    }

    public function records(array $sources, Collection $people, ?array $detailFilters = null): array
    {
        $history = $detailFilters !== null;
        $ids = $people->modelKeys();
        $members = (clone $sources['members'])->whereIn('user_id', $ids)
            ->when(! $history, fn (Builder $query) => $query->whereHas('responsibility', fn (Builder $record) => $record->open()))
            ->with(['responsibility.localUnit.region', 'responsibility.level', 'responsibility.members.user'])->latest('id')->get();
        $accesses = (clone $sources['accesses'])->whereIn('user_id', $ids)
            ->when(! $history, fn (Builder $query) => $this->openAssignments($query))
            ->with(['region', 'localUnit', 'classroom'])->latest('id')->get();
        $active = AccessAssignment::inEffect()->whereKey($accesses->modelKeys())->pluck('id')->flip();
        $profileIds = $history ? (clone $sources['profileAssignments'])->whereIn('user_id', $ids)->pluck('id')->flip() : collect();
        $managedIds = $history ? (clone $sources['managed'])->whereIn('user_id', $ids)->pluck('id')->flip() : collect();
        $pilotIds = (clone $sources['pilotAccounts'])->whereKey($ids)->pluck('id')->flip();
        $visibleMemberIds = $members->pluck('id')->flip();
        $items = $members->map(function (UnitResponsibilityMember $member) use ($detailFilters): array {
            $record = $member->responsibility;
            $state = $record->state();
            $name = $record->area->label().($record->level ? ' · '.$record->level->displayName() : '');
            $origin = $detailFilters === null ? [] : TeamNavigation::fromFilters($detailFilters, $member->user_id);

            return [
                'user_id' => $member->user_id, 'name' => $name, 'kind' => $record->member_count === 2 ? 'Designação em casal' : 'Designação individual',
                'scope' => $record->localUnit->region->name.' · '.$record->localUnit->name,
                'state' => UnitResponsibility::STATES[$state], 'tone' => $state === 'active' ? 'success' : ($state === 'ended' ? 'neutral' : 'warning'),
                'start' => $record->starts_at->setTimezone($record->localUnit->region->timezone)->format('d/m/Y H:i'),
                'end' => $record->ends_at?->setTimezone($record->localUnit->region->timezone)->format('d/m/Y H:i'),
                'link' => route('responsibilities.show', ['unit' => $record->local_unit_id, 'designation' => $record->id, 'region' => $record->region_id] + $origin),
                'action' => 'Ver designação', 'profile' => null,
            ];
        })->toBase();

        foreach ($accesses as $access) {
            if (! $history && $access->role === 'unit_team' && $visibleMemberIds->has($access->unit_responsibility_member_id)) {
                continue;
            }
            $state = $this->assignmentStatus($access, $active->has($access->id));
            $scope = collect([$access->region?->name, $access->localUnit?->name, $access->classroom?->name])->filter()->join(' · ');
            $profile = $profileIds->has($access->id)
                ? route('profiles.collaborators.show', ['assignment' => $access->id, 'region' => $access->region_id] + TeamNavigation::fromFilters($detailFilters, $access->user_id)) : null;
            $link = null;
            $action = null;
            if ($managedIds->has($access->id)) {
                if ($sources['canReviewLeadership'] && $access->status === 'pending' && $access->leadership_link_id !== null) {
                    $link = route('access.leadership.review', ['assignment' => $access->id, 'region' => $access->region_id]);
                    $action = 'Conferir nomeação';
                } else {
                    $link = $access->region_id ? route('access.assignments.regional', ['region' => $access->region_id]) : route('access.assignments');
                    $action = 'Ver atribuições';
                }
            }
            $timezone = $access->region?->timezone ?? 'America/Sao_Paulo';
            $items->push([
                'user_id' => $access->user_id,
                'name' => RoleCatalog::LABELS[$access->role],
                'kind' => $access->pilot_grant ? 'Acesso do piloto' : 'Atribuição',
                'scope' => $scope ?: 'Estrutura global', 'state' => $state, 'tone' => $state === 'Vigente' ? 'success' : (in_array($state, ['Revogada', 'Vencida'], true) ? 'neutral' : 'warning'),
                'start' => $access->starts_at->setTimezone($timezone)->format('d/m/Y H:i'), 'end' => $access->ends_at?->setTimezone($timezone)->format('d/m/Y H:i'),
                'link' => $link, 'action' => $action, 'profile' => $profile,
            ]);
        }

        return ['functions' => $items->groupBy('user_id'), 'pilotIds' => $pilotIds];
    }

    private function assignmentStatus(AccessAssignment $access, bool $active): string
    {
        return match (true) {
            $access->status === 'revoked' || $access->revoked_at !== null => 'Revogada',
            $access->ends_at && $access->ends_at <= now() => 'Vencida',
            $access->status === 'pending' => 'Aguardando aprovação',
            $access->starts_at > now() => 'Programada',
            $active => 'Vigente',
            default => 'Inativa',
        };
    }

    private function openAssignments(Builder $query): Builder
    {
        return $query->whereIn('status', ['active', 'pending'])->whereNull('revoked_at')
            ->where(fn (Builder $period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    private function scope(Builder $query, ?Region $region, ?LocalUnit $unit): Builder
    {
        return $query->when($region, fn (Builder $records) => $records->where('region_id', $region->id))
            ->when($unit, fn (Builder $records) => $records->where('local_unit_id', $unit->id));
    }
}
