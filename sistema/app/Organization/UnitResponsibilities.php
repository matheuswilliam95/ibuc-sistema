<?php

namespace App\Organization;

use App\Access\AccessContext;
use App\Access\AssignmentManager;
use App\Accounts\AccountInput;
use App\Accounts\LocalAccountMailbox;
use App\Accounts\StaffInvitations;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\Level;
use App\Models\LocalUnit;
use App\Models\StaffInvitation;
use App\Models\UnitResponsibility;
use App\Models\UnitResponsibilityMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class UnitResponsibilities
{
    public function __construct(
        private readonly ResponsibilityAccess $access,
        private readonly AssignmentManager $assignments,
        private readonly StaffInvitations $invitations,
        private readonly LocalAccountMailbox $mailbox,
    ) {}

    public function create(User $actor, AccessContext $context, int $unitId, array $fields): UnitResponsibility
    {
        if (is_array($fields['members'] ?? null)) {
            foreach ($fields['members'] as $position => $input) {
                if (is_array($input) && isset($input['email'])) {
                    $fields['members'][$position]['email'] = AccountInput::email($input['email']);
                }
            }
        }
        $data = Validator::make($fields, [
            'area' => ['required', Rule::enum(ResponsibilityArea::class)],
            'member_count' => ['required', 'integer', 'in:1,2'],
            'level_id' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'members' => ['required', 'list', 'size:'.(int) ($fields['member_count'] ?? 0)],
            'members.*' => ['required', 'array:user_id,name,email'],
            'members.*.user_id' => ['nullable', 'integer', 'min:1'],
            'members.*.name' => ['nullable', 'string', 'max:120', 'required_without:members.*.user_id'],
            'members.*.email' => ['nullable', 'string', 'max:254', 'email:rfc', 'required_without:members.*.user_id'],
            'classrooms' => ['array'],
            'classrooms.*' => ['integer', 'min:1', 'distinct'],
            'previous_id' => ['nullable', 'integer', 'min:1'],
            'request_key' => ['required', 'uuid'],
        ], [
            'members.size' => 'Informe a quantidade de integrantes correspondente à composição.',
            'members.*.name.required_without' => 'Escolha um colaborador ou informe o nome para o convite.',
            'members.*.email.required_without' => 'Informe o e-mail individual para o convite.',
        ])->validate();
        $area = ResponsibilityArea::from((int) $data['area']);

        return DB::transaction(function () use ($actor, $context, $unitId, $data, $area) {
            $this->assignments->serializeChanges();
            $unit = $this->access->manage($actor, $context, $unitId, $area);
            $fingerprint = hash('sha256', json_encode([$actor->id, $unitId, $data], JSON_THROW_ON_ERROR));
            if ($existing = UnitResponsibility::where('request_key', $data['request_key'])->first()) {
                abort_unless(hash_equals($existing->request_fingerprint, $fingerprint), 409);

                return $existing;
            }

            $starts = Carbon::parse($data['starts_at'], $unit->region->timezone);
            $ends = isset($data['ends_at']) ? Carbon::parse($data['ends_at'], $unit->region->timezone) : null;
            if ($ends && ($ends <= $starts || $ends <= now())) {
                throw ValidationException::withMessages(['ends_at' => 'Informe um término no futuro, posterior ao início.']);
            }
            $level = $this->level($unit, $area, $data['level_id'] ?? null);
            $previous = $this->previous($unit, $area, $level?->id, $data['previous_id'] ?? null);
            $classrooms = $this->classroomIds($unit, $area, $level?->id, $data['classrooms'] ?? []);
            $members = $this->memberInputs($unit, $actor, $data['members'], $previous);
            $this->assertMembersAvailable($unitId, $area, $level?->id ?? 0, $starts, $ends, $members);

            $responsibility = UnitResponsibility::create([
                'local_unit_id' => $unitId, 'region_id' => $unit->region_id, 'area' => $area,
                'level_id' => $level?->id, 'curriculum_edition_id' => $level?->curriculum_edition_id,
                'member_count' => (int) $data['member_count'], 'starts_at' => $starts, 'ends_at' => $ends,
                'requested_by' => $actor->id, 'previous_id' => $previous?->id,
                'request_key' => $data['request_key'], 'request_fingerprint' => $fingerprint,
            ]);
            $responsibility->setClassrooms($classrooms);
            foreach ($members as $position => $input) {
                $member = $responsibility->members()->create([
                    'local_unit_id' => $unit->id, 'area' => $area->value, 'level_key' => $level?->id ?? 0,
                    'member_count' => $responsibility->member_count, 'position' => $position + 1, 'user_id' => $input['account']?->id,
                ]);
                if ($input['account'] === null) {
                    $this->invite($actor, $context, $responsibility, $member, $input['name'], $input['email'], (string) Str::uuid());
                }
            }
            AuditTrail::record(AuditAction::ResponsibilityCreated, $actor->id, $responsibility->id, $unit, $context);

            return $responsibility;
        }, 3);
    }

    public function resend(User $actor, AccessContext $context, int $unitId, int $id, int $position, string $requestKey): void
    {
        DB::transaction(function () use ($actor, $context, $unitId, $id, $position, $requestKey) {
            [$unit, $responsibility] = $this->locked($actor, $context, $unitId, $id);
            abort_unless($responsibility->approved_at === null && $responsibility->state() === 'pending', 409);
            $member = $responsibility->members()->where('position', $position)->whereNull('user_id')->firstOrFail();
            $invite = $member->invitation;
            abort_unless($invite && $invite->link->local_unit_id === $unit->id, 404);
            $this->invite($actor, $context, $responsibility, $member, $invite->name, $invite->link->recipient, $requestKey);
        }, 3);
    }

    public function approve(User $actor, AccessContext $context, int $unitId, int $id, string $reference, bool $unitOperations): void
    {
        DB::transaction(function () use ($actor, $context, $unitId, $id, $reference, $unitOperations) {
            [$unit, $responsibility] = $this->locked($actor, $context, $unitId, $id);
            if ($responsibility->approved_at !== null) {
                return;
            }
            abort_unless($responsibility->state() === 'pending', 409);
            $members = $responsibility->members()->with(['user' => fn ($user) => $user->sharedLock()])->get();
            if ($members->count() !== $responsibility->member_count || ! $members->every(fn (UnitResponsibilityMember $member) => $member->ready())) {
                throw ValidationException::withMessages(['reference' => 'Aguarde o aceite e a confirmação de e-mail de todos os integrantes.']);
            }
            $identities = $members->map(fn (UnitResponsibilityMember $member) => $this->identity($member->user));
            if ($identities->unique()->count() !== $members->count()) {
                throw ValidationException::withMessages(['reference' => 'Cada integrante precisa ser uma pessoa distinta.']);
            }
            $this->assertIndependentApproval($actor, $members);
            $period = [$responsibility->starts_at->toIso8601String(), $responsibility->ends_at?->toIso8601String()];
            $people = $members->pluck('user.person_id')->filter();
            if ($this->membersInArea($unitId, $responsibility->area, $responsibility->level_key)
                ->where(fn (Builder $identities) => $identities->whereIn('user_id', $members->pluck('user_id'))
                    ->orWhereHas('user', fn (Builder $user) => $user->whereIn('person_id', $people)))
                ->whereRaw("duty_period && tstzrange(?, ?, '[)')", $period)->exists()) {
                throw ValidationException::withMessages(['reference' => 'Um integrante já tem uma designação para esta área e nível no período informado.']);
            }
            DB::update("UPDATE unit_responsibility_members SET duty_period = tstzrange(?, ?, '[)') WHERE unit_responsibility_id = ?", [...$period, $id]);
            $responsibility->update(['approved_by' => $actor->id, 'approved_at' => now(), 'decision_reference' => $reference]);

            $role = $responsibility->area->operationalRole();
            foreach ($members as $member) {
                $this->grant($actor, $context, $responsibility, $member, 'unit_team');
                if ($responsibility->area->usesClassrooms()) {
                    foreach ($responsibility->classrooms as $classroom) {
                        $this->grant($actor, $context, $responsibility, $member, $role, $classroom->id);
                    }
                } elseif ($unitOperations && $role !== null) {
                    $this->grant($actor, $context, $responsibility, $member, $role);
                }
            }
            AuditTrail::record(AuditAction::ResponsibilityApproved, $actor->id, $id, $unit, $context);
        }, 3);
    }

    public function setClassrooms(User $actor, AccessContext $context, int $unitId, int $id, array $classroomIds): void
    {
        DB::transaction(function () use ($actor, $context, $unitId, $id, $classroomIds) {
            [$unit, $responsibility] = $this->locked($actor, $context, $unitId, $id);
            abort_unless($responsibility->area->usesClassrooms() && ! in_array($responsibility->state(), ['ended', 'interrupted'], true), 409);
            $classroomIds = $this->classroomIds($unit, $responsibility->area, $responsibility->level_id, $classroomIds);
            $changes = $responsibility->setClassrooms($classroomIds);
            if ($changes['attached'] === [] && $changes['detached'] === []) {
                return;
            }
            if ($responsibility->approved_at) {
                $members = $responsibility->members()->with('user')->get();
                $this->assertIndependentApproval($actor, $members);
                foreach ($members as $member) {
                    $this->revoke($actor, $context, $member->assignments()->whereIn('classroom_id', $changes['detached']));
                    foreach ($changes['attached'] as $classroomId) {
                        $this->grant($actor, $context, $responsibility, $member, $responsibility->area->operationalRole(), (int) $classroomId, now());
                    }
                }
            }
            AuditTrail::record(AuditAction::ResponsibilityClassroomsAssigned, $actor->id, $id, $unit, $context);
        }, 3);
    }

    public function end(User $actor, AccessContext $context, int $unitId, int $id, string $reason): void
    {
        DB::transaction(function () use ($actor, $context, $unitId, $id, $reason) {
            [$unit, $responsibility] = $this->locked($actor, $context, $unitId, $id);
            if ($responsibility->state() === 'ended') {
                return;
            }
            $endedAt = now();
            $members = $responsibility->members()->pluck('unit_responsibility_members.id');
            $responsibility->update(['ended_by' => $actor->id, 'ended_at' => $endedAt, 'end_reason' => $reason]);
            DB::update("UPDATE unit_responsibility_members SET duty_period = tstzrange(lower(duty_period),
                greatest(lower(duty_period), ?::timestamptz), '[)')
                WHERE unit_responsibility_id = ? AND duty_period IS NOT NULL", [$endedAt->toIso8601String(), $id]);
            $this->revoke($actor, $context, AccessAssignment::whereIn('unit_responsibility_member_id', $members));
            $links = StaffInvitation::whereIn('unit_responsibility_member_id', $members)->select('account_link_id');
            AccountLink::whereIn('id', $links)->whereNull('revoked_at')->whereNull('consumed_at')->update(['revoked_at' => $endedAt]);
            $this->mailbox->discardUnavailable();
            AuditTrail::record(AuditAction::ResponsibilityEnded, $actor->id, $id, $unit, $context);
        }, 3);
    }

    private function level(LocalUnit $unit, ResponsibilityArea $area, ?int $levelId): ?Level
    {
        if ($area === ResponsibilityArea::Teachers && $levelId !== null) {
            $level = Level::forRegion($unit->region_id)->forUnit($unit->id)->find($levelId);
            if ($level) {
                return $level;
            }
        } elseif ($area !== ResponsibilityArea::Teachers && $levelId === null) {
            return null;
        }

        throw ValidationException::withMessages(['level_id' => 'Selecione um nível disponível para este núcleo somente para a equipe de professores.']);
    }

    private function previous(LocalUnit $unit, ResponsibilityArea $area, ?int $level, ?int $id): ?UnitResponsibility
    {
        if ($id === null) {
            return null;
        }
        $previous = UnitResponsibility::where('local_unit_id', $unit->id)->where('area', $area->value)->where('level_id', $level)->findOrFail($id);
        abort_unless($previous->state() === 'ended', 409);

        return $previous;
    }

    private function classroomIds(LocalUnit $unit, ResponsibilityArea $area, ?int $level, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $ids = array_map('intval', $ids);
        if (! $area->usesClassrooms() || $unit->classrooms()->whereKey($ids)
            ->when($level, fn (Builder $query, int $levelId) => $query->where('level_id', $levelId))->count() !== count($ids)) {
            throw ValidationException::withMessages(['classrooms' => 'Escolha turmas do núcleo e, para professores, do nível selecionado.']);
        }

        return $ids;
    }

    private function memberInputs(LocalUnit $unit, User $actor, array $inputs, ?UnitResponsibility $previous): array
    {
        $known = $this->access->knownAccounts($unit, $actor, $previous);
        $members = [];
        $emails = [];
        $identities = [];
        foreach ($inputs as $position => $input) {
            $account = isset($input['user_id']) ? (clone $known)->find($input['user_id']) : null;
            if (isset($input['user_id']) && ! $account) {
                throw ValidationException::withMessages(["members.$position.user_id" => 'Escolha um colaborador disponível para a designação.']);
            }
            $email = AccountInput::email($account?->email ?? $input['email'] ?? null);
            $identified = $account ?? User::where('email', $email)->first(['id', 'email', 'person_id']);
            $identity = $identified ? $this->identity($identified) : null;
            if ($email === AccountInput::email($actor->email) || $identity === $this->identity($actor)) {
                throw ValidationException::withMessages(["members.$position.user_id" => 'A designação precisa ser registrada por outra pessoa.']);
            }
            if (in_array($email, $emails, true) || ($identity !== null && in_array($identity, $identities, true))) {
                throw ValidationException::withMessages(["members.$position.user_id" => 'Cada integrante precisa ter uma identidade e um e-mail próprios.']);
            }
            $emails[] = $email;
            $identities[] = $identity;
            $members[] = ['account' => $account, 'identified' => $identified, 'email' => $email, 'name' => $input['name'] ?? null];
        }

        return $members;
    }

    private function membersInArea(int $unitId, ResponsibilityArea $area, int $levelKey): Builder
    {
        return UnitResponsibilityMember::where('local_unit_id', $unitId)->where('area', $area->value)->where('level_key', $levelKey);
    }

    private function assertMembersAvailable(int $unitId, ResponsibilityArea $area, int $levelKey, Carbon $starts, ?Carbon $ends, array $members): void
    {
        $period = [$starts->toIso8601String(), $ends?->toIso8601String()];
        $overlaps = $this->membersInArea($unitId, $area, $levelKey)
            ->where(fn (Builder $query) => $query
                ->whereRaw("duty_period && tstzrange(?, ?, '[)')", $period)
                ->orWhereHas('responsibility', fn (Builder $pending) => $pending->open()->whereNull('approved_at')
                    ->whereRaw("tstzrange(starts_at, ends_at, '[)') && tstzrange(?, ?, '[)')", $period)));

        foreach ($members as $position => $input) {
            if ((clone $overlaps)->forIdentity($input['identified'], $input['email'])->exists()) {
                $field = $input['account'] ? 'user_id' : 'email';
                throw ValidationException::withMessages([
                    "members.$position.$field" => 'Este integrante já tem uma designação de '.$area->label().' neste núcleo para o período informado.',
                ]);
            }
        }
    }

    private function identity(User $user): string
    {
        return $user->person_id ? 'person:'.$user->person_id : 'account:'.$user->id;
    }

    private function assertIndependentApproval(User $actor, iterable $members): void
    {
        foreach ($members as $member) {
            abort_if($this->identity($member->user) === $this->identity($actor), 403);
        }
    }

    private function locked(User $actor, AccessContext $context, int $unitId, int $id): array
    {
        $this->assignments->serializeChanges();
        [$unit, $areas] = $this->access->managedUnit($actor, $context, $unitId);
        $responsibility = UnitResponsibility::where('local_unit_id', $unitId)->lockForUpdate()->findOrFail($id);
        abort_unless(in_array($responsibility->area, $areas, true), 403);

        return [$unit, $responsibility];
    }

    private function invite(User $actor, AccessContext $context, UnitResponsibility $responsibility, UnitResponsibilityMember $member, string $name, string $email, string $requestKey): void
    {
        $this->invitations->send($actor, $context, [
            'role' => 'unit_team', 'local_unit_id' => $responsibility->local_unit_id,
            'name' => $name, 'email' => $email, 'request_key' => $requestKey,
            'starts_at' => $responsibility->starts_at->toIso8601String(), 'ends_at' => $responsibility->ends_at?->toIso8601String(),
        ], $member);
    }

    private function grant(User $actor, AccessContext $context, UnitResponsibility $responsibility, UnitResponsibilityMember $member, string $role, ?int $classroomId = null, ?Carbon $effectiveAt = null): void
    {
        $placement = ['role' => $role, 'classroom_id' => $classroomId, 'local_unit_id' => $responsibility->local_unit_id,
            'region_id' => $responsibility->region_id, 'scope' => $classroomId === null ? 'unit' : 'classroom'];
        $startsAt = $effectiveAt && $effectiveAt > $responsibility->starts_at ? $effectiveAt : $responsibility->starts_at;
        $grant = $member->assignments()->where($placement)->where('status', 'pending')->first();
        if ($role !== 'unit_team' && AccessAssignment::where($placement)->where('user_id', $member->user_id)
            ->whereNull('unit_responsibility_member_id')->where('status', 'active')->whereNull('revoked_at')
            ->where('starts_at', '<=', max($startsAt, now()))->where('approved_at', '<=', now())
            ->where(fn (Builder $period) => $period->whereNull('ends_at')
                ->when($responsibility->ends_at, fn (Builder $bounded) => $bounded->orWhere('ends_at', '>=', $responsibility->ends_at)))
            ->exists()) {
            return;
        }
        $grant ??= $member->assignments()->make($placement + [
            'user_id' => $member->user_id, 'starts_at' => $startsAt, 'ends_at' => $responsibility->ends_at,
            'requested_by' => $responsibility->requested_by, 'reason' => 'Atribuição vinculada à designação do núcleo.',
        ]);
        $grant->fill(['status' => 'active', 'approved_by' => $actor->id, 'approved_at' => now(),
            'decision_reference' => $responsibility->decision_reference])->save();
        AuditTrail::record(AuditAction::AssignmentApproved, $actor->id, $grant->id, $grant, $context);
    }

    private function revoke(User $actor, AccessContext $context, Builder|HasMany $assignments): void
    {
        foreach ($assignments->where('status', '<>', 'revoked')->lockForUpdate()->get() as $grant) {
            $grant->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->id]);
            AuditTrail::record(AuditAction::AssignmentRevoked, $actor->id, $grant->id, $grant, $context);
        }
    }
}
