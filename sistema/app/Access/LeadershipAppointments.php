<?php

namespace App\Access;

use App\Accounts\AccountLinks;
use App\Accounts\LinkPurpose;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class LeadershipAppointments
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AssignmentManager $assignments,
        private readonly AccountLinks $links,
    ) {}

    public function canManage(User $actor, AccessContext $context): bool
    {
        $source = $this->access->resolve($actor, $context);

        return config('accounts.demo_enabled') && $actor->demo_code === null && $actor->hasVerifiedEmail()
            && $actor->mfa_confirmed_at !== null
            && $source instanceof AccessAssignment && $source->role === 'global_admin' && ! $source->pilot_grant;
    }

    public function canRegisterInitialApprover(User $actor): bool
    {
        return $this->soleApproverIs($actor->id)
            && ! AccessAssignment::where('initial_approver', true)
                ->where(fn (Builder $assignment) => $assignment->where('status', 'pending')->orWhereNotNull('approved_at'))->exists();
    }

    public function request(User $actor, AccessContext $context, ?Region $region, array $fields): AccessAssignment
    {
        return DB::transaction(function () use ($actor, $context, $region, $fields) {
            $this->assignments->serializeChanges();
            abort_unless($this->canManage($actor, $context), 403);
            $initial = $region === null;
            $previous = AccessAssignment::where('request_key', $fields['request_key'])->first();
            if ($initial && ! $previous && ! $this->canRegisterInitialApprover($actor)) {
                throw ValidationException::withMessages(['email' => 'Já existe uma segunda conta ou uma solicitação em andamento.']);
            }

            $timezone = $region?->timezone ?? 'America/Sao_Paulo';
            $starts = Carbon::parse($fields['starts_at'], $timezone);
            $ends = isset($fields['ends_at']) ? Carbon::parse($fields['ends_at'], $timezone) : null;
            if ($ends && ($ends <= $starts || $ends <= now())) {
                throw ValidationException::withMessages(['ends_at' => 'Informe um término futuro e posterior ao início.']);
            }

            $account = User::where('email', $fields['email'])->lockForUpdate()->first();
            if (! $account) {
                $account = new User(['email' => $fields['email'], 'name' => $fields['name'], 'password' => Str::random(64)]);
                $account->forceFill(['is_active' => true])->save();
            }
            abort_if($this->samePerson($actor, $account), 403);
            if (! $account->is_active || $account->demo_code !== null) {
                throw ValidationException::withMessages(['email' => 'Informe a conta nominal ativa do destinatário.']);
            }
            if (! $account->wasRecentlyCreated && ! $account->hasVerifiedEmail() && ! $previous
                && ! $this->canRestartEnrollment($account)) {
                throw ValidationException::withMessages(['email' => 'A conta existente precisa concluir sua confirmação de e-mail.']);
            }
            $role = $initial ? 'global_admin' : 'regional_director';
            if (! $previous && AccessAssignment::where('user_id', $account->id)->where('role', $role)->where('region_id', $region?->id)
                ->whereIn('status', ['pending', 'active'])->where(fn (Builder $assignment) => $assignment->whereNull('ends_at')
                ->orWhere('ends_at', '>', $starts))->when($ends, fn (Builder $assignment) => $assignment->where('starts_at', '<', $ends))->exists()) {
                throw ValidationException::withMessages(['email' => 'Já existe uma atribuição ou solicitação para esta conta no período.']);
            }

            $appointment = $this->assignments->request($actor, $context, [
                'user_id' => $account->id,
                'role' => $role,
                'region_id' => $region?->id,
                'starts_at' => $starts->toIso8601String(),
                'ends_at' => $ends?->toIso8601String(),
                'is_substitute' => false,
                'reason' => $fields['reason'],
                'request_key' => $fields['request_key'],
            ]);
            if ($previous) {
                abort_unless($appointment->initial_approver === $initial, 409);

                return $appointment;
            }
            $appointment->update([
                'initial_approver' => $initial,
                'leadership_link_id' => $this->invite($account, $actor->id)->id,
            ]);

            return $appointment;
        }, 3);
    }

    public function accept(?User $signedIn, #[\SensitiveParameter] string $token, string $email, #[\SensitiveParameter] ?string $password): void
    {
        DB::transaction(function () use ($signedIn, $token, $email, $password) {
            $this->assignments->serializeChanges();
            $link = $this->links->find(LinkPurpose::LeadershipInvitation, $token)->where('recipient', $email)->first();
            $appointment = $link ? AccessAssignment::where('leadership_link_id', $link->id)->where('status', 'pending')->lockForUpdate()->first() : null;
            if (! $appointment || ($appointment->ends_at && $appointment->ends_at <= now())
                || $link->user_id !== $appointment->user_id || $link->issued_by !== $appointment->requested_by
                || ! $this->globalApprovers()->where('user_id', $appointment->requested_by)->exists()) {
                throw $this->invalidInvitation();
            }
            $account = User::whereKey($appointment->user_id)->lockForUpdate()->firstOrFail();
            $link = $this->links->find(LinkPurpose::LeadershipInvitation, $token)->whereKey($link->id)->lockForUpdate()->first();
            if (! $link || ! $account->is_active || $account->demo_code !== null || $account->email !== $email) {
                throw $this->invalidInvitation();
            }
            if ($account->hasVerifiedEmail()) {
                if (! $signedIn || $account->id !== $signedIn->id || $account->auth_version !== $signedIn->auth_version) {
                    throw $this->invalidInvitation();
                }
            } else {
                if ($signedIn || $password === null) {
                    throw $this->invalidInvitation();
                }
                $account->forceFill(['password' => $password, 'email_verified_at' => now(), 'auth_version' => $account->auth_version + 1])->save();
            }
            $this->links->consume($link);
            AuditTrail::record(AuditAction::LeadershipInvitationAccepted, $account->id, $appointment->id, $appointment);
        }, 3);
    }

    public function renew(User $actor, AccessContext $context, int $id): AccessAssignment
    {
        return DB::transaction(function () use ($actor, $context, $id) {
            $this->assignments->serializeChanges();
            abort_unless($this->canManage($actor, $context), 403);
            $appointment = $this->assignments->manageable($actor, $context)->where('status', 'pending')->lockForUpdate()->findOrFail($id);
            abort_unless($appointment->requested_by === $actor->id && $appointment->leadership_link_id !== null, 403);
            $this->assertPendingPeriod($appointment);
            $account = User::whereKey($appointment->user_id)->lockForUpdate()->firstOrFail();
            $link = AccountLink::whereKey($appointment->leadership_link_id)->lockForUpdate()->firstOrFail();
            abort_if(! $account->is_active || $account->email !== $link->recipient
                || $link->consumed_at !== null, 409);
            $link->update(['revoked_at' => now()]);
            $appointment->update(['leadership_link_id' => $this->invite($account, $actor->id)->id]);

            return $appointment;
        }, 3);
    }

    public function approveRegional(User $actor, AccessContext $context, int $id, string $reference): AccessAssignment
    {
        return DB::transaction(function () use ($actor, $context, $id, $reference) {
            $this->assignments->serializeChanges();
            abort_unless($this->canManage($actor, $context), 403);
            $appointment = $this->assignments->manageable($actor, $context)->where('role', 'regional_director')->lockForUpdate()->findOrFail($id);
            abort_unless($appointment->status === 'pending' && ! in_array($actor->id, [$appointment->requested_by, $appointment->user_id], true), 403);
            $account = $this->confirmedCandidate($appointment);
            $requester = User::findOrFail($appointment->requested_by);
            abort_if($this->samePerson($actor, $account) || $this->samePerson($actor, $requester), 403);
            abort_unless($this->globalApprovers()->where('user_id', $requester->id)->exists(), 403);

            return $this->assignments->approve($actor, $context, $id, $reference);
        }, 3);
    }

    public function authorizeInitialApprover(int $id, string $email, string $reference): void
    {
        abort_unless(app()->runningInConsole(), 403);
        Validator::make(['reference' => $reference], ['reference' => ['required', 'string', 'min:5', 'max:250']])->validate();
        DB::transaction(function () use ($id, $email, $reference) {
            $this->assignments->serializeChanges();
            $appointment = AccessAssignment::where('initial_approver', true)->where('role', 'global_admin')
                ->where('status', 'pending')->lockForUpdate()->findOrFail($id);
            abort_unless($this->soleApproverIs($appointment->requested_by), 409);
            $account = $this->confirmedCandidate($appointment);
            $requester = User::findOrFail($appointment->requested_by);
            abort_unless($account->email === $email && ! $this->samePerson($requester, $account), 403);
            // The first administrator is the application recorder of the independently authorized decision.
            $appointment->update(['status' => 'active', 'approved_by' => $requester->id, 'approved_at' => now(), 'decision_reference' => $reference]);
            AuditTrail::record(AuditAction::InitialApproverAuthorized, null, $appointment->id, $appointment);
        }, 3);
    }

    private function globalApprovers(): Builder
    {
        return AccessAssignment::inEffect()->where('role', 'global_admin')->where('pilot_grant', false)->whereHas('user', fn (Builder $user) => $user
            ->where('is_active', true)->whereNull('demo_code')->whereNotNull('email_verified_at')->whereNotNull('mfa_confirmed_at'));
    }

    private function soleApproverIs(int $id): bool
    {
        return $this->globalApprovers()->distinct()->limit(2)->pluck('user_id')->all() === [$id];
    }

    private function invite(User $account, int $issuer): AccountLink
    {
        return $this->links->issue(LinkPurpose::LeadershipInvitation, $account->email, ['user_id' => $account->id, 'issued_by' => $issuer]);
    }

    private function canRestartEnrollment(User $account): bool
    {
        return AccountLink::where('purpose', LinkPurpose::LeadershipInvitation)->where('user_id', $account->id)->whereNull('consumed_at')->exists()
            && ! AccessAssignment::where('user_id', $account->id)->where('status', 'pending')->whereNotNull('leadership_link_id')->exists();
    }

    private function confirmedCandidate(AccessAssignment $appointment): User
    {
        $this->assertPendingPeriod($appointment);
        $account = User::whereKey($appointment->user_id)->sharedLock()->firstOrFail();
        $link = $appointment->leadershipLink;
        if (! $account->is_active || $account->demo_code !== null || ! $account->hasVerifiedEmail()
            || ($link && ($link->consumed_at === null || $link->user_id !== $account->id
                || (! $account->isPilotProvisioned() && $link->recipient !== $account->email)))) {
            throw ValidationException::withMessages(['reference' => 'A conta indicada precisa estar ativa, confirmar o e-mail e aceitar o convite.']);
        }
        if ($appointment->role === 'global_admin' && $account->mfa_confirmed_at === null) {
            throw ValidationException::withMessages(['reference' => 'A conta indicada para Administração global precisa configurar o autenticador.']);
        }

        return $account;
    }

    private function assertPendingPeriod(AccessAssignment $appointment): void
    {
        if ($appointment->ends_at && $appointment->ends_at <= now()) {
            throw ValidationException::withMessages(['reference' => 'A vigência solicitada já terminou. Registre uma nova nomeação.']);
        }
    }

    private function samePerson(User $first, User $second): bool
    {
        return $first->id === $second->id || ($first->person_id !== null && $first->person_id === $second->person_id);
    }

    private function invalidInvitation(): ValidationException
    {
        return ValidationException::withMessages(['link_token' => AccountLinks::UNAVAILABLE]);
    }
}
