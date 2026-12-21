<?php

namespace App\Accounts;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\LocalUnit;
use App\Models\RegistrationRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;

final class AccountLinks
{
    public const UNAVAILABLE = 'Este código está indisponível. Solicite uma nova mensagem.';

    public function __construct(
        private readonly AccessControl $access,
        private readonly LocalAccountMailbox $mailbox,
    ) {}

    public function unitsFor(User $actor, AccessContext $context): Builder
    {
        abort_unless($actor->demo_code === null && $actor->hasAccessEmail()
            && $this->access->permits($actor, $context, 'invitations.manage'), 403);

        return $this->access->query($actor, $context, LocalUnit::class);
    }

    public function invite(User $actor, AccessContext $context, int $unitId, string $email): void
    {
        DB::transaction(function () use ($actor, $context, $unitId, $email) {
            $unit = $this->unitsFor($actor, $context)->lockForUpdate()->findOrFail($unitId);
            AccountLink::available()->where('purpose', LinkPurpose::Invitation)
                ->where('local_unit_id', $unit->id)->where('recipient', $email)
                ->update(['revoked_at' => now()]);
            $invite = $this->issue(LinkPurpose::Invitation, $email, [
                'local_unit_id' => $unit->id,
                'issued_by' => $actor->id,
            ]);
            AuditTrail::record(AuditAction::FamilyInvited, $actor->id, $invite->id, $unit, $context);
        }, 3);
    }

