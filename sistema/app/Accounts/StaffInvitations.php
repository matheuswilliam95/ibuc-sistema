<?php

namespace App\Accounts;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\AssignmentManager;
use App\Access\RoleCatalog;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\Classroom;
use App\Models\LocalUnit;
use App\Models\StaffInvitation;
use App\Models\UnitResponsibilityMember;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class StaffInvitations
{
    public function __construct(private readonly AccessControl $access, private readonly AssignmentManager $assignments,
        private readonly AccountLinks $links, private readonly LocalAccountMailbox $mailbox) {}

    public function source(User $actor, AccessContext $context): AccessAssignment
    {
        $source = $this->access->resolve($actor, $context);
        abort_unless($actor->demo_code === null && $actor->hasAccessEmail() && $source instanceof AccessAssignment
            && in_array('staff-invitations.manage', RoleCatalog::permissions($source->role), true), 403);

        return $source;
    }

    public function inScope(User $actor, AccessContext $context): Builder
    {
        $source = $this->source($actor, $context);

        return StaffInvitation::whereIn('role', RoleCatalog::delegates($source->role))->whereNull('unit_responsibility_member_id')
            ->whereHas('link', fn (Builder $link) => $link->whereIn('local_unit_id',
                $this->access->query($actor, $context, LocalUnit::class)->select('id')));
    }

    public function send(User $actor, AccessContext $context, array $fields, ?UnitResponsibilityMember $member = null): StaffInvitation
    {
        return DB::transaction(function () use ($actor, $context, $fields, $member) {
            $this->assignments->serializeChanges();
            $source = $this->source($actor, $context);
            $unit = $this->access->query($actor, $context, LocalUnit::class)->findOrFail($fields['local_unit_id']);
            abort_if($actor->email === $fields['email'], 403);
            $placement = $this->placement($source, $unit, $fields['role'], $fields['classroom_id'] ?? null, $member);
            $timezone = $unit->region->timezone;
            $starts = Carbon::parse($fields['starts_at'], $timezone);
            $ends = isset($fields['ends_at']) ? Carbon::parse($fields['ends_at'], $timezone) : null;
            if ($ends && ($ends <= $starts || $ends <= now())) {
                throw ValidationException::withMessages(['ends_at' => 'O término deve estar no futuro e ser posterior ao início.']);
            }
            $replacement = isset($fields['replaces_assignment_id']) ? (int) $fields['replaces_assignment_id'] : null;
            $payload = [$source->id, $fields['name'], $fields['email'], $placement,
                $starts->toIso8601String(), $ends?->toIso8601String(), $replacement];
            if ($member) {
                $payload[] = $member->id;
            }
            $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            if ($existing = StaffInvitation::where('request_key', $fields['request_key'])->first()) {
                abort_unless(hash_equals($existing->request_fingerprint, $fingerprint), 409);

                return $existing;
            }
            $this->checkSubstitution($placement, $replacement, $ends);
            $previous = StaffInvitation::where('unit_responsibility_member_id', $member?->id);
            if (! $member) {
                $previous->where('role', $fields['role'])->where('classroom_id', $placement['classroom_id'])
                    ->where('replaces_assignment_id', $replacement);
            }
            AccountLink::available()->where('purpose', LinkPurpose::StaffInvitation)->where('local_unit_id', $unit->id)
                ->where('recipient', $fields['email'])->whereIn('id', $previous->select('account_link_id'))
                ->update(['revoked_at' => now()]);
            $link = $this->links->issue(LinkPurpose::StaffInvitation, $fields['email'], ['local_unit_id' => $unit->id, 'issued_by' => $actor->id]);

            $invite = StaffInvitation::create(['account_link_id' => $link->id, 'issuer_assignment_id' => $source->id, 'classroom_id' => $placement['classroom_id'],
                'name' => $fields['name'], 'role' => $fields['role'], 'starts_at' => $starts, 'ends_at' => $ends,
                'replaces_assignment_id' => $replacement, 'request_key' => $fields['request_key'], 'request_fingerprint' => $fingerprint,
                'unit_responsibility_member_id' => $member?->id]);
            AuditTrail::record(AuditAction::StaffInvited, $actor->id, $invite->id, $invite->classroom ?? $unit, $context);

            return $invite;
        }, 3);
    }

    public function accept(?User $signedIn, #[\SensitiveParameter] string $token, string $unitCode, #[\SensitiveParameter] ?string $password): void
    {
        DB::transaction(function () use ($signedIn, $token, $unitCode, $password) {
            $this->assignments->serializeChanges();
            $link = $this->links->find(LinkPurpose::StaffInvitation, $token)->lockForUpdate()->first();
            $invite = $link ? StaffInvitation::where('account_link_id', $link->id)->first() : null;
            if (! $invite || $invite->assignment_id || ($invite->ends_at && $invite->ends_at <= now())
                || $link->localUnit->code !== strtoupper($unitCode)) {
                throw $this->unavailable();
            }
            $issuer = User::findOrFail($link->issued_by);
            try {
                $source = $this->source($issuer, new AccessContext($issuer->id, 'assignment', $invite->issuer_assignment_id));
                $member = $invite->responsibilityMember;
                $placement = $this->placement($source, $link->localUnit, $invite->role, $invite->classroom_id, $member);
            } catch (HttpException $exception) {
                if (! in_array($exception->getStatusCode(), [403, 404], true)) {
                    throw $exception;
                }
                throw $this->unavailable();
            }
            $account = User::where('email', $link->recipient)->lockForUpdate()->first();
            if ($account) {
                if (! $signedIn || $signedIn->id !== $account->id || $signedIn->auth_version !== $account->auth_version
                    || $account->demo_code !== null || ! $account->is_active || ! $account->hasAccessEmail()) {
                    throw $this->unavailable();
                }
            } else {
                if ($signedIn || $password === null) {
                    throw $this->unavailable();
                }
                $account = User::firstOrCreate(['email' => $link->recipient], fn () => ['name' => $invite->name, 'password' => $password]);
                if (! $account->wasRecentlyCreated) {
                    throw $this->unavailable();
                }
                $account->forceFill(['is_active' => true])->save();
                $this->links->issue(LinkPurpose::Verification, $account->email, ['user_id' => $account->id]);
            }
            abort_if($account->id === $link->issued_by, 403);
            if ($member) {
                $colleagues = $member->responsibility->members()->where('unit_responsibility_members.id', '<>', $member->id);
                if ($colleagues->whereHas('user', fn (Builder $user) => $user->where(fn (Builder $identity) => $identity
                    ->whereKey($account->id)->when($account->person_id, fn (Builder $same) => $same->orWhere('person_id', $account->person_id))))->exists()) {
                    throw $this->unavailable();
                }
                $member->update(['user_id' => $account->id]);
            }
            $assignment = AccessAssignment::create($placement + [
                'user_id' => $account->id, 'requested_by' => $link->issued_by, 'starts_at' => $invite->starts_at, 'ends_at' => $invite->ends_at,
                'is_substitute' => $invite->replaces_assignment_id !== null, 'status' => 'pending', 'reason' => 'Convite nominal de colaborador.',
                'unit_responsibility_member_id' => $member?->id,
            ]);
            $invite->update(['assignment_id' => $assignment->id]);
            $this->links->consume($link);
            AuditTrail::record(AuditAction::StaffInvitationAccepted, $account->id, $invite->id, $assignment);
        }, 3);
    }

    public function cancel(User $actor, AccessContext $context, int $id): void
    {
        DB::transaction(function () use ($actor, $context, $id) {
            $this->assignments->serializeChanges();
            $invite = $this->inScope($actor, $context)->findOrFail($id);
            abort_if($invite->assignment_id !== null, 409);
            if (! $invite->link->revoked_at) {
                $invite->link->update(['revoked_at' => now()]);
                $this->mailbox->discardUnavailable();
                AuditTrail::record(AuditAction::StaffInvitationCancelled, $actor->id, $invite->id, $invite->classroom ?? $invite->link->localUnit, $context);
            }
        }, 3);
    }

    public function assertApprovable(User $actor, AccessAssignment $target, StaffInvitation $invite): void
    {
        $account = User::whereKey($target->user_id)->sharedLock()->firstOrFail();
        $placement = $target->only(['role', 'scope', 'region_id', 'local_unit_id', 'classroom_id']);
        abort_unless($actor->demo_code === null && $actor->hasAccessEmail() && $account->is_active && $account->demo_code === null, 403);
        if (! $account->hasAccessEmail() || (! $account->isPilotProvisioned() && $account->email !== $invite->link->recipient) || $invite->link->consumed_at === null) {
            throw ValidationException::withMessages(['reference' => 'O colaborador precisa aceitar o convite e confirmar o e-mail.']);
        }
        if ($target->ends_at && $target->ends_at <= now()) {
            throw ValidationException::withMessages(['reference' => 'A vigência proposta já terminou. Envie um novo convite.']);
        }
        $this->checkSubstitution($placement, $invite->replaces_assignment_id, $target->ends_at, $target->user_id);
        $overlap = AccessAssignment::where('user_id', $target->user_id)->whereKeyNot($target->id)->where($placement)
            ->where('status', 'active')->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $target->starts_at))
            ->when($target->ends_at, fn (Builder $q) => $q->where('starts_at', '<', $target->ends_at))->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['reference' => 'Já existe uma atribuição para este colaborador, função e local durante o período.']);
        }
    }

    private function placement(AccessAssignment $source, LocalUnit $unit, string $role, ?int $classroomId, ?UnitResponsibilityMember $member = null): array
    {
        abort_unless($unit->region_id === $source->region_id && ($source->scope === 'region' || $source->local_unit_id === $unit->id), 403);
        if ($member) {
            $responsibility = $member->responsibility;
            abort_unless($role === 'unit_team' && $responsibility->local_unit_id === $unit->id && $member->user_id === null
                && $responsibility->approved_at === null && $responsibility->ended_at === null
                && ($responsibility->ends_at === null || $responsibility->ends_at > now())
                && $responsibility->area->canManage($source), 403);
        } else {
            abort_unless(in_array($role, RoleCatalog::delegates($source->role), true), 403);
        }
        $scope = RoleCatalog::scopes($role);
        if ($scope === 'classroom' && ! $classroomId) {
            throw ValidationException::withMessages(['classroom_id' => 'Escolha a turma para esta função.']);
        }
        if ($scope === 'unit' && $classroomId) {
            throw ValidationException::withMessages(['classroom_id' => 'A função selecionada tem atuação no núcleo. Deixe a turma vazia.']);
        }
        if ($classroomId) {
            Classroom::where('local_unit_id', $unit->id)->findOrFail($classroomId);
        }

        return ['role' => $role, 'scope' => $scope, 'region_id' => $unit->region_id, 'local_unit_id' => $unit->id, 'classroom_id' => $classroomId];
    }

    private function checkSubstitution(array $placement, ?int $id, ?CarbonInterface $end, ?int $applicantId = null): void
    {
        if ($id === null) {
            return;
        }
        $holder = AccessAssignment::inEffect()->where($placement)->where('is_substitute', false)
            ->whereRelation('user', 'is_active', true)->find($id);
        if (! $holder || $holder->user_id === $applicantId || ! $end || ($holder->ends_at && $holder->ends_at < $end)) {
            $message = 'A substituição exige titular vigente da mesma função e local, além de término dentro do período do titular.';
            throw ValidationException::withMessages([$applicantId ? 'reference' : 'replaces_assignment_id' => $message]);
        }
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['link_token' => AccountLinks::UNAVAILABLE]);
    }
}