    public function accept(#[\SensitiveParameter] string $token, string $unitCode, string $name, #[\SensitiveParameter] string $password): void
    {
        DB::transaction(function () use ($token, $unitCode, $name, $password) {
            $invite = $this->find(LinkPurpose::Invitation, $token)->lockForUpdate()->first();
            if (! $invite || $invite->expires_at <= now()) {
                throw $this->unavailable();
            }
            if ($invite->localUnit->code !== strtoupper($unitCode)) {
                throw ValidationException::withMessages(['unit_code' => 'Confira o código do núcleo informado no convite.']);
            }

            $user = User::firstOrCreate(['email' => $invite->recipient], fn () => ['name' => $name, 'password' => Hash::make($password)]);
            if ($user->wasRecentlyCreated) {
                $user->forceFill(['is_active' => true])->save();
                RegistrationRequest::create(['user_id' => $user->id, 'invitation_id' => $invite->id]);
                $this->issue(LinkPurpose::Verification, $user->email, ['user_id' => $user->id]);
            }
            $this->consume($invite);
            AuditTrail::record(AuditAction::FamilyInvitationAccepted, $user->id, $invite->id, $invite->localUnit);
        }, 3);
    }

    public function resendVerification(User $user): void
    {
        DB::transaction(function () use ($user) {
            $account = User::whereKey($user->id)->lockForUpdate()->first();
            if ($account && $account->is_active && (! $account->hasVerifiedEmail() || $account->pending_email !== null)
                && $account->auth_version === $user->auth_version) {
                $this->replace(LinkPurpose::Verification, $account, $account->pending_email);
            }
        }, 3);
    }

    public function requestReset(string $email): void
    {
        (new Timebox)->call(function () use ($email) {
            DB::transaction(function () use ($email) {
                $user = User::where('email', $email)->whereNull('demo_code')->where('is_active', true)
                    ->whereNotNull('email_verified_at')->lockForUpdate()->first();
                if ($user) {
                    $this->replace(LinkPurpose::PasswordReset, $user);
                }
            }, 3);
        }, 300_000);
    }

    public function verify(#[\SensitiveParameter] string $token): void
    {
        try {
            $this->useForAccount(LinkPurpose::Verification, $token, function (User $user) {
                if ($user->pending_email !== null && $user->isPilotProvisioned()) {
                    if (User::where('email', $user->pending_email)->whereKeyNot($user->id)->exists()) {
                        throw $this->unavailable();
                    }
                    $user->forceFill([
                        'email' => $user->pending_email, 'pending_email' => null,
                        'email_verified_at' => now(), 'auth_version' => $user->auth_version + 1,
                        'remember_token' => null,
                    ])->save();
                    AccountLink::available()->where('user_id', $user->id)->where('purpose', LinkPurpose::PasswordReset)
                        ->update(['revoked_at' => now()]);
                } elseif (! $user->hasVerifiedEmail()) {
                    $user->markEmailAsVerified();
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->unavailable();
        }
    }

    public function prepareEmailChange(User $account): void
    {
        abort_unless($account->isPilotProvisioned() && $account->pending_email !== null, 403);
        $this->replace(LinkPurpose::Verification, $account, $account->pending_email);
    }

    public function reset(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): void
    {
        $this->useForAccount(LinkPurpose::PasswordReset, $token, function (User $user) use ($password) {
            if (! $user->hasVerifiedEmail()) {
                throw $this->unavailable();
            }
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => null,
                'auth_version' => $user->auth_version + 1,
            ])->save();
        });
    }

    public function issue(LinkPurpose $purpose, string $recipient, array $references): AccountLink
    {
        $demo = str_ends_with($recipient, '@example.invalid');
        abort_unless($demo || $this->supportsAssistedDelivery($purpose), 404);
        $token = bin2hex(random_bytes(32));
        $link = AccountLink::create($references + [
            'purpose' => $purpose,
            'recipient' => $recipient,
            'digest' => hash('sha256', $token),
            'expires_at' => now()->addMinutes($purpose->minutes()),
        ]);
        if ($demo) {
            $this->mailbox->deliver($link, $token);
            $this->mailbox->discardUnavailable();
        }

        return $link;
    }

    public function issueAssistedCode(LinkPurpose $purpose, string $recipient, ?int $id): string
    {
        abort_unless(app()->runningInConsole() && $this->supportsAssistedDelivery($purpose), 403);
        abort_if(str_ends_with($recipient, '@example.invalid') || ($purpose !== LinkPurpose::Verification && $id === null), 422);

        return DB::transaction(function () use ($purpose, $recipient, $id) {
            $link = AccountLink::available()->where('purpose', $purpose)->where('recipient', $recipient)
                ->when($id, fn (Builder $query) => $query->whereKey($id))->latest('id')->lockForUpdate()->firstOrFail();
            if ($purpose === LinkPurpose::LeadershipInvitation) {
                abort_unless(AccessAssignment::where('leadership_link_id', $link->id)->where('status', 'pending')->exists(), 404);
            }
            $token = bin2hex(random_bytes(32));
            $link->update(['digest' => hash('sha256', $token), 'assisted_issued_at' => now()]);
            AuditTrail::record(AuditAction::AssistedCodeIssued, null, $link->id, $link->localUnit);

            return $token;
        }, 3);
    }

    private function replace(LinkPurpose $purpose, User $user, ?string $recipient = null): void
    {
        $recipient ??= $user->email;
        $outstanding = AccountLink::available()->where('user_id', $user->id)->where('purpose', $purpose);
        if ((clone $outstanding)->where('recipient', $recipient)->where('created_at', '>', now()->subMinute())->exists()) {
            return;
        }
        $outstanding->update(['revoked_at' => now()]);
        $this->issue($purpose, $recipient, ['user_id' => $user->id]);
    }

    public function find(LinkPurpose $purpose, #[\SensitiveParameter] string $token): Builder
    {
        return AccountLink::available()->where('purpose', $purpose)->where('digest', hash('sha256', $token))
            ->where(fn (Builder $link) => $link->whereNotNull('assisted_issued_at')->orWhere('recipient', 'like', '%@example.invalid'));
    }

    private function useForAccount(LinkPurpose $purpose, #[\SensitiveParameter] string $token, callable $action): void
    {
        DB::transaction(function () use ($purpose, $token, $action) {
            // Lock in the same order as delivery and replacement of account links.
            $userId = $this->find($purpose, $token)->value('user_id');
            $user = $userId ? User::whereKey($userId)->whereNull('demo_code')->where('is_active', true)->lockForUpdate()->first() : null;
            $link = $user ? $this->find($purpose, $token)->where('user_id', $user->id)->lockForUpdate()->first() : null;
            $recipient = $purpose === LinkPurpose::Verification ? ($user?->pending_email ?? $user?->email) : $user?->email;
            if (! $link || $link->expires_at <= now() || $link->recipient !== $recipient) {
                throw $this->unavailable();
            }
            $action($user);
            $this->consume($link);
            $auditAction = $purpose === LinkPurpose::Verification ? AuditAction::ContactVerified : AuditAction::PasswordReset;
            AuditTrail::record($auditAction, $user->id, $user->id);
        }, 3);
    }

    public function consume(AccountLink $link): void
    {
        $link->update(['consumed_at' => now()]);
        $this->mailbox->discardUnavailable();
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['link_token' => self::UNAVAILABLE]);
    }

    private function supportsAssistedDelivery(LinkPurpose $purpose): bool
    {
        return in_array($purpose, [LinkPurpose::LeadershipInvitation, LinkPurpose::StaffInvitation, LinkPurpose::Verification], true);
    }
}
